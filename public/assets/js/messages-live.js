/**
 * Thread messaggi: invio Ajax e polling per nuovi messaggi senza ricaricare.
 */
(function () {
    'use strict';

    var thread = document.getElementById('ob-message-thread');

    if (!thread) {
        return;
    }

    var feedUrl = thread.getAttribute('data-feed-url');
    var pollMs = parseInt(thread.getAttribute('data-poll-ms') || '5000', 10);
    var form = document.getElementById('ob-message-composer');
    var textarea = document.getElementById('message-body');
    var submitBtn = document.getElementById('ob-message-submit');
    var errorEl = document.getElementById('ob-message-error');
    var i18n = document.getElementById('ob-message-i18n');
    var sendErrorLabel = i18n ? i18n.getAttribute('data-send-error') || 'Invio non riuscito.' : 'Invio non riuscito.';

    var lastMessageId = thread.getAttribute('data-last-message-id') || null;
    var etag = null;
    var pollInFlight = false;
    var sendInFlight = false;
    var pollPending = false;
    var lastSeen = null;
    var handled = null;
    var confirming = false;

    // Il cursore del feed può precedere o superare quello di lettura.
    var observer = new IntersectionObserver(function (entries) {
        if (document.hidden) {
            return;
        }

        entries.forEach(function (entry) {
            if (entry.intersectionRatio > 0 &&
                (!lastSeen || (lastSeen.compareDocumentPosition(entry.target) & Node.DOCUMENT_POSITION_FOLLOWING))) {
                lastSeen = entry.target;
            }
        });
        confirmRead();
    }, { threshold: 0.01 });

    function observeIncoming() {
        observer.disconnect();
        if (!document.hidden) {
            thread.querySelectorAll('.ob-message-bubble--theirs').forEach(function (bubble) {
                observer.observe(bubble);
            });
        }
    }

    async function confirmRead() {
        if (document.hidden || confirming || !lastSeen || lastSeen === handled) {
            return;
        }

        var bubble = lastSeen;
        confirming = true;
        try {
            var response = await fetch(thread.dataset.readUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ message_id: bubble.dataset.messageId }),
            });
            // Un messaggio eliminato tra visualizzazione e conferma non va ritentato.
            if (response.status === 404 || response.status === 204) {
                handled = bubble;
            }
            if (response.status === 204) {
                document.dispatchEvent(new CustomEvent('openbook:messages-read'));
            }
        } catch (error) {
            // Il prossimo polling riprova la conferma.
        } finally {
            confirming = false;
            if (lastSeen !== bubble) {
                confirmRead();
            }
        }
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function clearError() {
        if (!errorEl) {
            return;
        }

        errorEl.hidden = true;
        errorEl.textContent = '';
    }

    function showError(message) {
        if (!errorEl) {
            return;
        }

        errorEl.textContent = message;
        errorEl.hidden = false;
    }

    function removeEmptyState() {
        var empty = thread.querySelector('[data-message-empty]');

        if (empty) {
            empty.remove();
        }
    }

    function isNearBottom() {
        var threshold = 80;

        return thread.scrollHeight - thread.scrollTop - thread.clientHeight <= threshold;
    }

    function scrollToBottom() {
        thread.scrollTop = thread.scrollHeight;
    }

    function existingMessageIds() {
        var ids = {};

        thread.querySelectorAll('[data-message-id]').forEach(function (el) {
            ids[el.getAttribute('data-message-id')] = true;
        });

        return ids;
    }

    function quotedInput() {
        if (!form) {
            return null;
        }

        return form.querySelector('[name="quoted_post_id"], [name="quoted_actor_id"], [name="quoted_event_id"]');
    }

    function hasQuotedPost() {
        var input = quotedInput();

        return !!(input && input.value);
    }

    function clearQuotedPost() {
        if (!form) {
            return;
        }

        form.querySelectorAll('[data-message-quote], [data-message-quote-embed], [data-message-quoted-id]').forEach(function (el) {
            el.remove();
        });

        if (textarea) {
            textarea.setAttribute('required', 'required');
            textarea.setAttribute(
                'placeholder',
                textarea.getAttribute('data-default-placeholder') || textarea.getAttribute('placeholder') || ''
            );
        }

        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);

            url.searchParams.delete('quote');
            url.searchParams.delete('share');
            url.searchParams.delete('event');
            window.history.replaceState({}, '', url.pathname + url.search + url.hash);
        }
    }

    function renderBubble(item) {
        var mineClass = item.mine ? 'ob-message-bubble--mine' : 'ob-message-bubble--theirs';

        return (
            '<article class="ob-message-bubble ' +
            mineClass +
            '" data-message-id="' +
            escapeHtml(item.id) +
            '">' +
            '<div class="ob-message-bubble__meta">' +
            '<span>' +
            escapeHtml(item.author_name) +
            '</span>' +
            '<time datetime="' +
            escapeHtml(item.published_at) +
            '">' +
            escapeHtml(item.published_label) +
            '</time>' +
            '</div>' +
            (item.body_html
                ? '<div class="ob-message-bubble__body">' + item.body_html + '</div>'
                : '') +
            (item.quote_html || '') +
            '</article>'
        );
    }

    function appendMessages(items) {
        if (!items || items.length === 0) {
            return;
        }

        var known = existingMessageIds();
        var stickToBottom = isNearBottom();
        var appended = false;

        items.forEach(function (item) {
            if (!item.id || known[item.id]) {
                return;
            }

            removeEmptyState();
            thread.insertAdjacentHTML('beforeend', renderBubble(item));
            if (!item.mine) {
                observer.observe(thread.lastElementChild);
            }
            known[item.id] = true;
            lastMessageId = item.id;
            appended = true;
        });

        if (appended && stickToBottom) {
            scrollToBottom();
        }
    }

    function buildFeedUrl() {
        var url = new URL(feedUrl, window.location.origin);

        if (lastMessageId) {
            url.searchParams.set('after', lastMessageId);
        }

        return url.toString();
    }

    function poll() {
        if (pollInFlight || document.hidden) {
            return;
        }

        confirmRead();
        pollInFlight = true;

        var headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };

        if (etag) {
            headers['If-None-Match'] = etag;
        }

        fetch(buildFeedUrl(), {
            method: 'GET',
            headers: headers,
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then(async function (response) {
                if (response.status === 304) {
                    return;
                }

                if (!response.ok) {
                    throw new Error('feed failed');
                }

                var payload = await response.json();
                appendMessages(payload.messages);
                etag = response.headers.get('ETag');
            })
            .catch(function () {
                // Ignora errori di rete occasionali.
            })
            .finally(function () {
                pollInFlight = false;
                if (pollPending) {
                    pollPending = false;
                    poll();
                }
            });
    }

    function sendMessage(event) {
        if (!form || !textarea) {
            return;
        }

        event.preventDefault();
        clearError();

        var body = textarea.value.trim();

        if ((body === '' && !hasQuotedPost()) || sendInFlight) {
            return;
        }

        sendInFlight = true;

        if (submitBtn) {
            submitBtn.disabled = true;
        }

        var formData = new FormData(form);

        fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: formData,
        })
            .then(function (response) {
                if (response.status === 422) {
                    return response.json().then(function (data) {
                        var firstError = data.errors && data.errors.body ? data.errors.body[0] : sendErrorLabel;
                        throw new Error(firstError);
                    });
                }

                if (!response.ok) {
                    return response.json().then(function (data) {
                        throw new Error(data.message || sendErrorLabel);
                    });
                }

                return response.json();
            })
            .then(function (payload) {
                if (payload && payload.message) {
                    // Solo il feed avanza il cursore, inclusi eventuali arrivi durante l’invio.
                    pollPending = pollInFlight;
                    textarea.value = '';
                    clearQuotedPost();
                    textarea.focus();
                    etag = null;
                    poll();
                }
            })
            .catch(function (error) {
                showError(error.message || sendErrorLabel);
            })
            .finally(function () {
                sendInFlight = false;

                if (submitBtn) {
                    submitBtn.disabled = false;
                }
            });
    }

    if (form && form.getAttribute('data-ajax') === '1') {
        form.addEventListener('submit', sendMessage);
    }

    document.addEventListener('visibilitychange', function () {
        observeIncoming();
        poll();
    });

    scrollToBottom();
    observeIncoming();
    poll();
    setInterval(poll, pollMs);
})();
