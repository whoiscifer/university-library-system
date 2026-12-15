import $ from 'jquery';
import { initializePickers, initializeEntryDialog, initializeCatalogueForms, disposeCatalogueForms } from './admin-catalogue-pickers.js';

let current;

function initializeEdition() {
    const page = document.querySelector('[data-edition-page]');
    if (current?.page === page) return;
    current?.dispose();
    if (!page) return;

    const form = page.querySelector('[data-edition-form]');
    const field = (name) => form.querySelector(`[name$="[${name}]"]`);
    const controller = new AbortController();
    const options = { signal: controller.signal };
    const cover = page.querySelector('.catalogue-cover');
    const original = cover.querySelector('.catalogue-cover-image');
    const originalState = cover.classList.contains('has-image');
    let preview;
    let imageUrl;

    function resetCover() {
        if (imageUrl) URL.revokeObjectURL(imageUrl);
        preview?.remove();
        if (original) original.hidden = false;
        cover.classList.toggle('has-image', originalState);
    }

    current = { page, dispose() {
        controller.abort();
        resetCover();
        page.querySelector('[data-entry-dialog]').close();
        $(page).find('.select2-hidden-accessible').select2('destroy');
        $(form).off('.edition');
        current = null;
    } };

    initializePickers(form);
    initializeEntryDialog(page, options);

    const value = (input) => input.matches('select')
        ? (input.value ? input.selectedOptions[0]?.textContent : '') : input.value.trim();

    function refresh() {
        const mode = form.querySelector('[name$="[groupMode]"]:checked')?.value;
        for (const section of form.querySelectorAll('[data-edition-group]')) {
            section.hidden = mode !== section.dataset.editionGroup;
            section.querySelector('input, select').disabled = section.hidden;
        }
        page.querySelector('[data-preview-title]').textContent = field('name').value.trim() || 'Untitled edition';
        page.querySelector('[data-preview-author]').textContent = [...form.querySelectorAll('[name*="[credits]"][name$="[author]"]')]
            .map(value).filter(Boolean).join(', ');
        for (const detail of page.querySelectorAll('[data-edition-preview]')) {
            const key = detail.dataset.editionPreview;
            detail.textContent = (key === 'group' && mode === 'new'
                ? value(field('newGroup')) || value(field('name')) : value(field(key))) || '—';
        }
    }

    field('cover').addEventListener('change', () => {
        resetCover();
        const file = field('cover').files[0];
        if (!file) return;
        preview = new Image();
        preview.className = 'catalogue-cover-image';
        preview.alt = 'Selected cover';
        preview.onload = (event) => {
            if (!event.currentTarget.isConnected) return;
            if (original) original.hidden = true;
            cover.classList.add('has-image');
        };
        preview.src = imageUrl = URL.createObjectURL(file);
        cover.append(preview);
    }, options);

    for (const collection of form.querySelectorAll('[data-edition-collection]')) {
        const rows = collection.querySelector('[data-edition-rows]');
        const template = collection.querySelector('template');
        let next = Math.max(-1, ...[...rows.children].map((row) => Number(row.dataset.editionRow))) + 1;
        collection.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-remove-row]');
            if (remove) {
                const row = remove.closest('[data-edition-row]');
                $(row).find('.select2-hidden-accessible').select2('destroy');
                row.remove();
                refresh();
            } else if (event.target.closest('[data-add-row]')) {
                const fragment = template.content.cloneNode(true);
                const row = fragment.firstElementChild;
                const index = String(next++);
                for (const element of [row, ...row.querySelectorAll('*')]) {
                    for (const { name, value } of [...element.attributes]) {
                        if (value.includes('__edition_row__')) element.setAttribute(name, value.replaceAll('__edition_row__', index));
                    }
                }
                rows.append(fragment);
                initializePickers(row);
                if (event.isTrusted) row.querySelector('input, .select2-selection, select')?.focus();
            }
        }, options);
        if (collection.hasAttribute('data-start-with-row') && !rows.children.length) {
            collection.querySelector('[data-add-row]').click();
        }
    }
    form.addEventListener('input', refresh, options);
    $(form).on('change.edition', 'select, [type="radio"]', refresh);
    refresh();
}

document.addEventListener('turbo:load', initializeEdition);
document.addEventListener('turbo:load', initializeCatalogueForms);
document.addEventListener('turbo:before-cache', () => current?.dispose());
document.addEventListener('turbo:before-cache', disposeCatalogueForms);
initializeEdition();
initializeCatalogueForms();
