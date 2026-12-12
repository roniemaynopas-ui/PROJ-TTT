(function () {
  'use strict';

  var baseMeta = document.querySelector('meta[name="application-base"]');
  var baseUrl = baseMeta ? baseMeta.content : '/';
  if (baseUrl.charAt(baseUrl.length - 1) !== '/') baseUrl += '/';
  var installPrompt = null;
  var registration = null;
  var installButton = document.getElementById('pwaInstallButton');
  var helpBackdrop = document.getElementById('pwaInstallBackdrop');
  var isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var M = window.MatiSafe = window.MatiSafe || {};
  var PWA = M.PWA = {};

  function updateOfflineNotice() {
    var notice = document.getElementById('offlineNotice') || document.getElementById('publicOfflineNotice');
    if (!notice && !navigator.onLine) {
      notice = document.createElement('div');
      notice.id = 'pwaOfflineNotice';
      notice.className = 'offline-banner pwa-offline-fab';
      notice.setAttribute('role', 'status');
      notice.setAttribute('aria-live', 'polite');
      document.body.appendChild(notice);
    }
    if (notice) {
      notice.hidden = navigator.onLine;
      if (!navigator.onLine && notice.id === 'pwaOfflineNotice') {
        notice.textContent = 'OFFLINE MODE — Saved contacts and center details may be outdated. Live alerts, maps, and route information require internet.';
      }
    }
  }

  function showInstallHelp() {
    if (!helpBackdrop) {
      helpBackdrop = document.createElement('div');
      helpBackdrop.id = 'pwaInstallBackdrop';
      helpBackdrop.className = 'pwa-install-backdrop';
      helpBackdrop.hidden = true;
      helpBackdrop.innerHTML =
        '<section class="pwa-install-dialog" role="dialog" aria-modal="true" aria-labelledby="pwaInstallTitle">' +
        '<button class="icon-btn pwa-install-close" type="button" aria-label="Close install instructions">&times;</button>' +
        '<h2 id="pwaInstallTitle">Install MatiSafe</h2>' +
        '<p>Add MatiSafe to your home screen for a full-screen app experience.</p>' +
        '<ul><li><strong>Android / desktop:</strong> use your browser menu and choose <em>Install app</em> or <em>Add to Home Screen</em>.</li>' +
        '<li><strong>iPhone / iPad:</strong> open this page in Safari, tap <em>Share</em>, then <em>Add to Home Screen</em>.</li></ul>' +
        '<p class="muted small">Installation and offline support require HTTPS. Localhost is supported for development.</p>' +
        '</section>';
      document.body.appendChild(helpBackdrop);
      helpBackdrop.querySelector('button').addEventListener('click', hideInstallHelp);
      helpBackdrop.addEventListener('click', function (event) {
        if (event.target === helpBackdrop) hideInstallHelp();
      });
    }
    helpBackdrop.hidden = false;
    var closeButton = helpBackdrop.querySelector('button');
    if (closeButton) closeButton.focus();
  }

  function hideInstallHelp() {
    if (helpBackdrop) helpBackdrop.hidden = true;
    if (installButton) installButton.focus();
  }

  if (!installButton) {
    installButton = document.createElement('button');
    installButton.type = 'button';
    installButton.id = 'pwaInstallButton';
    installButton.className = 'btn btn-primary pwa-install-fab';
    installButton.textContent = 'Install MatiSafe';
    document.body.appendChild(installButton);
  }

  if (helpBackdrop) {
    var close = document.getElementById('pwaInstallClose');
    if (close) close.addEventListener('click', hideInstallHelp);
    helpBackdrop.addEventListener('click', function (event) {
      if (event.target === helpBackdrop) hideInstallHelp();
    });
  }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && helpBackdrop && !helpBackdrop.hidden) hideInstallHelp();
  });

  if (isStandalone) installButton.hidden = true;
  installButton.addEventListener('click', function () {
    if (!installPrompt) {
      showInstallHelp();
      return;
    }
    installPrompt.prompt();
    installPrompt.userChoice.then(function (choice) {
      if (choice && choice.outcome === 'accepted') installButton.hidden = true;
      installPrompt = null;
    }).catch(function () {
      installPrompt = null;
      showInstallHelp();
    });
  });

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    installPrompt = event;
    installButton.hidden = isStandalone;
  });
  window.addEventListener('appinstalled', function () {
    installButton.hidden = true;
    if (M.toast) M.toast('MatiSafe was installed.', 'success');
  });
  window.addEventListener('online', updateOfflineNotice);
  window.addEventListener('offline', updateOfflineNotice);
  updateOfflineNotice();

  function showUpdateButton(worker) {
    var button = document.getElementById('pwaUpdateButton');
    if (!button) {
      button = document.createElement('button');
      button.id = 'pwaUpdateButton';
      button.type = 'button';
      button.className = 'btn btn-primary pwa-update-button';
      button.textContent = 'Update MatiSafe';
      document.body.appendChild(button);
    }
    button.hidden = false;
    button.onclick = function () {
      button.disabled = true;
      worker.postMessage({ type: 'SKIP_WAITING' });
    };
  }

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(baseUrl + 'sw.js', { updateViaCache: 'none' }).then(function (reg) {
      registration = reg;
      PWA.registration = reg;
      if (reg.waiting && navigator.serviceWorker.controller) showUpdateButton(reg.waiting);
      reg.addEventListener('updatefound', function () {
        var worker = reg.installing;
        if (!worker) return;
        worker.addEventListener('statechange', function () {
          if (worker.state === 'installed' && navigator.serviceWorker.controller) showUpdateButton(worker);
        });
      });
      reg.update().catch(function () {});
    }).catch(function (error) {
      console.error('MatiSafe service worker registration failed:', error);
    });

    var hadController = Boolean(navigator.serviceWorker.controller);
    var reloadingForUpdate = false;
    navigator.serviceWorker.addEventListener('controllerchange', function () {
      if (!hadController) {
        hadController = true;
        return;
      }
      if (!reloadingForUpdate) {
        reloadingForUpdate = true;
        window.location.reload();
      }
    });
  }

  PWA.baseUrl = baseUrl;
  PWA.showInstallHelp = showInstallHelp;
})();
