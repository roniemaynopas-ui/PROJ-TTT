/* =====================================================================
   MatiSafe - Resident dashboard & alerts auto-refresh
   ===================================================================== */
(function () {
  'use strict';
  var M = window.MatiSafe = window.MatiSafe || {};
  var BASE = (window.MATISAFE && window.MATISAFE.baseUrl) || '/';
  var DASH_INTERVAL = 30000;   // 30s
  var ALERT_INTERVAL = 60000;  // 60s

  function el(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]; }); }

  /* ---- Dashboard stat + banner refresh ---- */
  function refreshDashboard() {
    if (!el('statAlerts') && !el('topAlertBanner')) return; // not on dashboard
    fetch(BASE + 'api/dashboard.php', { headers: { 'X-CSRF-Token': (window.MATISAFE && window.MATISAFE.csrf) || '' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) return;
        var s = res.stats || {};
        if (el('statAlerts')) el('statAlerts').textContent = s.activeAlerts;
        setStatus(res.online);
      }).catch(function () { setStatus(false); });
  }

  function setStatus(online) {
    var cs = el('connStatus');
    if (cs) { cs.setAttribute('data-online', online ? '1' : '0'); var l = cs.querySelector('.conn-label'); if (l) l.textContent = online ? 'Online' : 'Offline'; }
    var ds = el('dashStatus'), dsl = el('dashStatusLabel');
    if (ds) ds.querySelector('.conn-dot');
    if (dsl) dsl.textContent = online ? 'System Online' : 'Offline — showing cached data';
  }

  /* ---- Alerts page live refresh ---- */
  function refreshAlertsPage() {
    var list = el('alertsList');
    if (!list) return;
    fetch(BASE + 'api/alerts.php', { headers: { 'X-CSRF-Token': (window.MATISAFE && window.MATISAFE.csrf) || '' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) return;
        renderAlertsList(list, res.data || []);
        var lr = el('lastRefresh');
        if (lr) lr.textContent = 'Updated ' + new Date().toLocaleTimeString();
        var rl = el('refreshLabel'); if (rl) rl.textContent = navigator.onLine ? 'Live' : 'Offline';
      }).catch(function () {
        var rl = el('refreshLabel'); if (rl) rl.textContent = 'Offline';
      });
  }

  function renderAlertsList(host, alerts) {
    if (!alerts.length) {
      host.innerHTML = '<div class="card empty-state"><p>No active emergency alerts at this time. Stay prepared.</p></div>';
      return;
    }
    host.innerHTML = alerts.map(function (a) {
      var bgy = a.barangays && a.barangays.length ? a.barangays.join(', ') : '—';
      return '' +
        '<article class="alert-card sev-' + a.severity + '">' +
          '<div class="alert-card-head">' +
            '<span class="badge ' + a.severityClass + '">' + a.severityLabel + '</span>' +
            '<span class="badge-sub">' + esc(a.typeLabel) + '</span>' +
            '<span class="muted small" style="margin-left:auto">' + esc(a.publishedAt || '') + '</span>' +
          '</div>' +
          '<h3>' + esc(a.title) + '</h3>' +
          '<p>' + esc(a.description) + '</p>' +
          '<p class="muted small"><strong>Affected barangays:</strong> ' + esc(bgy) + '</p>' +
          (a.action ? '<p class="action-box"><strong>Recommended action:</strong> ' + esc(a.action) + '</p>' : '') +
          '<p class="muted small">Source: ' + esc(a.source || '—') + ' · Authority: ' + esc(a.authority || '—') + ' · Expires: ' + esc(a.expiresAt || '—') + '</p>' +
        '</article>';
    }).join('');
  }

  /* ---- Boot ---- */
  document.addEventListener('DOMContentLoaded', function () {
    // first paint
    refreshDashboard();
    refreshAlertsPage();
    // intervals
    setInterval(refreshDashboard, DASH_INTERVAL);
    setInterval(refreshAlertsPage, ALERT_INTERVAL);
    // when returning online, refresh immediately
    window.addEventListener('online', function () { refreshDashboard(); refreshAlertsPage(); });
  });
})();
