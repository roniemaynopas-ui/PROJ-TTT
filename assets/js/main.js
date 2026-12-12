/* =====================================================================
   MatiSafe - shared client JavaScript (UI chrome, modals, i18n, toasts)
   Exposes window.MatiSafe
   ===================================================================== */
(function () {
  'use strict';

  var M = window.MatiSafe = window.MatiSafe || {};
  var BASE = (window.MATISAFE && window.MATISAFE.baseUrl) || '/';

  /* ---- Translations (lightweight i18n for nav + a few labels) ---- */
  var DICT = {
    en: {
      'nav.dashboard':'Dashboard','nav.map':'Disaster Map','nav.centers':'Evacuation Centers',
      'nav.routes':'Evacuation Routes','nav.alerts':'Disaster Alerts','nav.hotlines':'Emergency Hotlines',
      'nav.report':'Report Incident','nav.myreports':'My Reports','nav.guide':'Preparedness Guide',
      'nav.profile':'Settings','nav.hazards':'Hazard Map','nav.incidents':'Incident Reports',
      'nav.barangays':'Barangays','nav.users':'Users','nav.audit':'Audit Logs'
    },
    fil: {
      'nav.dashboard':'Dashboard','nav.map':'Mapa ng Sakuna','nav.centers':'Mga Evacuation Center',
      'nav.routes':'Mga Daan papunta sa Center','nav.alerts':'Babala sa Sakuna','nav.hotlines':'Mga Hotline',
      'nav.report':'I-report ang Insidente','nav.myreports':'Aking Mga Report','nav.guide':'Gabay sa Paghahanda',
      'nav.profile':'Mga Setting','nav.hazards':'Mapa ng Panganib','nav.incidents':'Mga Report ng Insidente',
      'nav.barangays':'Mga Barangay','nav.users':'Mga Gumagamit','nav.audit':'Tala ng Gawain'
    }
  };

  M.applyLang = function (lang) {
    lang = (lang === 'fil') ? 'fil' : 'en';
    var d = DICT[lang] || DICT.en;
    document.querySelectorAll('[data-i18n]').forEach(function (el) {
      var key = el.getAttribute('data-i18n');
      if (d[key]) el.textContent = d[key];
    });
    var lbl = document.getElementById('langLabel');
    if (lbl) lbl.textContent = lang === 'fil' ? 'FIL' : 'EN';
    localStorage.setItem('matisafe_lang', lang);
  };

  M.setLang = function (lang) {
    M.applyLang(lang);
    M.toggleLang(document.getElementById('langBtn'), false);
  };

  M.toggleLang = function (btn, open) {
    var menu = document.getElementById('langMenu');
    if (!menu) return;
    var isOpen = open === false ? false : !menu.classList.contains('open');
    menu.classList.toggle('open', isOpen);
    if (btn) btn.setAttribute('aria-expanded', String(isOpen));
  };

  M.toggleProfile = function (btn) {
    var dd = document.getElementById('profileDropdown');
    if (!dd) return;
    var isOpen = !dd.classList.contains('open');
    dd.classList.toggle('open', isOpen);
    if (btn) btn.setAttribute('aria-expanded', String(isOpen));
  };

  /* ---- Sidebar (mobile) ---- */
  M.toggleSidebar = function () {
    var app = document.getElementById('app');
    if (app) app.classList.toggle('sidebar-open');
  };
  M.closeSidebar = function () {
    var app = document.getElementById('app');
    if (app) app.classList.remove('sidebar-open');
  };

  /* ---- Modals ---- */
  M.openModal = function (id) {
    var m = document.getElementById(id);
    if (m) {
      m.classList.add('open');
      window.setTimeout(function () {
        if (window.MatiSafeMap && window.MatiSafeMap.invalidateSize) window.MatiSafeMap.invalidateSize();
      }, 0);
    }
  };
  M.closeModal = function (id) {
    var m = document.getElementById(id);
    if (m) m.classList.remove('open');
  };
  // expose openModal/closeModal globally as the inline onclick expects
  window.openModal = M.openModal;
  window.closeModal = M.closeModal;

  // Close modal on backdrop click.
  document.addEventListener('click', function (ev) {
    if (ev.target && ev.target.classList && ev.target.classList.contains('modal')) {
      ev.target.classList.remove('open');
    }
  });
  // Auto-open modals marked data-open (used by edit pages).
  document.querySelectorAll('.modal[data-open]').forEach(function (m) { m.classList.add('open'); });

  /* ---- Toast notifications ---- */
  M.toast = function (msg, type) {
    type = type || 'info';
    var host = document.getElementById('toastHost');
    if (!host) { host = document.createElement('div'); host.id = 'toastHost'; host.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:200;display:flex;flex-direction:column;gap:8px'; document.body.appendChild(host); }
    var t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.textContent = msg;
    host.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; setTimeout(function(){ if (t.parentNode) t.parentNode.removeChild(t); }, 300); }, 3500);
  };

  /* ---- fetch helper (adds CSRF + JSON) ---- */
  M.api = function (path, opts) {
    opts = opts || {};
    opts.headers = Object.assign({ 'X-CSRF-Token': (window.MATISAFE && window.MATISAFE.csrf) || '' }, opts.headers || {});
    if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    return fetch(BASE.replace(/\/$/, '') + path, opts).then(function (r) {
      return r.json().then(function (j) { return { ok: r.ok, status: r.status, json: j }; });
    });
  };

  /* ---- Close dropdowns on outside click ---- */
  document.addEventListener('click', function (ev) {
    if (!ev.target.closest) return;
    if (!ev.target.closest('.lang-select')) { var lm = document.getElementById('langMenu'); if (lm) lm.classList.remove('open'); }
    if (!ev.target.closest('.profile-menu')) { var pd = document.getElementById('profileDropdown'); if (pd) pd.classList.remove('open'); }
  });

  /* ---- Esc closes modals/dropdowns ---- */
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      document.querySelectorAll('.modal.open').forEach(function (m) { m.classList.remove('open'); });
      ['langMenu','profileDropdown'].forEach(function (id) { var el = document.getElementById(id); if (el) el.classList.remove('open'); });
    }
  });

  /* ---- Apply saved language on load ---- */
  document.addEventListener('DOMContentLoaded', function () {
    M.applyLang((window.MATISAFE && window.MATISAFE.lang) || localStorage.getItem('matisafe_lang') || 'en');
  });
})();
