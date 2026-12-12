/* =====================================================================
   MatiSafe - Leaflet map controller (OpenStreetMap)
   Exposes window.MatiSafeMap. Requires Leaflet (L) loaded before this file.
   Modes (data-mode on the container):
     preview : resident dashboard mini-map
     full    : resident disaster-map page
     route   : resident evacuation-route page
     admin   : admin hazard-map page (with rectangle draw helper)
   ===================================================================== */
(function () {
  'use strict';
  if (!window.L) { console.warn('Leaflet not loaded — map disabled.'); return; }

  var CFG = window.MAPCFG || {};
  var BASE = (window.MATISAFE && window.MATISAFE.baseUrl) || '/';
  var M = window.MatiSafeMap = {};
  var state = {
    map: null, mode: null, container: null,
    centerLayer: null, centerMarkers: [],
    hazardLayers: {}, incidentLayer: null,
    userMarker: null, userLatLng: null,
    routeLayer: null, destLatLng: null,
    draw: {
      active: false, kind: null, first: null, points: [],
      tmpRect: null, draftLayer: null, geometryLayer: null, vertexMarkers: [], geometry: null
    }
  };

  var COLORS = {
    open: '#28A745', standby: '#F5A623', full: '#D92732', closed: '#9aa6b5',
    high: '#D92732', moderate: '#F5A623', low: '#E6C400', safe: '#28A745',
    submitted: '#9aa6b5', under_review: '#F5A623', verified: '#0879E8',
    responding: '#7c5cff', resolved: '#28A745', rejected: '#D92732'
  };

  function el(id) { return document.getElementById(id); }
  function fmt(n, d) { return Number(n).toFixed(d || 2); }

  /* ---------- init ---------- */
  function init() {
    var c = el('map') || el('dashMap') || el('adminMap');
    if (!c) return;
    state.container = c;
    state.mode = c.getAttribute('data-mode') || 'full';

    state.map = L.map(c, { zoomControl: false, attributionControl: true }).setView(
      [CFG.lat || 6.9549, CFG.lng || 126.2160], CFG.zoom || 14
    );

    var streetLayer = L.tileLayer(CFG.tile || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: CFG.attr || '&copy; OpenStreetMap contributors'
    }).addTo(state.map);
    var satelliteLayer = L.tileLayer(
      'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
      { maxZoom: 19, attribution: 'Tiles &copy; Esri — Sources: Esri, Maxar, Earthstar Geographics' }
    );
    if (state.mode === 'full' || state.mode === 'admin') {
      L.control.layers({
        'Street map': streetLayer,
        'Satellite imagery': satelliteLayer
      }, null, { position: 'topright' }).addTo(state.map);
    }

    L.control.zoom({ position: 'topleft' }).addTo(state.map);

    // Detect tile load failures (offline) to show the note.
    var note = el('mapOfflineNote');
    var tileErrorTimer = null;
    state.map.on('tileerror', function () {
      if (note) note.hidden = false;
    });

    // Load data layers (skip in route-only mode which only needs centers for reference).
    loadCenters();
    loadHazards();
    if (state.mode !== 'admin') loadIncidents();

    wireControls();

    // If route page has a preset destination, focus it.
    if (state.mode === 'route' && CFG.presetCenter) {
      presetDestination(CFG.presetCenter);
    }
  }

  /* ---------- data loaders ---------- */
  function loadCenters() {
    fetch(BASE + 'api/centers.php').then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.ok) return;
      renderCenters(res.data || []);
      // In route mode, no markers by default until a destination is chosen.
      if (state.mode === 'route') { if (state.centerLayer) state.map.removeLayer(state.centerLayer); }
    }).catch(function () {});
  }

  function loadHazards() {
    fetch(BASE + 'api/hazards.php').then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.features) return;
      renderHazards(res);
    }).catch(function () {});
  }

  function loadIncidents() {
    fetch(BASE + 'api/incidents.php').then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.ok) return;
      renderIncidents(res.data || []);
    }).catch(function () {});
  }

  /* ---------- renderers ---------- */
  function renderCenters(data) {
    if (state.centerLayer) state.map.removeLayer(state.centerLayer);
    state.centerMarkers = [];
    state.centerLayer = L.layerGroup();
    data.forEach(function (c) {
      var color = COLORS[c.availability] || '#9aa6b5';
      var mk = L.circleMarker([c.lat, c.lng], {
        radius: 9, color: '#fff', weight: 2, fillColor: color, fillOpacity: .95
      });
      var amen = (c.amenities && c.amenities.length) ? c.amenities.join(', ') : 'None';
      mk.bindPopup(
        '<h4>' + esc(c.name) + '</h4>' +
        '<div class="popup-row"><strong>Status:</strong> ' + esc(titleCase(c.availability)) + '</div>' +
        '<div class="popup-row"><strong>Barangay:</strong> ' + esc(c.barangay || '—') + '</div>' +
        '<div class="popup-row"><strong>Address:</strong> ' + esc(c.address || '—') + '</div>' +
        '<div class="popup-row"><strong>Occupancy:</strong> ' + c.occupancy + ' / ' + c.capacity + ' (' + c.occupancyPct + '%)</div>' +
        '<div class="popup-row"><strong>Free spaces:</strong> ' + c.free + '</div>' +
        '<div class="popup-row"><strong>Contact:</strong> ' + esc(c.phone || '—') + '</div>' +
        '<div class="popup-row"><strong>Amenities:</strong> ' + esc(amen) + '</div>' +
        (state.mode !== 'admin' ? '<div class="popup-row"><a href="' + BASE + 'resident/evacuation-route.php?center=' + c.id + '">Get route →</a></div>' : '')
      );
      mk.on('click', function () { showCenterInfo(c); });
      state.centerLayer.addLayer(mk);
      state.centerMarkers.push({ id: c.id, marker: mk, data: c });
    });
    if (state.mode !== 'route') state.centerLayer.addTo(state.map);
    else state.centerLayer.addTo(state.map); // show reference markers on route page too
  }

  function renderHazards(fc) {
    Object.keys(state.hazardLayers).forEach(function (k) {
      if (state.hazardLayers[k]) state.map.removeLayer(state.hazardLayers[k]);
    });
    state.hazardLayers = {};
    var byType = { flood: [], landslide: [], tsunami: [], storm_surge: [] };
    fc.features.forEach(function (f) {
      var t = f.properties.hazard_type;
      if (!byType[t]) byType[t] = [];
      byType[t].push(f);
    });
    Object.keys(byType).forEach(function (type) {
      var group = L.layerGroup();
      byType[type].forEach(function (f) {
        var color = COLORS[f.properties.risk_level] || '#9aa6b5';
        var lyr = L.geoJSON(f, {
          style: { color: color, weight: 2, fillColor: color, fillOpacity: .35, dashArray: f.properties.risk_level === 'safe' ? null : '4' }
        });
        lyr.eachLayer(function (l) {
          l.bindPopup(hazardPopup(f.properties));
          l.on('click', function () { showHazardInfo(f.properties); });
        });
        group.addLayer(lyr);
      });
      state.hazardLayers[type] = group;
      // Respect checkbox state (default checked on full map).
      var cb = document.querySelector('.hazard-layer[data-hazard="' + type + '"]');
      if (!cb || cb.checked) group.addTo(state.map);
    });
  }

  function hazardPopup(p) {
    return '<h4>' + esc(p.name) + '</h4>' +
      '<div class="popup-row"><strong>Type:</strong> ' + esc(p.hazard_label) + '</div>' +
      '<div class="popup-row"><strong>Risk:</strong> ' + esc(p.risk_label) + '</div>' +
      '<div class="popup-row"><strong>Barangay:</strong> ' + esc(p.barangay || '—') + '</div>' +
      '<div class="popup-row"><strong>Description:</strong> ' + esc(p.description || '—') + '</div>' +
      '<div class="popup-row"><strong>Source:</strong> ' + esc(p.source || '—') + '</div>' +
      '<div class="popup-row"><strong>Updated:</strong> ' + esc(p.last_updated || '—') + '</div>' +
      '<div class="popup-row muted small">⚠ Demonstration polygon — not an official hazard boundary.</div>';
  }

  function renderIncidents(data) {
    if (state.incidentLayer) state.map.removeLayer(state.incidentLayer);
    state.incidentLayer = L.layerGroup();
    data.forEach(function (i) {
      var color = COLORS[i.status] || '#9aa6b5';
      var mk = L.circleMarker([i.lat, i.lng], {
        radius: 6, color: '#fff', weight: 1.5, fillColor: color, fillOpacity: .9
      });
      mk.bindPopup(
        '<h4>' + esc(i.title) + '</h4>' +
        '<div class="popup-row"><strong>Type:</strong> ' + esc(i.typeLabel) + '</div>' +
        '<div class="popup-row"><strong>Status:</strong> ' + esc(titleCase(i.status)) + '</div>' +
        '<div class="popup-row"><strong>Barangay:</strong> ' + esc(i.barangay || '—') + '</div>' +
        '<div class="popup-row"><strong>Location:</strong> ' + esc(i.location || '—') + '</div>' +
        '<div class="popup-row"><strong>When:</strong> ' + esc(i.when || '—') + '</div>'
      );
      state.incidentLayer.addLayer(mk);
    });
    var cb = el('layerIncidents');
    if (!cb || cb.checked) state.incidentLayer.addTo(state.map);
  }

  /* ---------- info panels ---------- */
  function showHazardInfo(p) {
    var box = el('hazardInfo');
    if (!box) return;
    box.classList.remove('muted');
    box.innerHTML =
      '<h4>' + esc(p.name) + '</h4>' +
      '<p><strong>Type:</strong> ' + esc(p.hazard_label) + '</p>' +
      '<p><strong>Risk:</strong> <span class="badge ' + riskClass(p.risk_level) + '">' + esc(p.risk_label) + '</span></p>' +
      '<p><strong>Barangay:</strong> ' + esc(p.barangay || '—') + '</p>' +
      '<p><strong>Description:</strong> ' + esc(p.description || '—') + '</p>' +
      '<p><strong>Source:</strong> ' + esc(p.source || '—') + '</p>' +
      '<p><strong>Last updated:</strong> ' + esc(p.last_updated || '—') + '</p>' +
      '<p class="muted small">⚠ Demonstration polygon — not an official hazard boundary.</p>';
  }
  function showCenterInfo(c) {
    var box = el('centerInfo');
    if (!box) return;
    box.classList.remove('muted');
    state.destLatLng = [c.lat, c.lng];
    box.innerHTML =
      '<h4>' + esc(c.name) + '</h4>' +
      '<p><strong>Status:</strong> <span class="badge ' + availClass(c.availability) + '">' + esc(titleCase(c.availability)) + '</span></p>' +
      '<p><strong>Barangay:</strong> ' + esc(c.barangay || '—') + '</p>' +
      '<p><strong>Occupancy:</strong> ' + c.occupancy + ' / ' + c.capacity + ' (' + c.occupancyPct + '%)</p>' +
      '<p><strong>Free spaces:</strong> ' + c.free + '</p>' +
      '<p><strong>Contact:</strong> ' + esc(c.phone || '—') + '</p>' +
      (state.mode === 'full'
        ? '<button class="btn btn-sm btn-primary" onclick="MatiSafeMap.routeTo(' + c.lat + ',' + c.lng + ',\'' + esc(c.name) + '\')">Get Route</button>'
        : '');
    var r = el('routeInfo');
    if (r && state.mode === 'full') r.classList.add('muted');
    if (r && state.mode === 'full') r.innerHTML = 'Click "Get Route" above to compute directions from your location.';
  }

  /* ---------- controls ---------- */
  function wireControls() {
    var b;
    if ((b = el('btnLocate'))) b.addEventListener('click', function () { M.locateMe(); });
    if ((b = el('btnReset'))) b.addEventListener('click', function () { M.reset(); });
    if ((b = el('btnZoomIn'))) b.addEventListener('click', function () { state.map.zoomIn(); });
    if ((b = el('btnZoomOut'))) b.addEventListener('click', function () { state.map.zoomOut(); });

    if ((b = el('layerCenters'))) b.addEventListener('change', function () { toggleLayer('centerLayer', b.checked); });
    if ((b = el('layerIncidents'))) b.addEventListener('change', function () { toggleLayer('incidentLayer', b.checked); });

    document.querySelectorAll('.hazard-layer').forEach(function (cb) {
      cb.addEventListener('change', function () { toggleHazard(cb.getAttribute('data-hazard'), cb.checked); });
    });

    // route page
    var dest = el('destCenter');
    if (dest) {
      dest.addEventListener('change', function () {
        var o = dest.options[dest.selectedIndex];
        if (!o || !o.value) { state.destLatLng = null; return; }
        state.destLatLng = [parseFloat(o.getAttribute('data-lat')), parseFloat(o.getAttribute('data-lng'))];
        state.map.setView(state.destLatLng, 15);
        var cb = el('btnCompute'); if (cb) cb.disabled = !state.userLatLng;
      });
      if (CFG.presetCenter) presetDestination(CFG.presetCenter);
    }
    var btnCompute = el('btnCompute');
    if (btnCompute) btnCompute.addEventListener('click', function () { M.computeRoute(); });

    // admin draw
    if (state.mode === 'admin') {
      setupAdminDraw();
      var geomInput = el('geomInput');
      if (geomInput && geomInput.value.trim()) M.previewGeometry(false);
    }
  }

  function toggleLayer(key, on) {
    var layer = state[key];
    if (!layer) return;
    if (on) layer.addTo(state.map); else state.map.removeLayer(layer);
  }
  function toggleHazard(type, on) {
    var layer = state.hazardLayers[type];
    if (!layer) return;
    if (on) layer.addTo(state.map); else state.map.removeLayer(layer);
  }

  function presetDestination(id) {
    var sel = el('destCenter');
    if (!sel) return;
    for (var i = 0; i < sel.options.length; i++) {
      if (parseInt(sel.options[i].value, 10) === parseInt(id, 10)) {
        sel.selectedIndex = i; sel.dispatchEvent(new Event('change')); break;
      }
    }
  }

  /* ---------- public actions ---------- */
  M.locateMe = function () {
    if (!navigator.geolocation) { MatiSafe.toast('Geolocation not supported.', 'error'); return; }
    MatiSafe.toast('Locating…', 'info');
    navigator.geolocation.getCurrentPosition(function (pos) {
      var ll = [pos.coords.latitude, pos.coords.longitude];
      state.userLatLng = ll;
      if (state.userMarker) state.map.removeLayer(state.userMarker);
      state.userMarker = L.marker(ll).addTo(state.map);
      state.userMarker.bindPopup('<strong>Your location</strong>').openPopup();
      state.map.setView(ll, 15);
      var cb = el('btnCompute'); if (cb && state.destLatLng) cb.disabled = false;
      MatiSafe.toast('Location found.', 'success');
    }, function (err) {
      MatiSafe.toast('Could not get location: ' + err.message, 'error');
    }, { enableHighAccuracy: true, timeout: 10000 });
  };

  M.reset = function () {
    state.map.setView([CFG.lat || 6.9549, CFG.lng || 126.2160], CFG.zoom || 14);
    if (state.userMarker) { state.map.removeLayer(state.userMarker); state.userMarker = null; state.userLatLng = null; }
    if (state.routeLayer) { state.map.removeLayer(state.routeLayer); state.routeLayer = null; }
    var r = el('routeResult') || el('routeInfo');
    if (r) { r.classList.add('muted'); r.innerHTML = 'Route details will appear here.'; }
    var cb = el('btnCompute'); if (cb) cb.disabled = true;
  };

  M.routeTo = function (lat, lng, name) {
    state.destLatLng = [lat, lng];
    var r = el('routeInfo');
    if (r) { r.classList.remove('muted'); r.innerHTML = 'Destination: <strong>' + esc(name) + '</strong>. Click "Locate Me" then compute the route.'; }
    if (!state.userLatLng) { MatiSafe.toast('Click "Locate Me" first.', 'info'); M.locateMe(); return; }
    M.computeRoute();
  };

  M.computeRoute = function () {
    if (!state.userLatLng || !state.destLatLng) { MatiSafe.toast('Set your location and a destination first.', 'error'); return; }
    var from = state.userLatLng[1] + ',' + state.userLatLng[0];
    var to = state.destLatLng[1] + ',' + state.destLatLng[0];
    var url = (CFG.osrm || 'https://router.project-osrm.org/route/v1/driving/') + from + ';' + to + '?overview=full&geometries=geojson';
    var box = el('routeResult') || el('routeInfo');
    if (box) { box.classList.remove('muted'); box.innerHTML = 'Computing route…'; }
    fetch(url).then(function (r) { return r.json(); }).then(function (j) {
      if (j && j.routes && j.routes.length) {
        var route = j.routes[0];
        drawRoute(route.geometry);
        var km = (route.distance / 1000);
        var min = Math.round(route.duration / 60);
        showRouteResult(km, min, false);
      } else {
        fallbackRoute();
      }
    }).catch(function () { fallbackRoute(); });
  };

  function drawRoute(geom) {
    if (state.routeLayer) state.map.removeLayer(state.routeLayer);
    state.routeLayer = L.geoJSON(geom, { style: { color: '#0879E8', weight: 5, opacity: .85 } }).addTo(state.map);
    state.map.fitBounds(state.routeLayer.getBounds(), { padding: [40, 40] });
  }

  function fallbackRoute() {
    // OSRM unreachable: straight-line estimate, clearly labelled.
    if (state.routeLayer) state.map.removeLayer(state.routeLayer);
    state.routeLayer = L.polyline([state.userLatLng, state.destLatLng], {
      color: '#D92732', weight: 3, opacity: .8, dashArray: '6 8'
    }).addTo(state.map);
    state.map.fitBounds(state.routeLayer.getBounds(), { padding: [40, 40] });
    var km = haversine(state.userLatLng[0], state.userLatLng[1], state.destLatLng[0], state.destLatLng[1]);
    showRouteResult(km, estimateMin(km), true);
  }

  function showRouteResult(km, min, isEstimate) {
    var box = el('routeResult') || el('routeInfo');
    if (!box) return;
    box.innerHTML =
      '<h4>Route summary</h4>' +
      '<p><strong>Distance:</strong> ' + fmt(km) + ' km</p>' +
      '<p><strong>Est. travel time:</strong> ' + min + ' min</p>' +
      (isEstimate
        ? '<p class="muted small">⚠ OSRM routing was unavailable. The line shown is a <strong>straight-line estimate</strong>, not verified road directions.</p>'
        : '<p class="muted small">Route provided by OSRM over OpenStreetMap data. Verify road conditions before travelling.</p>');
  }

  /* ---------- admin draw mode ---------- */
  function setupAdminDraw() {
    state.map.on('click', function (ev) {
      if (!state.draw.active) return;
      if (state.draw.kind === 'polygon') {
        state.draw.points.push(ev.latlng);
        renderDraftPolygon();
      } else if (!state.draw.first) {
        state.draw.first = ev.latlng;
        state.draw.tmpRect = L.rectangle([ev.latlng, ev.latlng], { color: '#0879E8', weight: 2, dashArray: '4' }).addTo(state.map);
      } else {
        var a = state.draw.first, b = ev.latlng;
        var bounds = L.latLngBounds(a, b);
        if (state.draw.tmpRect) state.map.removeLayer(state.draw.tmpRect);
        setGeometry(rectToGeoJSON(bounds));
        stopDrawing();
        MatiSafe.toast('Rectangle added. Drag its points to adjust the area.', 'success');
      }
    });
  }

  function removeGeometryPreview() {
    if (state.draw.geometryLayer) {
      state.map.removeLayer(state.draw.geometryLayer);
      state.draw.geometryLayer = null;
    }
    state.draw.vertexMarkers.forEach(function (marker) { state.map.removeLayer(marker); });
    state.draw.vertexMarkers = [];
    state.draw.geometry = null;
  }

  function renderEditableGeometry(geometry) {
    removeGeometryPreview();
    state.draw.geometry = JSON.parse(JSON.stringify(geometry));
    var ring = state.draw.geometry.coordinates[0];
    var latlngs = ring.slice(0, -1).map(function (point) { return [point[1], point[0]]; });
    var allRings = state.draw.geometry.coordinates.map(function (coordinates) {
      return coordinates.map(function (point) { return [point[1], point[0]]; });
    });
    state.draw.geometryLayer = L.polygon(allRings, {
      color: '#D92732', weight: 2, fillColor: '#D92732', fillOpacity: .25
    }).addTo(state.map);
    state.draw.vertexMarkers = latlngs.map(function (latlng) {
      var marker = L.marker(latlng, {
        draggable: true,
        icon: L.divIcon({ className: 'hazard-vertex', iconSize: [14, 14], iconAnchor: [7, 7] })
      }).addTo(state.map);
      marker.on('drag', updateEditedGeometry);
      return marker;
    });
  }

  function updateEditedGeometry() {
    var coordinates = state.draw.vertexMarkers.map(function (marker) {
      var point = marker.getLatLng();
      return [point.lng, point.lat];
    });
    if (coordinates.length) coordinates.push(coordinates[0].slice());
    if (!state.draw.geometry) return;
    state.draw.geometry.coordinates[0] = coordinates;
    var input = el('geomInput');
    if (input) input.value = JSON.stringify(state.draw.geometry);
    if (state.draw.geometryLayer) {
      state.draw.geometryLayer.setLatLngs(state.draw.geometry.coordinates.map(function (ring) {
        return ring.map(function (point) { return [point[1], point[0]]; });
      }));
    }
  }

  function setGeometry(geometry) {
    var input = el('geomInput');
    if (input) input.value = JSON.stringify(geometry);
    renderEditableGeometry(geometry);
  }

  function renderDraftPolygon() {
    if (state.draw.draftLayer) state.map.removeLayer(state.draw.draftLayer);
    if (state.draw.tmpRect) { state.map.removeLayer(state.draw.tmpRect); state.draw.tmpRect = null; }
    state.draw.draftLayer = L.polygon(state.draw.points, {
      color: '#0879E8', weight: 2, dashArray: '5 5', fillColor: '#0879E8', fillOpacity: .18
    }).addTo(state.map);
  }

  function stopDrawing() {
    state.draw.active = false;
    state.draw.kind = null;
    state.draw.first = null;
    var rectButton = el('btnDrawRect');
    var polygonButton = el('btnDrawPolygon');
    if (rectButton) rectButton.classList.remove('active');
    if (polygonButton) polygonButton.classList.remove('active');
    if (state.draw.draftLayer) { state.map.removeLayer(state.draw.draftLayer); state.draw.draftLayer = null; }
    if (state.draw.tmpRect) { state.map.removeLayer(state.draw.tmpRect); state.draw.tmpRect = null; }
  }

  M.startDrawRect = function () {
    removeGeometryPreview();
    var input = el('geomInput'); if (input) input.value = '';
    stopDrawing();
    state.draw.active = true;
    state.draw.kind = 'rectangle';
    state.draw.first = null;
    var btn = el('btnDrawRect'); if (btn) btn.classList.add('active');
    MatiSafe.toast('Click two opposite corners on the map.', 'info');
  };

  M.startDrawPolygon = function () {
    removeGeometryPreview();
    var input = el('geomInput'); if (input) input.value = '';
    stopDrawing();
    state.draw.active = true;
    state.draw.kind = 'polygon';
    state.draw.points = [];
    var btn = el('btnDrawPolygon'); if (btn) btn.classList.add('active');
    MatiSafe.toast('Click around the hazard area, then choose Finish Polygon.', 'info');
  };

  M.undoDrawPoint = function () {
    if (!state.draw.active || state.draw.kind !== 'polygon' || !state.draw.points.length) return;
    state.draw.points.pop();
    if (state.draw.points.length) renderDraftPolygon();
    else if (state.draw.draftLayer) {
      state.map.removeLayer(state.draw.draftLayer);
      state.draw.draftLayer = null;
    }
  };

  M.finishDrawPolygon = function () {
    if (!state.draw.active || state.draw.kind !== 'polygon') return;
    if (state.draw.points.length < 3) {
      MatiSafe.toast('Add at least three points to outline a hazard area.', 'error');
      return;
    }
    var ring = state.draw.points.map(function (point) { return [point.lng, point.lat]; });
    ring.push(ring[0].slice());
    setGeometry({ type: 'Polygon', coordinates: [ring] });
    stopDrawing();
    state.draw.points = [];
    MatiSafe.toast('Hazard area drawn. Drag the points to refine its boundary.', 'success');
  };

  M.previewGeometry = function (notify) {
    var input = el('geomInput');
    if (!input || !input.value.trim()) return;
    try {
      var geometry = JSON.parse(input.value);
      if (!isValidPolygon(geometry)) {
        throw new Error('Enter a GeoJSON Polygon with at least three points.');
      }
      renderEditableGeometry(geometry);
      if (notify !== false) MatiSafe.toast('Polygon preview loaded. Drag its points to edit.', 'success');
    } catch (error) {
      MatiSafe.toast(error.message || 'Could not read the GeoJSON polygon.', 'error');
    }
  };

  function isValidPolygon(geometry) {
    if (!geometry || geometry.type !== 'Polygon' || !Array.isArray(geometry.coordinates) ||
        !geometry.coordinates.length) return false;
    return geometry.coordinates.every(function (ring) {
      if (!Array.isArray(ring) || ring.length < 4) return false;
      var first = ring[0], last = ring[ring.length - 1];
      if (!Array.isArray(first) || !Array.isArray(last) || first.length !== last.length) return false;
      if (first.length < 2 || Number(first[0]) !== Number(last[0]) || Number(first[1]) !== Number(last[1])) return false;
      return ring.every(function (point) {
        return Array.isArray(point) && point.length >= 2 &&
          Number.isFinite(Number(point[0])) && Number.isFinite(Number(point[1])) &&
          Number(point[0]) >= -180 && Number(point[0]) <= 180 &&
          Number(point[1]) >= -90 && Number(point[1]) <= 90;
      });
    });
  }

  M.clearDraw = function () {
    stopDrawing();
    state.draw.points = [];
    removeGeometryPreview();
    var inp = el('geomInput'); if (inp) inp.value = '';
  };
  M.invalidateSize = function () {
    if (state.map) state.map.invalidateSize();
  };
  M.fitAll = function () {
    var layers = [];
    Object.keys(state.hazardLayers).forEach(function (k) { if (state.hazardLayers[k]) layers.push(state.hazardLayers[k]); });
    if (state.centerLayer) layers.push(state.centerLayer);
    if (state.draw.geometryLayer) layers.push(state.draw.geometryLayer);
    if (!layers.length) { state.map.setView([CFG.lat, CFG.lng], CFG.zoom); return; }
    var g = L.featureGroup(layers);
    state.map.fitBounds(g.getBounds(), { padding: [40, 40] });
  };

  /* ---------- helpers ---------- */
  function rectToGeoJSON(bounds) {
    var ne = bounds.getNorthEast(), sw = bounds.getSouthWest();
    var nw = [ne.lng, ne.lat], se = [sw.lng, sw.lat];
    // [lng,lat] order per GeoJSON
    return {
      type: 'Polygon',
      coordinates: [[
        [sw.lng, ne.lat],   // NW
        [ne.lng, ne.lat],   // NE
        [ne.lng, sw.lat],   // SE
        [sw.lng, sw.lat],   // SW
        [sw.lng, ne.lat]    // close ring
      ]]
    };
  }
  function haversine(la1, lo1, la2, lo2) {
    var R = 6371, dLat = (la2 - la1) * Math.PI / 180, dLng = (lo2 - lo1) * Math.PI / 180;
    var a = Math.sin(dLat / 2) ** 2 + Math.cos(la1 * Math.PI / 180) * Math.cos(la2 * Math.PI / 180) * Math.sin(dLng / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  }
  function estimateMin(km) { return Math.max(1, Math.round((km / 30) * 60)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]; }); }
  function titleCase(s) { return String(s || '').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); }); }
  function riskClass(r) { return { high:'risk-high', moderate:'risk-moderate', low:'risk-low', safe:'risk-safe' }[r] || 'risk-low'; }
  function availClass(a) { return { open:'avail-open', standby:'avail-standby', full:'avail-full', closed:'avail-closed' }[a] || 'avail-closed'; }

  document.addEventListener('DOMContentLoaded', init);
})();
