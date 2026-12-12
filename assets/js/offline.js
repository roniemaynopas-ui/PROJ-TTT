/* =====================================================================
   MatiSafe - Offline mode (native JS)
   - Connectivity indicators
   - Caches hotlines / centers in localStorage, never active alerts
   - Queues incident reports submitted while offline and syncs on reconnect
   - NEVER reports an offline report as delivered until the server confirms.
   ===================================================================== */
(function () {
  'use strict';
  var M = window.MatiSafe = window.MatiSafe || {};
  var BASE = (window.MATISAFE && window.MATISAFE.csrf) ? ((window.MATISAFE.baseUrl) || '/') : '/';
  var OFF = M.Offline = {};
  var KEY_PENDING = 'matisafe_pending_reports';
  var KEY_CACHE = 'matisafe_cache';
  var KEY_CACHE_TS = 'matisafe_cache_ts';

  function el(id) { return document.getElementById(id); }

  OFF.isOnline = function () { return navigator.onLine; };

  /* ---- Connectivity UI ---- */
  OFF.updateIndicators = function () {
    var online = navigator.onLine;
    var nodes = document.querySelectorAll('.conn-status');
    nodes.forEach(function (n) {
      n.setAttribute('data-online', online ? '1' : '0');
      var lbl = n.querySelector('.conn-label');
      if (lbl) lbl.textContent = online ? 'Online' : 'Offline';
    });
    var ds = el('dashStatusLabel');
    if (ds) ds.textContent = online ? 'System Online' : 'Offline — cached data';
    var rl = el('refreshLabel'); if (rl) rl.textContent = online ? 'Live' : 'Offline';
    var banner = el('offlineNotice');
    if (banner) {
      banner.hidden = online;
      if (!online) {
        var savedAt = OFF.cacheAge();
        var stamp = el('offlineDataTime');
        if (stamp) stamp.textContent = savedAt ? 'Saved copy: ' + savedAt.toLocaleString() + '.' : 'No saved data timestamp is available.';
      }
    }
  };

  /* ---- Cache helpers ---- */
  function readCache() {
    try { return JSON.parse(localStorage.getItem(KEY_CACHE) || '{}'); } catch (e) { return {}; }
  }
  function writeCache(obj) {
    try {
      localStorage.setItem(KEY_CACHE, JSON.stringify(obj));
      localStorage.setItem(KEY_CACHE_TS, new Date().toISOString());
    } catch (e) { /* quota */ }
  }
  OFF.cacheAge = function () {
    var ts = localStorage.getItem(KEY_CACHE_TS);
    if (!ts) return null;
    return new Date(ts);
  };

  /** Fetch and cache contacts and evacuation centers for offline use. */
  OFF.refreshCache = function () {
    if (!navigator.onLine) return;
    var c = readCache();
    Promise.all([
      fetch(BASE + 'api/hotlines.php').then(function (r) { return r.json(); }).catch(function () { return null; }),
      fetch(BASE + 'api/centers.php').then(function (r) { return r.json(); }).catch(function () { return null; })
    ]).then(function (results) {
      var refreshed = false;
      if (results[0] && results[0].ok) {
        c.hotlines = results[0].data;
        c.hotlinesCachedAt = results[0].serverTime || new Date().toISOString();
        refreshed = true;
      }
      if (results[1] && results[1].ok) {
        c.centers = results[1].data;
        c.centersCachedAt = new Date().toISOString();
        refreshed = true;
      }
      delete c.alerts;
      if (refreshed) writeCache(c);
    });
  };

  /** Return cached data, marking whether it is stale. */
  OFF.getCached = function () {
    var c = readCache();
    c._cachedAt = localStorage.getItem(KEY_CACHE_TS);
    c._online = navigator.onLine;
    return c;
  };

  /* ---- Pending report queue ---- */
  function readQueue() {
    try { return JSON.parse(localStorage.getItem(KEY_PENDING) || '[]'); } catch (e) { return []; }
  }
  function writeQueue(q) {
    try { localStorage.setItem(KEY_PENDING, JSON.stringify(q)); } catch (e) { MatiSafe.toast('Storage full — cannot save offline report.', 'error'); }
  }
  OFF.pendingCount = function () { return readQueue().length; };

  /** Queue a report from a form element (used when offline). */
  OFF.queueFromForm = function (form, photoDataUrl) {
    var data = {
      client_ref: genRef(),
      incident_type: form.incident_type.value,
      title: form.title.value,
      description: form.description.value,
      barangay_id: form.barangay_id.value,
      specific_location: form.specific_location.value,
      incident_datetime: form.incident_datetime.value,
      latitude: form.latitude.value || null,
      longitude: form.longitude.value || null,
      photo: photoDataUrl || null,    // base64 (downscaled), only stored offline
      queuedAt: new Date().toISOString()
    };
    var q = readQueue(); q.push(data); writeQueue(q);
    return data.client_ref;
  };

  function genRef() {
    function s4() { return Math.floor((1 + Math.random()) * 0x10000).toString(16).slice(1); }
    var d = new Date();
    return 'R' + String(d.getFullYear()).slice(2) + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0') + '-' + s4();
  }

  /** Sync all queued reports to the server. */
  OFF.syncQueue = function () {
    if (!navigator.onLine) return;
    var q = readQueue();
    if (!q.length) return;
    MatiSafe.toast('Syncing ' + q.length + ' offline report(s)…', 'info');
    q.forEach(function (item) {
      // Strip the base64 photo (server upload handled separately if needed); text sync first.
      var payload = Object.assign({}, item);
      delete payload.photo; delete payload.queuedAt;
      fetch(BASE + 'api/incidents.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.MATISAFE && window.MATISAFE.csrf) || '' },
        body: JSON.stringify(payload)
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (res && res.ok) {
          removePending(item.client_ref);
          MatiSafe.toast('Report ' + item.client_ref + ' delivered.', 'success');
          updatePendingBadge();
        }
      }).catch(function () { /* leave in queue; retry later */ });
    });
  };

  function removePending(ref) {
    var q = readQueue().filter(function (x) { return x.client_ref !== ref; });
    writeQueue(q);
  }

  function updatePendingBadge() {
    var badge = el('pendingBadge');
    var n = OFF.pendingCount();
    if (badge) { badge.textContent = n; badge.style.display = n ? '' : 'none'; }
    // Show a notice on my-reports page if there are pending reports.
    var notice = el('pendingNotice');
    if (notice) {
      if (n) {
        notice.style.display = '';
        notice.innerHTML = '<div class="alert alert-info">You have <strong>' + n + '</strong> report(s) saved offline. They will be delivered automatically when you reconnect.</div>';
      } else {
        notice.style.display = 'none';
      }
    }
  }

  /** Downscale an uploaded image to a small dataURL for offline storage. */
  OFF.downscaleImage = function (file, cb) {
    if (!file || !window.FileReader || !window.Image) { cb(null); return; }
    if (file.size > 5 * 1024 * 1024) { cb(null); return; }
    var fr = new FileReader();
    fr.onload = function () {
      var img = new Image();
      img.onload = function () {
        var max = 900, canvas = document.createElement('canvas'), w = img.width, h = img.height;
        if (w > max) { h = h * (max / w); w = max; }
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
        try { cb(canvas.toDataURL('image/jpeg', 0.7)); } catch (e) { cb(null); }
      };
      img.onerror = function () { cb(null); };
      img.src = fr.result;
    };
    fr.onerror = function () { cb(null); };
    fr.readAsDataURL(file);
  };

  /* ---- Boot ---- */
  document.addEventListener('DOMContentLoaded', function () {
    OFF.updateIndicators();
    updatePendingBadge();
    OFF.refreshCache();
    OFF.syncQueue();
  });
  window.addEventListener('online', function () {
    OFF.updateIndicators();
    OFF.refreshCache();
    OFF.syncQueue();
    MatiSafe.toast('Back online — syncing data.', 'success');
  });
  window.addEventListener('offline', function () {
    OFF.updateIndicators();
    MatiSafe.toast('You are offline. Reports will be saved locally.', 'info');
  });

  // Expose for inline scripts
  M.Offline = OFF;
})();
