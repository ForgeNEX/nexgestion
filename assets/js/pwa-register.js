(function () {
  if (!('serviceWorker' in navigator)) {
    return;
  }
  var PUSH_PROMPT_KEY = 'crm_push_prompt_v1';
  var PUSH_PROMPT_COOLDOWN_MS = 7 * 24 * 60 * 60 * 1000; // 7 días

  function urlBase64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var rawData = window.atob(base64);
    var outputArray = new Uint8Array(rawData.length);
    for (var i = 0; i < rawData.length; ++i) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  }

  async function registerPushSubscription(registration) {
    if (!('PushManager' in window)) {
      return;
    }
    if (!('Notification' in window)) {
      return;
    }
    if (Notification.permission !== 'granted') {
      return;
    }
    try {
      var keyResp = await fetch('actions/notifications/push_public_key.php', { credentials: 'same-origin' });
      if (!keyResp.ok) return;
      var keyData = await keyResp.json();
      if (!keyData || !keyData.ok || !keyData.public_key) return;

      var existing = await registration.pushManager.getSubscription();
      var subscription = existing;
      if (!subscription) {
        subscription = await registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: urlBase64ToUint8Array(String(keyData.public_key))
        });
      }
      if (!subscription) return;

      await fetch('actions/notifications/push_subscribe.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(subscription)
      });
    } catch (e) {
      // noop
    }
  }

  function shouldPromptForPushPermission() {
    if (!('Notification' in window)) return false;
    if (Notification.permission !== 'default') return false;
    try {
      var last = Number(localStorage.getItem(PUSH_PROMPT_KEY) || '0');
      if (!Number.isFinite(last) || last <= 0) return true;
      return (Date.now() - last) > PUSH_PROMPT_COOLDOWN_MS;
    } catch (e) {
      return true;
    }
  }

  window.addEventListener('load', function () {
    var serviceWorkerUrl = 'service-worker.js';
    if (window.CRM_ASSET_VERSION) {
      serviceWorkerUrl += '?build=' + encodeURIComponent(String(window.CRM_ASSET_VERSION));
    }
    navigator.serviceWorker.register(serviceWorkerUrl).then(function (registration) {
      if (shouldPromptForPushPermission()) {
        Notification.requestPermission().then(function () {
          try { localStorage.setItem(PUSH_PROMPT_KEY, String(Date.now())); } catch (e) {}
          registerPushSubscription(registration);
        }).catch(function () {
          try { localStorage.setItem(PUSH_PROMPT_KEY, String(Date.now())); } catch (e) {}
        });
        return;
      }
      registerPushSubscription(registration);
    }).catch(function () {
      // noop
    });
  });
})();
