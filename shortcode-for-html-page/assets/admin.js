/* First-party admin controls; uploaded HTML is never evaluated here. */
(() => {
    'use strict';
    const admin = document.querySelector('.sfhp-admin');
    let libraryRequest;
    let committedUrl = window.location.href;
    const loadLibrary = async (url, fromHistory = false, pagination = false) => {
        libraryRequest?.abort();
        const controller = new AbortController();
        libraryRequest = controller;
        const library = document.getElementById('sfhp-library');
        const status = document.getElementById('sfhp-library-status');
        const payload = new FormData();
        payload.set('action', 'sfhp_library');
        payload.set('_wpnonce', admin.dataset.libraryNonce);
        payload.set('sfhp_tab', url.searchParams.get('sfhp_tab') || 'all');
        payload.set('sfhp_page', url.searchParams.get('sfhp_page') || '1');
        library.setAttribute('aria-busy', 'true');
        status.hidden = false;
        status.textContent = admin.dataset.libraryLoading;
        status.className = 'screen-reader-text';
        let failureMessage = admin.dataset.libraryError;
        try {
            if (library.querySelector('.sfhp-name-form[aria-busy="true"]')) {
                failureMessage = admin.dataset.librarySaving;
                throw new Error(failureMessage);
            }
            const response = await fetch(admin.dataset.libraryUrl, {
                method: 'POST', credentials: 'same-origin', body: payload, signal: controller.signal
            });
            const result = await response.json();
            if (libraryRequest !== controller) return;
            if (!response.ok || result?.success !== true) {
                if (typeof result?.data?.message === 'string') failureMessage = result.data.message;
                throw new Error(failureMessage);
            }
            const data = result.data;
            if (typeof data?.html !== 'string' || typeof data.tab !== 'string' || !Number.isSafeInteger(data.page) || data.page < 1) {
                throw new Error(failureMessage);
            }
            if (library.querySelector('.sfhp-name-form[aria-busy="true"]')) {
                failureMessage = admin.dataset.librarySaving;
                throw new Error(failureMessage);
            }
            const template = document.createElement('template');
            template.innerHTML = data.html.trim();
            const replacement = template.content.firstElementChild;
            if (replacement?.id !== 'sfhp-library') throw new Error(failureMessage);
            url.searchParams.set('sfhp_tab', data.tab);
            url.searchParams.delete('sfhp_page');
            if (data.page > 1) url.searchParams.set('sfhp_page', String(data.page));
            if (fromHistory) window.history.replaceState(null, '', url);
            else if (url.href !== window.location.href) window.history.pushState(null, '', url);
            committedUrl = url.href;
            const tabsScroll = library.querySelector('.sfhp-tabs').scrollLeft;
            library.replaceWith(replacement);
            replacement.querySelector('.sfhp-tabs').scrollLeft = tabsScroll;
            const uploadFolder = document.getElementById('sfhp-upload-folder');
            if (uploadFolder) {
                // Keep the upload form and its selected files in place.
                uploadFolder.value = data.tab === 'all' ? '0' : data.tab;
                uploadFolder.form.querySelector('[name="sfhp_tab"]').value = data.tab;
            }
            status.hidden = true;
            status.textContent = '';
            const focus = pagination ? replacement.querySelector('#sfhp-library-title') : replacement.querySelector('.sfhp-tab-active .sfhp-tab-link');
            focus.focus({ preventScroll: true });
        } catch (_) {
            if (libraryRequest !== controller || controller.signal.aborted) return;
            if (window.location.href !== committedUrl) window.history.replaceState(null, '', committedUrl);
            status.textContent = failureMessage;
            status.className = 'notice notice-error inline';
        } finally {
            if (libraryRequest === controller) {
                document.getElementById('sfhp-library').removeAttribute('aria-busy');
                libraryRequest = null;
            }
        }
    };
    document.addEventListener('click', (event) => {
        const link = event.target.closest('#sfhp-library .sfhp-tab-link, #sfhp-library .sfhp-pagination a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        event.preventDefault();
        loadLibrary(new URL(link.href), false, Boolean(link.closest('.sfhp-pagination')));
    });
    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        if (admin && url.searchParams.get('page') === 'sfhp-html') loadLibrary(url, true);
    });
    const positionActionMenu = (menu, ensureRoom = false) => {
        const trigger = menu.parentElement.querySelector('[popovertarget]');
        let rect = trigger.getBoundingClientRect();
        if (ensureRoom && rect.bottom + 6 + menu.offsetHeight > window.innerHeight - 12) {
            trigger.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
            rect = trigger.getBoundingClientRect();
        }
        const width = parseFloat(getComputedStyle(menu).width);
        menu.style.left = `${Math.max(12, Math.min(rect.left, window.innerWidth - width - 12))}px`;
        menu.style.top = `${rect.bottom + 6}px`;
    };
    document.addEventListener('beforetoggle', (event) => {
        if (event.target.matches('.sfhp-actions form[popover]') && event.newState === 'open') positionActionMenu(event.target);
    }, true);
    document.addEventListener('toggle', (event) => {
        if (event.target.matches('.sfhp-actions form[popover]') && event.newState === 'open') positionActionMenu(event.target, true);
    }, true);
    const repositionActionMenu = () => {
        const menu = document.querySelector('.sfhp-actions form:popover-open');
        if (menu) positionActionMenu(menu);
    };
    document.addEventListener('scroll', repositionActionMenu, true);
    window.addEventListener('resize', repositionActionMenu);
    const copyText = async (text) => {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                return true;
            }
        } catch (_) { /* Try the existing legacy copy path if clipboard permission is denied. */ }
        const field = document.createElement('textarea');
        field.value = text;
        field.readOnly = true;
        field.tabIndex = -1;
        field.className = 'sfhp-copy-buffer';
        document.body.appendChild(field);
        try {
            field.select();
            return document.execCommand('copy');
        } catch (_) {
            return false;
        } finally {
            field.remove();
        }
    };
    const finishNameEdit = (item) => {
        item.querySelector('.sfhp-name-form').hidden = true;
        item.querySelector('.sfhp-name-view').hidden = false;
        item.querySelector('.sfhp-name-edit').focus({ preventScroll: true });
    };
    document.addEventListener('click', async (event) => {
        const addFolder = event.target.closest('.sfhp-folder-add-toggle');
        if (addFolder) {
            const panel = document.getElementById(addFolder.getAttribute('aria-controls'));
            panel.hidden = !panel.hidden;
            addFolder.setAttribute('aria-expanded', String(!panel.hidden));
            if (!panel.hidden) panel.querySelector('input[name="sfhp_folder_name"]').focus();
            return;
        }
        const tabEdit = event.target.closest('.sfhp-tab-edit');
        const tabCancel = event.target.closest('.sfhp-folder-cancel');
        if (tabEdit || tabCancel) {
            const editor = tabEdit ? document.getElementById(tabEdit.getAttribute('aria-controls')) : tabCancel.closest('.sfhp-folder-editor');
            const wasHidden = editor.hidden;
            document.querySelectorAll('.sfhp-folder-editor').forEach(panel => { panel.hidden = true; });
            document.querySelectorAll('.sfhp-tab-edit').forEach(button => { button.setAttribute('aria-expanded', 'false'); });
            if (tabEdit && wasHidden) {
                editor.hidden = false;
                tabEdit.setAttribute('aria-expanded', 'true');
                const field = editor.querySelector('input[name="sfhp_folder_name"]');
                field.value = field.defaultValue;
                field.focus();
                field.select();
            } else {
                document.querySelector(`.sfhp-tab-edit[aria-controls="${editor.id}"]`).focus();
            }
            return;
        }
        const edit = event.target.closest('.sfhp-name-edit');
        if (edit) {
            const item = edit.closest('.sfhp-item');
            const field = item.querySelector('input[name="sfhp_item_name"]');
            // Keep canonical text in the input; WordPress may turn displayed emoji into images.
            field.value = field.defaultValue;
            item.querySelector('.sfhp-name-status').textContent = '';
            item.querySelector('.sfhp-name-view').hidden = true;
            item.querySelector('.sfhp-name-form').hidden = false;
            field.focus();
            field.select();
            return;
        }
        const button = event.target.closest('.sfhp-copy');
        if (!button) return;
        const original = button.dataset.copyLabel || button.textContent;
        button.dataset.copyLabel = original;
        const copied = await copyText(button.dataset.shortcode);
        button.focus({ preventScroll: true });
        button.textContent = copied ? button.dataset.copied : button.dataset.failed;
        document.getElementById('sfhp-copy-status').textContent = button.textContent;
        window.setTimeout(() => { button.textContent = original; }, 2000);
    });
    document.addEventListener('submit', (event) => {
        if (event.target.matches('.sfhp-delete, .sfhp-folder-delete') && !window.confirm(event.target.dataset.confirm)) {
            event.preventDefault();
        }
    });
    document.addEventListener('keydown', (event) => {
        const folderEditor = event.target.closest('.sfhp-folder-editor');
        if (folderEditor && event.key === 'Escape') {
            event.preventDefault();
            folderEditor.querySelector('.sfhp-folder-cancel').click();
            return;
        }
        const form = event.target.closest('.sfhp-name-form');
        if (form && event.key === 'Escape' && form.getAttribute('aria-busy') !== 'true') {
            event.preventDefault();
            finishNameEdit(form.closest('.sfhp-item'));
        }
    });
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('.sfhp-name-form')) return;
        event.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') return;
        const item = form.closest('.sfhp-item');
        const status = item.querySelector('.sfhp-name-status');
        const field = form.querySelector('input[name="sfhp_item_name"]');
        const button = form.querySelector('.sfhp-name-save');
        const payload = new FormData(form);
        form.setAttribute('aria-busy', 'true');
        button.disabled = true;
        field.disabled = true;
        status.textContent = '';
        status.classList.remove('sfhp-name-error');
        let failureMessage = item.dataset.error;
        try {
            // The hidden control named "action" shadows form.action in browsers.
            const response = await fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: payload });
            const result = await response.json();
            if (!response.ok || !result || result.success !== true) {
                if (typeof result?.data?.message === 'string') failureMessage = result.data.message;
                throw new Error(failureMessage);
            }
            if (result.data?.id !== Number(payload.get('sfhp_id')) || typeof result.data?.name !== 'string') {
                throw new Error(item.dataset.error);
            }
            item.querySelector('.sfhp-item-name').textContent = result.data.name;
            field.defaultValue = result.data.name;
            field.value = result.data.name;
            finishNameEdit(item);
            status.textContent = item.dataset.saved;
        } catch (_) {
            status.textContent = failureMessage;
            status.classList.add('sfhp-name-error');
        } finally {
            form.removeAttribute('aria-busy');
            button.disabled = false;
            field.disabled = false;
        }
    });
})();
