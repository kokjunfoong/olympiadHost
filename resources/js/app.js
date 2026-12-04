import './bootstrap';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap/dist/js/bootstrap.bundle.min';
import { initModelPickers } from './ModelPicker';

document.addEventListener('DOMContentLoaded', initModelPickers);

// The CSP allows no inline on*="" handlers, so the views mark elements with data-* attributes instead.
// data-confirm="Message" on a form asks before it submits.
document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

function legacyCopy(text) {
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    try { document.execCommand('copy'); } catch (e) { /* no clipboard available */ }
    area.remove();
    return Promise.resolve();
}

function copyText(text) {
    if (navigator.clipboard?.writeText) {
        return navigator.clipboard.writeText(text).catch(() => legacyCopy(text));
    }
    return legacyCopy(text);
}

// Saves text as a file built in the browser: nothing is fetched, so shown-once data stays client-side.
function downloadText(text, filename) {
    const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.hidden = true;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

document.addEventListener('click', (event) => {
    // data-download-text="element-id" saves that element's text as data-filename.
    const downloader = event.target.closest('[data-download-text]');
    if (downloader) {
        event.preventDefault();
        const source = document.getElementById(downloader.dataset.downloadText);
        if (source) {
            downloadText(source.textContent, downloader.dataset.filename || 'download.txt');
        }
        return;
    }
    // data-copy="text" copies that text and shows data-copied on the button for a moment.
    const copier = event.target.closest('[data-copy]');
    if (copier) {
        event.preventDefault();
        copyText(copier.dataset.copy).then(() => {
            const original = copier.dataset.label ?? copier.textContent;
            copier.dataset.label = original;
            copier.textContent = copier.dataset.copied || 'Copied';
            clearTimeout(copier.copyTimer);
            copier.copyTimer = setTimeout(() => { copier.textContent = original; }, 1500);
        });
        return;
    }
    // data-open-help-chat opens the help chat panel; data-restart-tour restarts the guided tour.
    if (event.target.closest('[data-open-help-chat]')) {
        window.dispatchEvent(new CustomEvent('open-help-chat'));
        return;
    }
    if (event.target.closest('[data-restart-tour]')) {
        window.dispatchEvent(new CustomEvent('tour-restart'));
        return;
    }
    // data-href="/path" on a button navigates there.
    const link = event.target.closest('[data-href]');
    if (link) {
        window.location.href = link.dataset.href;
        return;
    }
    // data-submit-form="id" submits that (hidden) form.
    const submitter = event.target.closest('[data-submit-form]');
    if (submitter) {
        event.preventDefault();
        document.getElementById(submitter.dataset.submitForm)?.submit();
    }
});

// data-hover-bg="#hex" swaps the background colour while the pointer is over the element.
document.addEventListener('mouseover', (event) => {
    const el = event.target.closest('[data-hover-bg]');
    if (el && !el.contains(event.relatedTarget)) {
        el.dataset.baseBg ??= el.style.backgroundColor;
        el.style.backgroundColor = el.dataset.hoverBg;
    }
});
document.addEventListener('mouseout', (event) => {
    const el = event.target.closest('[data-hover-bg]');
    if (el && !el.contains(event.relatedTarget)) {
        el.style.backgroundColor = el.dataset.baseBg ?? '';
    }
});
