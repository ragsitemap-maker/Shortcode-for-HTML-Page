/* Opaque-origin iframe messages are admitted by source Window, never by ID alone. */
(() => {
    'use strict';
    window.addEventListener('message', (event) => {
        const data = event.data;
        if (!data || data.type !== 'sfhp:height' || !Number.isFinite(data.height)) return;
        for (const frame of document.querySelectorAll('iframe.sfhp-frame[data-sfhp-auto="yes"]')) {
            if (event.source !== frame.contentWindow) continue;
            const height = Math.max(100, Math.min(20000, Math.ceil(data.height)));
            if (Math.abs(frame.getBoundingClientRect().height - height) > 1) {
                frame.style.height = `${height}px`;
                frame.height = String(height);
            }
            break;
        }
    });
    // A ready handshake covers frames loaded before this footer script.
    const request = () => {
        document.querySelectorAll('iframe.sfhp-frame[data-sfhp-auto="yes"]').forEach((frame) => {
            frame.contentWindow.postMessage({ type: 'sfhp:measure' }, '*');
        });
    };
    request();
    window.addEventListener('load', request, { once: true });
    document.addEventListener('load', (event) => {
        if (event.target.matches && event.target.matches('iframe.sfhp-frame[data-sfhp-auto="yes"]')) {
            event.target.contentWindow.postMessage({ type: 'sfhp:measure' }, '*');
        }
    }, true);
})();
