(function () {
    'use strict';

    if (window.__crmSessionSecurityBootstrapped) {
        return;
    }
    window.__crmSessionSecurityBootstrapped = true;

    var config = window.CRM_SESSION_SECURITY_CONFIG || {};
    var endpoint = String(config.endpoint || '').trim();
    var csrfToken = String(config.csrfToken || '').trim();
    if (!endpoint || !csrfToken) {
        return;
    }
    var testMode = config.testMode === true;

    var HEARTBEAT_THROTTLE_MS = 15000;
    var POLICY_REFRESH_MS = 60000;
    var EXPIRY_RECHECK_DELAY_MS = 3000;
    var CHANNEL_NAME = 'crm-session-security-v1';
    var STORAGE_KEY = 'crm-session-security-sync-v1';
    var tabId = 'tab-' + String(Date.now()) + '-' + Math.random().toString(36).slice(2);
    var policy = null;
    var deadlineAt = null;
    var lastActivityAt = null;
    var lastAuthoritativeServerNow = null;
    var serverClockOffsetSeconds = 0;
    var warningVisible = false;
    var warningNode = null;
    var warningSecondsNode = null;
    var warningMessageNode = null;
    var warningPrefixNode = null;
    var warningSuffixNode = null;
    var keepaliveButton = null;
    var lastFocusedNode = null;
    var lastHeartbeatAt = 0;
    var lastExpiryRecheckAt = 0;
    var expiryRecheckInFlight = false;
    var requestInFlight = null;
    var channel = null;

    function nowSeconds() {
        return Math.floor((Date.now() / 1000) + serverClockOffsetSeconds);
    }

    function numeric(value) {
        var parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : null;
    }

    function timestamp(value) {
        var parsed = numeric(value);
        return parsed !== null && parsed > 0 ? parsed : null;
    }

    function policyIsActive() {
        return !!(policy && policy.idle_timeout_active === true);
    }

    function injectStyles() {
        if (document.getElementById('crm-session-security-styles')) {
            return;
        }
        var styles = document.createElement('style');
        styles.id = 'crm-session-security-styles';
        styles.textContent = ''
            + '#crm-session-security-warning{position:fixed;right:1rem;bottom:max(1rem,env(safe-area-inset-bottom));z-index:2147483000;width:min(26rem,calc(100vw - 2rem));padding:1rem;border:1px solid color-mix(in srgb,var(--color-tertiary,#0f766e) 45%,#fff);border-radius:1rem;background:var(--color-surface,#fff);color:var(--color-primary,#0f172a);box-shadow:0 24px 60px rgba(15,23,42,.28)}'
            + '#crm-session-security-warning[hidden]{display:none!important}'
            + '#crm-session-security-warning .crm-session-security__eyebrow{margin:0;color:var(--color-tertiary,#0f766e);font-size:.68rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase}'
            + '#crm-session-security-warning .crm-session-security__title{margin:.35rem 0 0;font-size:1rem;font-weight:800}'
            + '#crm-session-security-warning .crm-session-security__copy{margin:.5rem 0 0;color:var(--color-secondary,#475569);font-size:.875rem;line-height:1.4}'
            + '#crm-session-security-warning .crm-session-security__actions{display:flex;justify-content:flex-end;margin-top:1rem}'
            + '#crm-session-security-warning button{border:0;border-radius:.625rem;background:var(--color-tertiary,#0f766e);color:#fff;cursor:pointer;font:inherit;font-size:.875rem;font-weight:800;padding:.65rem .9rem}'
            + '#crm-session-security-warning button:focus-visible{outline:3px solid color-mix(in srgb,var(--color-tertiary,#0f766e) 35%,#fff);outline-offset:3px}'
            + '#crm-session-security-warning button[disabled]{cursor:wait;opacity:.7}';
        document.head.appendChild(styles);
    }

    function ensureWarning() {
        if (warningNode) {
            return warningNode;
        }
        injectStyles();
        warningNode = document.createElement('aside');
        warningNode.id = 'crm-session-security-warning';
        warningNode.hidden = true;
        warningNode.setAttribute('role', 'alertdialog');
        warningNode.setAttribute('aria-modal', 'false');
        warningNode.setAttribute('aria-labelledby', 'crm-session-security-warning-title');
        warningNode.setAttribute('aria-describedby', 'crm-session-security-warning-message');
        warningNode.innerHTML = ''
            + '<p class="crm-session-security__eyebrow">Sesión segura</p>'
            + '<h2 id="crm-session-security-warning-title" class="crm-session-security__title">Tu sesión está a punto de caducar</h2>'
            + '<p id="crm-session-security-warning-message" class="crm-session-security__copy" role="status" aria-live="polite" aria-atomic="true">'
            + '<span data-session-security-prefix>Quedan </span><strong data-session-security-seconds>0</strong><span data-session-security-suffix> segundos. Para continuar, confirma que quieres mantener la sesión.</span>'
            + '</p>'
            + '<div class="crm-session-security__actions"><button type="button" data-session-security-keepalive>Mantener sesión</button></div>';
        document.body.appendChild(warningNode);
        warningSecondsNode = warningNode.querySelector('[data-session-security-seconds]');
        warningMessageNode = warningNode.querySelector('#crm-session-security-warning-message');
        warningPrefixNode = warningNode.querySelector('[data-session-security-prefix]');
        warningSuffixNode = warningNode.querySelector('[data-session-security-suffix]');
        keepaliveButton = warningNode.querySelector('[data-session-security-keepalive]');
        if (keepaliveButton) {
            keepaliveButton.addEventListener('click', function () {
                keepaliveButton.disabled = true;
                keepaliveButton.textContent = 'Actualizando…';
                sendKeepalive(true).finally(function () {
                    if (keepaliveButton) {
                        keepaliveButton.disabled = false;
                        keepaliveButton.textContent = 'Mantener sesión';
                    }
                });
            });
        }
        return warningNode;
    }

    function updateWarningText(seconds, checking) {
        ensureWarning();
        var displaySeconds = Math.max(0, Math.ceil(seconds));
        if (warningSecondsNode) {
            warningSecondsNode.textContent = checking ? '' : String(displaySeconds);
        }
        if (warningPrefixNode) {
            warningPrefixNode.textContent = checking ? 'Comprobando el estado de tu sesión con el servidor. ' : 'Quedan ';
        }
        if (warningSuffixNode) {
            warningSuffixNode.textContent = checking
                ? 'No cierres esta ventana.'
                : ' segundos. Para continuar, confirma que quieres mantener la sesión.';
        }
        if (warningMessageNode) {
            warningMessageNode.setAttribute(
                'aria-label',
                checking
                    ? 'Comprobando el estado de tu sesión con el servidor. No cierres esta ventana.'
                    : 'Quedan ' + displaySeconds + ' segundos. Para continuar, confirma que quieres mantener la sesión.'
            );
        }
    }

    function showWarning(seconds, checking) {
        var node = ensureWarning();
        updateWarningText(seconds, checking);
        if (warningVisible) {
            return;
        }
        warningVisible = true;
        lastFocusedNode = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        node.hidden = false;
        node.setAttribute('aria-hidden', 'false');
        window.setTimeout(function () {
            if (keepaliveButton && !keepaliveButton.disabled) {
                keepaliveButton.focus();
            }
        }, 0);
    }

    function hideWarning() {
        if (!warningNode || !warningVisible) {
            return;
        }
        warningVisible = false;
        warningNode.hidden = true;
        warningNode.setAttribute('aria-hidden', 'true');
        if (lastFocusedNode && document.contains(lastFocusedNode)) {
            lastFocusedNode.focus();
        }
        lastFocusedNode = null;
    }

    function serverRedirect(payload) {
        var redirectUrl = String((payload && payload.redirect_url) || '').trim();
        if (!redirectUrl) {
            return;
        }
        // Navigation is only reached after an explicit authoritative response
        // says the session is unauthenticated/expired; local timers never do it.
        window.location.assign(redirectUrl);
    }

    function isUnauthenticatedPayload(payload) {
        return !!(payload && (payload.authenticated === false || payload.code === 'twofa_enrollment_required'));
    }

    function serverStateIsCurrent(nextPolicy, nextActivityAt, nextServerNow) {
        if (lastActivityAt !== null && nextActivityAt !== null) {
            if (nextActivityAt < lastActivityAt) {
                return false;
            }
            if (nextActivityAt > lastActivityAt) {
                return true;
            }
        } else if (lastActivityAt !== null && nextActivityAt === null) {
            // A disabled policy legitimately clears the activity/deadline pair,
            // but an active one must not erase a newer accepted activity.
            if (!nextPolicy || nextPolicy.idle_timeout_active === true) {
                return false;
            }
        } else if (lastActivityAt === null && nextActivityAt !== null) {
            return true;
        }

        // Equal activity timestamps are ordered by the server time. This makes
        // a current policy response authoritative even when its new policy
        // deliberately produces a shorter deadline.
        if (lastAuthoritativeServerNow !== null) {
            return nextServerNow !== null && nextServerNow >= lastAuthoritativeServerNow;
        }
        return true;
    }

    function refreshClientDisplay() {
        if (testMode) {
            return;
        }
        if (!policyIsActive() || deadlineAt === null) {
            hideWarning();
        }
        updateCountdown();
    }

    function applyServerPayload(payload) {
        if (!payload || payload.ok !== true || payload.authenticated !== true) {
            return false;
        }

        var nextPolicy = payload.policy && typeof payload.policy === 'object' ? payload.policy : null;
        var session = payload.session && typeof payload.session === 'object' ? payload.session : null;
        if (!nextPolicy || !session) {
            return false;
        }

        policy = nextPolicy;
        var nextActivityAt = timestamp(session.last_activity_at);
        var serverNow = timestamp(session.server_now);
        if (!serverStateIsCurrent(nextPolicy, nextActivityAt, serverNow)) {
            // Policy may change independently, but a delayed response must not
            // replace the newer activity/deadline already accepted by this tab.
            refreshClientDisplay();
            return true;
        }

        if (serverNow !== null) {
            serverClockOffsetSeconds = serverNow - (Date.now() / 1000);
        }
        lastActivityAt = nextActivityAt;
        lastAuthoritativeServerNow = serverNow;
        deadlineAt = timestamp(session.deadline_at);
        refreshClientDisplay();
        return true;
    }

    function applyRemoteDeadline(message) {
        if (!message || message.source === tabId || !policyIsActive()) {
            return false;
        }
        var remoteActivityAt = timestamp(message.last_activity_at);
        var remoteDeadline = timestamp(message.deadline_at);
        var remoteServerNow = timestamp(message.server_now);
        if (remoteActivityAt === null || remoteDeadline === null) {
            return false;
        }

        if (lastActivityAt !== null && remoteActivityAt < lastActivityAt) {
            return false;
        }
        if (lastActivityAt !== null && remoteActivityAt === lastActivityAt
            && deadlineAt !== null && remoteDeadline <= deadlineAt) {
            return false;
        }

        // Cross-tab notifications can advance the known activity, but they
        // never shorten a deadline already accepted by this tab. A later
        // authoritative server response remains free to apply a shorter,
        // current policy deadline.
        lastActivityAt = remoteActivityAt;
        if (deadlineAt === null || remoteDeadline > deadlineAt) {
            deadlineAt = remoteDeadline;
        }
        if (remoteServerNow !== null
            && (lastAuthoritativeServerNow === null || remoteServerNow > lastAuthoritativeServerNow)) {
            lastAuthoritativeServerNow = remoteServerNow;
        }
        if (!testMode) {
            hideWarning();
            updateCountdown();
        }
        return true;
    }

    function publishRefresh() {
        if (deadlineAt === null || lastActivityAt === null) {
            return;
        }
        var message = {
            type: 'session-activity',
            source: tabId,
            last_activity_at: lastActivityAt,
            deadline_at: deadlineAt,
            server_now: lastAuthoritativeServerNow,
            sent_at: Date.now()
        };
        if (channel) {
            channel.postMessage(message);
            return;
        }
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(message));
        } catch (_) {
            // Storage may be disabled; each tab still verifies against server.
        }
    }

    function configureCrossTabSync() {
        if (typeof window.BroadcastChannel === 'function') {
            try {
                channel = new window.BroadcastChannel(CHANNEL_NAME);
                channel.onmessage = function (event) {
                    applyRemoteDeadline(event.data);
                };
                return;
            } catch (_) {
                channel = null;
            }
        }

        window.addEventListener('storage', function (event) {
            if (event.key !== STORAGE_KEY || !event.newValue) {
                return;
            }
            try {
                applyRemoteDeadline(JSON.parse(event.newValue));
            } catch (_) {
                // Ignore malformed cross-tab messages.
            }
        });
    }

    function requestSessionState(isKeepalive) {
        if (requestInFlight) {
            if (isKeepalive) {
                return requestInFlight.then(
                    function () { return requestSessionState(true); },
                    function () { return requestSessionState(true); }
                );
            }
            return requestInFlight;
        }

        var requestOptions = {
            method: isKeepalive ? 'POST' : 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };
        if (isKeepalive) {
            requestOptions.headers['Content-Type'] = 'application/json';
            requestOptions.headers['X-CSRF-Token'] = csrfToken;
            requestOptions.body = JSON.stringify({ action: 'keepalive' });
        }

        requestInFlight = window.fetch(endpoint, requestOptions)
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (payload) {
                    if (isUnauthenticatedPayload(payload)) {
                        serverRedirect(payload);
                        return { authenticated: false };
                    }
                    if (!response.ok || !applyServerPayload(payload)) {
                        throw new Error(String((payload && payload.error) || 'No se pudo comprobar la sesión.'));
                    }
                    if (isKeepalive) {
                        publishRefresh();
                    }
                    return payload;
                });
            })
            .finally(function () {
                requestInFlight = null;
            });

        return requestInFlight;
    }

    function recheckExpiryWithServer() {
        var now = Date.now();
        if (expiryRecheckInFlight || (now - lastExpiryRecheckAt) < EXPIRY_RECHECK_DELAY_MS) {
            return;
        }
        expiryRecheckInFlight = true;
        lastExpiryRecheckAt = now;
        showWarning(0, true);
        requestSessionState(false)
            .catch(function () {
                // Connectivity failures cannot prove expiry. Keep the dialog
                // visible and retry rather than logging out a refreshed tab.
                showWarning(0, true);
            })
            .finally(function () {
                expiryRecheckInFlight = false;
            });
    }

    function updateCountdown() {
        if (!policyIsActive() || deadlineAt === null) {
            hideWarning();
            return;
        }
        var secondsRemaining = deadlineAt - nowSeconds();
        if (secondsRemaining <= 0) {
            recheckExpiryWithServer();
            return;
        }
        var warningSeconds = numeric(policy.security_idle_warning_seconds);
        if (warningSeconds !== null && secondsRemaining <= warningSeconds) {
            showWarning(secondsRemaining, false);
            return;
        }
        hideWarning();
    }

    function sendKeepalive(explicit) {
        if (!policyIsActive()) {
            return Promise.resolve();
        }
        if (!explicit && warningVisible) {
            // Once the warning is visible, incidental activity is insufficient:
            // the user must explicitly choose "Mantener sesión".
            return Promise.resolve();
        }
        return requestSessionState(true)
            .then(function (payload) {
                if (payload && payload.authenticated !== false) {
                    hideWarning();
                }
                return payload;
            })
            .catch(function () {
                if (explicit) {
                    showWarning(Math.max(0, (deadlineAt || nowSeconds()) - nowSeconds()), false);
                }
            });
    }

    function meaningfulKeyboardActivity(event) {
        if (event.defaultPrevented) {
            return false;
        }
        return !['Shift', 'Control', 'Alt', 'Meta', 'CapsLock', 'Tab'].includes(event.key);
    }

    function noteDeliberateActivity() {
        if (!policyIsActive() || warningVisible) {
            return;
        }
        var now = Date.now();
        if ((now - lastHeartbeatAt) < HEARTBEAT_THROTTLE_MS) {
            return;
        }
        lastHeartbeatAt = now;
        sendKeepalive(false);
    }

    function installActivityTracking() {
        document.addEventListener('pointerdown', noteDeliberateActivity, { passive: true });
        document.addEventListener('touchstart', noteDeliberateActivity, { passive: true });
        document.addEventListener('keydown', function (event) {
            if (meaningfulKeyboardActivity(event)) {
                noteDeliberateActivity();
            }
        });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                requestSessionState(false).catch(function () {});
            }
        });
    }

    function boot() {
        configureCrossTabSync();
        installActivityTracking();
        requestSessionState(false).catch(function () {});
        window.setInterval(updateCountdown, 1000);
        window.setInterval(function () {
            requestSessionState(false).catch(function () {});
        }, POLICY_REFRESH_MS);
    }

    if (testMode) {
        window.__crmSessionSecurityTestHooks = {
            applyServerPayload: applyServerPayload,
            applyRemoteDeadline: applyRemoteDeadline,
            getState: function () {
                return {
                    deadline_at: deadlineAt,
                    last_activity_at: lastActivityAt,
                    server_now: lastAuthoritativeServerNow,
                    policy: policy
                };
            }
        };
        return;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})();
