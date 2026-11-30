/**
 * Menu a tendina dei post (overflow "tre puntini", menu condividi, elenco
 * reazioni e provenienza): un solo pannello aperto alla volta; click fuori lo chiude.
 * Voce "Copia link": scrive l'URL del post nella clipboard.
 */
(function () {
    'use strict';

    var MENU_SELECTOR = '.ob-post__menu, .ob-post__share-menu, .ob-reaction-list, .ob-post__source';
    var OPEN_MENU_SELECTOR = ':is(' + MENU_SELECTOR + ')[open]';

    document.addEventListener('change', function (event) {
        if (event.target.matches('.ob-collection-visibility select')) {
            event.target.form.requestSubmit();
        }
    });

    document.addEventListener('click', function (event) {
        var cancelDescription = event.target.closest('[data-collection-description-cancel]');
        if (cancelDescription) {
            event.preventDefault();
            var editor = cancelDescription.closest('details');
            cancelDescription.closest('form').reset();
            editor.open = false;
            editor.querySelector('summary').focus({ preventScroll: true });
            return;
        }

        var profileCollectionLink = event.target.closest('[data-profile-collection-link]');
        if (profileCollectionLink && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            openProfileCollectionPicker(profileCollectionLink);
            return;
        }

        var profileCollectionBack = event.target.closest('[data-profile-collection-back]');
        if (profileCollectionBack) {
            var profileMenu = profileCollectionBack.closest('details');
            restoreProfileActions(profileMenu);
            profileMenu.querySelector('[data-profile-collection-link]').focus();
            return;
        }

        var shareMenu = event.target.closest('.ob-post__share-menu');

        if (shareMenu && typeof navigator.share === 'function') {
            shareMenu.querySelectorAll('[data-native-share-url]').forEach(function (button) {
                button.hidden = false;
            });
        }

        var nativeShareBtn = event.target.closest('[data-native-share-url]');

        if (nativeShareBtn) {
            event.preventDefault();
            sharePostUrl(nativeShareBtn);
            return;
        }

        var copyBtn = event.target.closest('[data-copy-url]');

        if (copyBtn) {
            event.preventDefault();
            copyPostUrl(copyBtn);
            return;
        }

        var openMenus = document.querySelectorAll(OPEN_MENU_SELECTOR);

        if (openMenus.length === 0) {
            return;
        }

        openMenus.forEach(function (menu) {
            if (!menu.contains(event.target)) {
                menu.removeAttribute('open');
            }
        });
    });

    document.addEventListener('toggle', function (event) {
        var target = event.target;

        if (target.open && target.matches && target.matches('.ob-collection-description-editor')) {
            target.querySelector('textarea').focus({ preventScroll: true });
            return;
        }

        if (!target.matches || !target.matches(MENU_SELECTOR)) {
            return;
        }

        if (!target.open) {
            restoreProfileActions(target);
            return;
        }

        if (target.hasAttribute('data-collection-picker')) {
            loadCollectionOptions(target.getAttribute('data-collection-picker'), target.querySelector('[data-collection-options]')).catch(function () {
                // Keep the ordinary page link available if the request fails.
            });
        }

        document.querySelectorAll(OPEN_MENU_SELECTOR).forEach(function (menu) {
            if (menu !== target) {
                menu.removeAttribute('open');
            }
        });
    }, true);

    function loadCollectionOptions(url, panel) {
        return fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            redirect: 'error'
        }).then(function (response) {
            if (!response.ok) throw new Error('Collection picker unavailable');
            return response.text();
        }).then(function (html) {
            panel.innerHTML = html;
        });
    }

    function openProfileCollectionPicker(link) {
        var menu = link.closest('details');
        var picker = menu.querySelector('[data-profile-collection-picker]');
        loadCollectionOptions(link.href, picker.querySelector('[data-collection-options]')).then(function () {
            if (!menu.open) return;
            menu.querySelector('[data-profile-actions]').hidden = true;
            picker.hidden = false;
            picker.querySelector('[data-profile-collection-back]').focus();
        }).catch(function () {
            if (menu.open) window.location.assign(link.href);
        });
    }

    function restoreProfileActions(menu) {
        var picker = menu.querySelector('[data-profile-collection-picker]');
        if (!picker) return;
        picker.hidden = true;
        menu.querySelector('[data-profile-actions]').hidden = false;
    }

    function copyPostUrl(button) {
        var url = button.getAttribute('data-copy-url');
        var done = button.getAttribute('data-copy-done') || 'OK';
        var error = button.getAttribute('data-copy-error') || 'Error';
        var labelEl = button.querySelector('[data-copy-text]');
        var original = button.getAttribute('data-copy-label')
            || (labelEl ? labelEl.textContent : '');

        if (!url) {
            return;
        }

        writeClipboard(url).then(function () {
            flashLabel(button, labelEl, done, original);
            closeParentMenu(button);
        }).catch(function () {
            flashLabel(button, labelEl, error, original);
        });
    }

    function sharePostUrl(button) {
        var url = button.getAttribute('data-native-share-url');

        if (!url || typeof navigator.share !== 'function') {
            return;
        }

        navigator.share({ url: url }).then(function () {
            closeParentMenu(button);
        }).catch(function () {
            // Annullare il menu nativo non richiede alcun feedback nella pagina.
        });
    }

    function writeClipboard(text) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function (resolve, reject) {
            var input = document.createElement('textarea');
            input.value = text;
            input.setAttribute('readonly', '');
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            input.setSelectionRange(0, input.value.length);

            try {
                if (!document.execCommand('copy')) {
                    reject(new Error('copy failed'));
                } else {
                    resolve();
                }
            } catch (err) {
                reject(err);
            } finally {
                document.body.removeChild(input);
            }
        });
    }

    function flashLabel(button, labelEl, message, original) {
        if (labelEl) {
            labelEl.textContent = message;
        } else {
            button.setAttribute('aria-label', message);
        }

        window.setTimeout(function () {
            if (labelEl) {
                labelEl.textContent = original;
            } else if (original) {
                button.setAttribute('aria-label', original);
            }
        }, 1600);
    }

    function closeParentMenu(button) {
        var menu = button.closest(MENU_SELECTOR);
        if (menu) {
            // Lascia leggere "Link copiato" un attimo, poi chiudi.
            window.setTimeout(function () {
                menu.removeAttribute('open');
            }, 700);
        }
    }
})();
