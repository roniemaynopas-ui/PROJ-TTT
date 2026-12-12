(function () {
  'use strict';

  var button = document.getElementById('pwaPushButton');
  if (!button) return;

  var M = window.MatiSafe = window.MatiSafe || {};
  var baseUrl = (M.PWA && M.PWA.baseUrl) || '/';
  var csrf = (window.MATISAFE && window.MATISAFE.csrf) || '';
  var config = null;

  function toast(message, type) {
    if (M.toast) M.toast(message, type || 'info');
    else window.alert(message);
  }

  function decodeKey(value) {
    var padding = '='.repeat((4 - value.length % 4) % 4);
    var base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    var raw = window.atob(base64);
    var bytes = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
  }

  function request(action, subscription) {
    return fetch(baseUrl + 'api/push.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ action: action, subscription: subscription })
    }).then(function (response) {
      return response.json().then(function (result) {
        if (!response.ok || !result.ok) throw new Error(result.error || 'Could not update notification settings.');
        return result;
      });
    });
  }

  function setButton(subscription) {
    button.hidden = false;
    button.textContent = subscription ? 'Alerts On · Turn Off' : 'Enable Alerts';
    button.setAttribute('aria-pressed', subscription ? 'true' : 'false');
  }

  function loadState() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window) || !window.isSecureContext) return;
    fetch(baseUrl + 'api/push.php', { credentials: 'same-origin', cache: 'no-store' }).then(function (response) {
      return response.json();
    }).then(function (result) {
      if (!result.ok || !result.enabled || !result.publicKey) return;
      config = result;
      return navigator.serviceWorker.ready.then(function (registration) {
        return registration.pushManager.getSubscription();
      });
    }).then(function (subscription) {
      if (config) {
        setButton(subscription);
        if (subscription) request('subscribe', subscription.toJSON()).catch(function (error) {
          console.error('Could not synchronize this push subscription:', error);
        });
      }
    }).catch(function (error) {
      console.error('Could not load MatiSafe notification settings:', error);
    });
  }

  button.addEventListener('click', function () {
    if (!config) {
      toast('Emergency push notifications are not configured on this MatiSafe server.', 'error');
      return;
    }
    var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (isIos && !standalone) {
      toast('On iPhone or iPad, add MatiSafe to your Home Screen before enabling notifications.', 'info');
      if (M.PWA && M.PWA.showInstallHelp) M.PWA.showInstallHelp();
      return;
    }
    navigator.serviceWorker.ready.then(function (registration) {
      return registration.pushManager.getSubscription().then(function (subscription) {
        if (subscription) {
          return request('unsubscribe', subscription.toJSON()).then(function () {
            return subscription.unsubscribe();
          }).then(function () {
            setButton(null);
            toast('Emergency notifications are turned off.', 'success');
          });
        }
        return Notification.requestPermission().then(function (permission) {
          if (permission !== 'granted') throw new Error('Notification permission was not granted. Change it in your browser settings to enable alerts.');
          return registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: decodeKey(config.publicKey)
          });
        }).then(function (created) {
          return request('subscribe', created.toJSON()).then(function () {
            setButton(created);
            toast('Emergency notifications are enabled on this device.', 'success');
          }).catch(function (error) {
            return created.unsubscribe().then(function () { throw error; });
          });
        });
      });
    }).catch(function (error) {
      toast(error.message || 'Could not enable emergency notifications.', 'error');
    });
  });

  loadState();
})();
