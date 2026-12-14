/* This script belongs to the sandboxed document, with no WordPress privileges. */
(() => {
    'use strict';
    let pending = false;
    let previous = 0;
    const measure = () => {
        pending = false;
        if (!document.body) return;
        const body = document.body;
        const box = body.getBoundingClientRect();
        const margin = Number.parseFloat(getComputedStyle(body).marginBottom) || 0;
        const height = Math.max(100, Math.min(20000, Math.ceil(Math.max(body.scrollHeight + box.top + window.scrollY, box.bottom + window.scrollY) + margin)));
        if (height !== previous) {
            previous = height;
            // Only a public numeric measurement is sent to the embedding window.
            window.parent.postMessage({ type: 'sfhp:height', height }, '*');
        }
    };
    const schedule = () => {
        if (!pending) { pending = true; requestAnimationFrame(measure); }
    };
    const start = () => {
        if ('ResizeObserver' in window) new ResizeObserver(schedule).observe(document.body);
        new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true, attributes: true, characterData: true });
        schedule();
    };
    window.addEventListener('message', (event) => {
        if (event.source === window.parent && event.data && event.data.type === 'sfhp:measure') {
            previous = 0;
            schedule();
        }
    });
    window.addEventListener('resize', schedule);
    window.addEventListener('load', schedule);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
