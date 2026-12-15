import $ from 'jquery';
import installSelect2 from 'select2';

if (!$.fn.select2) {
    installSelect2(window, $);
}

const ArrayAdapter = $.fn.select2.amd.require('select2/data/array');

class CatalogueOptions extends ArrayAdapter {
    query(params, displayResults) {
        clearTimeout(this.searchTimer);
        this.searchRequest?.abort();

        const term = params.term || '';
        const load = () => {
            this.searchRequest = $.getJSON(this.options.get('ajax').url, { q: term, page: params.page || 1 })
                .done(({ results, pagination }) => displayResults({
                    results: results.map((item) => this._normalizeItem(item)),
                    pagination,
                }))
                .fail((_, status) => {
                    if (status !== 'abort') {
                        this.trigger('results:message', { message: 'errorLoading' });
                    }
                });
        };

        if (term) {
            this.searchTimer = setTimeout(load, 250);
        } else {
            load();
        }
    }

    destroy() {
        clearTimeout(this.searchTimer);
        this.searchRequest?.abort();
        super.destroy();
    }
}

export function initializePickers(scope) {
    scope.querySelectorAll('[data-book-picker]').forEach((select) => {
        const url = select.dataset.bookLookup;
        const label = (item) => item.id && select.hasAttribute('data-show-id')
            ? item.text + ' (#' + item.id + ')' : item.text;
        $(select).select2({
            dropdownParent: $(select.closest('[data-entry-dialog]') ?? select.parentElement),
            width: '100%',
            placeholder: select.dataset.placeholder,
            allowClear: true,
            templateSelection: label,
            templateResult: (item) => {
                if (!item.subtitle) return label(item);

                return $('<span>').append(
                    $('<span>').text(label(item)),
                    $('<small>').addClass('d-block').text(item.subtitle),
                );
            },
            ...(url && { ajax: { url }, dataAdapter: CatalogueOptions }),
        });
    });
}

function initializeCatalogueRows(form, options) {
    for (const collection of form.querySelectorAll('[data-catalogue-collection]')) {
        const rows = collection.querySelector('[data-catalogue-rows]');
        const template = collection.querySelector('template');
        let next = Math.max(-1, ...Array.from(rows.children, (row) => Number(row.dataset.catalogueRow))) + 1;
        collection.addEventListener('click', (event) => {
            if (event.target.closest('[data-catalogue-remove]')) {
                const row = event.target.closest('[data-catalogue-row]');
                $(row).find('.select2-hidden-accessible').select2('destroy');
                row.remove();
            } else if (event.target.closest('[data-catalogue-add]')) {
                const fragment = template.content.cloneNode(true);
                const row = fragment.firstElementChild;
                const index = String(next++);
                for (const element of [row, ...row.querySelectorAll('*')]) {
                    for (const {name, value} of [...element.attributes]) {
                        if (value.includes('__name__')) element.setAttribute(name, value.replaceAll('__name__', index));
                    }
                }
                rows.append(fragment);
                initializePickers(row);
                row.querySelector('input, .select2-selection, select:not(.select2-hidden-accessible)')?.focus();
            }
        }, options);
    }
}

const catalogueForms = new Map();

export function initializeCatalogueForms() {
    document.querySelectorAll('[data-catalogue-form]').forEach((form) => {
        if (catalogueForms.has(form)) return;
        const controller = new AbortController();
        catalogueForms.set(form, controller);
        initializePickers(form);
        initializeCatalogueRows(form, {signal: controller.signal});
    });
}

export function disposeCatalogueForms() {
    for (const [form, controller] of catalogueForms) {
        controller.abort();
        $(form).find('.select2-hidden-accessible').select2('destroy');
    }
    catalogueForms.clear();
}

export function initializeEntryDialog(draft, options) {
    const dialog = draft.querySelector('[data-entry-dialog]');
    const content = dialog.querySelector('[data-entry-content]');
    let select;

    draft.addEventListener('click', (event) => {
        const button = event.target.closest('[data-create-entry]');
        if (!button) return;
        const template = draft.querySelector('template[data-entry-form="' + button.dataset.entryEntity + '"]');
        if (!template) return;
        select = document.getElementById(button.parentElement.querySelector('label').htmlFor);
        $(select).select2('close');
        $(content).find('.select2-hidden-accessible').select2('destroy');
        content.replaceChildren(template.content.cloneNode(true));
        dialog.querySelector('h2').textContent = 'Create ' + button.dataset.createEntry;
        dialog.showModal();
        initializePickers(content);
        initializeCatalogueRows(content, options);
    }, options);
    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-close-entry]')) dialog.close();
    }, options);
    dialog.addEventListener('cancel', (event) => {
        if (dialog.querySelector('[type="submit"]')?.disabled) event.preventDefault();
    }, options);
    dialog.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        const error = form.querySelector('[data-entry-error]');
        const cancel = form.querySelector('[data-close-entry]');
        const save = form.querySelector('[type="submit"]');
        if (save.disabled) return;
        save.disabled = cancel.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' },
                signal: options.signal,
            });
            const entry = await response.json();
            if (!response.ok || !entry.id || !entry.label) {
                error.textContent = entry.error || 'Could not create the entry. Please try again.';
                error.hidden = false;
                return;
            }
            select.add(new Option(entry.label, entry.id, false, true));
            $(select).trigger('change');
            dialog.close();
        } catch {
            error.textContent = 'Could not confirm the save. Search the catalogue before trying again.';
            error.hidden = false;
        } finally {
            save.disabled = cancel.disabled = false;
        }
    }, options);
}
