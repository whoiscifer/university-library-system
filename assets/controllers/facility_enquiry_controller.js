import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['category', 'panel', 'type', 'subject', 'status', 'retry'];
    static values = { url: String };

    connect() {
        // A failed submission can restore the selected type and subject together.
        if (this.typeTarget.value && this.subjectTarget.value === this.typeSubject()) {
            this.generated = this.subjectTarget.value;
            this.draft ??= '';
        }
        this.toggle();
    }

    disconnect() {
        this.request?.abort();
    }

    toggle() {
        const active = this.categoryTarget.value === 'facilities';
        this.panelTarget.hidden = !active;
        this.typeTarget.disabled = !active;
        this.typeTarget.required = active;

        if (active) {
            this.load();
        } else {
            this.request?.abort();
            this.typeTarget.value = '';
            if (this.subjectTarget.value === this.generated) {
                this.subjectTarget.value = this.draft;
            }
            this.generated = null;
        }
    }

    async load() {
        this.request?.abort();
        this.request = new AbortController();
        const { signal } = this.request;
        const select = this.typeTarget;
        const selected = select.value;
        select.replaceChildren(new Option('Loading facility types…', ''));
        this.statusTarget.textContent = '';
        this.retryTarget.hidden = true;

        try {
            const url = new URL(this.urlValue, window.location.origin);
            const id = Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, '0')).join('');
            url.searchParams.set('requestID', id);
            const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (signal.aborted) return;
            if (data.status !== 'S' || data.requestID !== id || !data.timestamp || !Array.isArray(data.facilityTypes)) {
                throw new Error();
            }

            select.replaceChildren(new Option('Select a facility type', ''));
            for (const type of data.facilityTypes) {
                select.add(new Option(type.name, type.id, false, String(type.id) === selected));
            }
            if (!data.facilityTypes.length) {
                this.statusTarget.textContent = 'No facility types are available. You can still send a general enquiry.';
                this.retryTarget.hidden = false;
            }
        } catch {
            if (signal.aborted) return;
            select.replaceChildren(new Option('Select a facility type', ''));
            this.statusTarget.textContent = 'Could not load facility types. Please try again.';
            this.retryTarget.hidden = false;
        }
    }

    fillSubject() {
        const subject = this.subjectTarget;
        if (subject.value !== this.generated) this.draft = subject.value;
        this.generated = this.typeTarget.value ? this.typeSubject() : null;
        subject.value = this.generated ?? this.draft;
    }

    typeSubject() {
        const title = 'Enquiry - ' + this.typeTarget.selectedOptions[0].text;
        return Array.from(title).slice(0, this.subjectTarget.maxLength).join('');
    }
}
