'use strict';

var CACHE_PREFIX = 'matisafe-pwa-';
var SHELL_CACHE = CACHE_PREFIX + 'shell-v2';
var DATA_CACHE = CACHE_PREFIX + 'public-data-v2';
var BASE_URL = new URL('./', self.location.href);
var OFFLINE_URL = new URL('offline.html', BASE_URL).href;
var SHELL_ASSETS = [
  'offline.html',
  'manifest.webmanifest',
  'assets/images/pwa-192.png',
  'assets/images/pwa-512.png',
  'assets/images/pwa-maskable-512.png',
  'assets/images/pwa-180.png',
  'assets/images/matisafe-emblem-circle.png',
  'assets/css/style.css',
  'assets/css/resident.css',
  'assets/css/admin.css',
  'assets/js/main.js',
  'assets/js/offline.js',
  'assets/js/pwa.js',
  'assets/js/push.js'
];
var SAFE_DATA_ENDPOINTS = ['api/hotlines.php', 'api/centers.php'];

function offlineResponse() {
  return caches.match(OFFLINE_URL).then(function (response) {
    if (!response) {
      return new Response('MatiSafe is offline. Reconnect and try again.', {
        status: 503,
        headers: { 'Content-Type': 'text/plain; charset=utf-8' }
      });
    }
    return response.text().then(function (html) {
      html = html.replace(/<head>/i, '<head><base href="' + BASE_URL.href + '">');
      var headers = new Headers(response.headers);
      headers.delete('Content-Length');
      headers.delete('Content-Encoding');
      headers.set('Content-Type', 'text/html; charset=utf-8');
      return new Response(html, {
        status: response.status,
        statusText: response.statusText,
        headers: headers
      });
    });
  });
}

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(SHELL_CACHE).then(function (cache) {
    return cache.addAll(SHELL_ASSETS.map(function (path) { return new URL(path, BASE_URL).href; }));
  }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (key) {
      return key.indexOf(CACHE_PREFIX) === 0 && key !== SHELL_CACHE && key !== DATA_CACHE;
    }).map(function (key) { return caches.delete(key); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('message', function (event) {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', function (event) {
  var request = event.request;
  if (request.method !== 'GET') return;

  var url = new URL(request.url);
  if (url.origin !== self.location.origin || url.pathname.indexOf(new URL('.', BASE_URL).pathname) !== 0) return;

  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(offlineResponse));
    return;
  }

  var relativePath = url.pathname.slice(new URL('.', BASE_URL).pathname.length);
  if (SAFE_DATA_ENDPOINTS.indexOf(relativePath) !== -1) {
    event.respondWith(fetch(request).then(function (response) {
      var type = response.headers.get('Content-Type') || '';
      if (response.ok && type.indexOf('application/json') !== -1) {
        var copy = response.clone();
        var cachedAt = new Date().toISOString();
        var headers = new Headers(copy.headers);
        headers.set('X-MatiSafe-Cached-At', cachedAt);
        return copy.arrayBuffer().then(function (body) {
          return caches.open(DATA_CACHE).then(function (cache) {
            return cache.put(request, new Response(body, {
              status: copy.status,
              statusText: copy.statusText,
              headers: headers
            })).then(function () { return response; });
          });
        });
      }
      return response;
    }).catch(function () {
      return caches.open(DATA_CACHE).then(function (cache) {
        return cache.match(request).then(function (cached) {
          if (!cached) return new Response(JSON.stringify({ ok: false, error: 'Offline data unavailable.' }), {
            status: 503,
            headers: { 'Content-Type': 'application/json; charset=utf-8' }
          });
          var headers = new Headers(cached.headers);
          headers.set('X-MatiSafe-Data-Status', 'cached');
          return cached.arrayBuffer().then(function (body) {
            return new Response(body, { status: cached.status, headers: headers });
          });
        });
      });
    }));
    return;
  }

  if (url.pathname.indexOf(new URL('.', BASE_URL).pathname + 'assets/') === 0 ||
      url.pathname === new URL('manifest.webmanifest', BASE_URL).pathname) {
    var update = fetch(request).then(function (response) {
      if (response.ok) {
        var copy = response.clone();
        return caches.open(SHELL_CACHE).then(function (cache) {
          return cache.put(request, copy).then(function () { return response; });
        });
      }
      return response;
    }).catch(function () { return null; });
    event.waitUntil(update.then(function () {}));
    event.respondWith(caches.match(request, { ignoreSearch: true }).then(function (cached) {
      return cached || update.catch(function () {
        return new Response('', { status: 503, statusText: 'Offline asset unavailable' });
      }).then(function (response) {
        return response || new Response('', { status: 503, statusText: 'Offline asset unavailable' });
      });
    }));
  }
});

self.addEventListener('push', function (event) {
  var payload = {};
  try { payload = event.data ? event.data.json() : {}; } catch (error) {
    payload = { title: 'MatiSafe Emergency Alert', body: 'Open MatiSafe to review the latest official alert.' };
  }
  var options = {
    body: payload.body || 'Open MatiSafe to review the latest official alert.',
    icon: new URL('assets/images/pwa-192.png', BASE_URL).href,
    badge: new URL('assets/images/pwa-180.png', BASE_URL).href,
    tag: payload.tag || 'matisafe-emergency-alert',
    renotify: true,
    data: { url: payload.url || 'resident/alerts.php' }
  };
  event.waitUntil(self.registration.showNotification(payload.title || 'MatiSafe Emergency Alert', options));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var target = new URL(event.notification.data && event.notification.data.url || 'resident/alerts.php', BASE_URL);
  if (target.origin !== self.location.origin || target.pathname.indexOf(new URL('.', BASE_URL).pathname) !== 0) {
    target = new URL('resident/alerts.php', BASE_URL);
  }
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {
    for (var i = 0; i < clients.length; i++) {
      if (clients[i].url.indexOf(BASE_URL.href) === 0 && 'focus' in clients[i]) {
        return clients[i].navigate(target.href).then(function (client) { return client.focus(); });
      }
    }
    return self.clients.openWindow(target.href);
  }));
});
