import './bootstrap';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap/dist/js/bootstrap.bundle.min';

// The CSP allows no inline on*="" handlers, so the views mark elements with data-* attributes instead.
// data-confirm="Message" on a form asks before it submits.
document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

document.addEventListener('click', (event) => {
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
