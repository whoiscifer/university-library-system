import $ from 'jquery';
import { initializePickers } from './admin-catalogue-pickers.js';

let activeForm;
let disposeImagePreviews;

function initializeImagePreviews(form) {
    const input = form.querySelector('[data-copy-images]');
    const preview = form.querySelector('[data-copy-image-preview]');
    const items = preview.querySelector('[data-copy-image-items]');
    const acceptedTypes = input.accept.split(',');
    let urls = [];

    function clear() {
        urls.forEach((url) => URL.revokeObjectURL(url));
        urls = [];
        items.replaceChildren();
        preview.hidden = true;
    }

    function render() {
        clear();
        for (const file of input.files) {
            if (!acceptedTypes.includes(file.type)) continue;

            const figure = document.createElement('figure');
            figure.className = 'm-0';
            const image = document.createElement('img');
            const url = URL.createObjectURL(file);
            urls.push(url);
            image.className = 'book-copy-thumbnail';
            image.src = url;
            image.alt = file.name;
            const caption = document.createElement('figcaption');
            caption.className = 'small text-break mt-1';
            caption.textContent = file.name;
            figure.append(image, caption);
            items.append(figure);
        }
        preview.hidden = !items.childElementCount;
    }

    input.addEventListener('change', render);
    render();

    return () => {
        input.removeEventListener('change', render);
        clear();
    };
}

function disposeBookCopyForm() {
    if (activeForm) {
        disposeImagePreviews();
        $(activeForm).find('.select2-hidden-accessible').select2('destroy');
        activeForm = undefined;
    }
}

function initializeBookCopyForm() {
    const form = document.querySelector('[data-copy-form]');
    if (form === activeForm) {
        return;
    }

    disposeBookCopyForm();
    if (form) {
        initializePickers(form);
        disposeImagePreviews = initializeImagePreviews(form);
        activeForm = form;
    }
}

document.addEventListener('turbo:load', initializeBookCopyForm);
document.addEventListener('turbo:before-cache', disposeBookCopyForm);
initializeBookCopyForm();
