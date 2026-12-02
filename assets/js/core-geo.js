(function () {
  if (window.CoreGeoMap) return;

  if (window.L && window.L.Icon && window.L.Icon.Default) {
    window.L.Icon.Default.mergeOptions({
      iconUrl: 'assets/vendor/leaflet/marker-icon.png',
      iconRetinaUrl: 'assets/vendor/leaflet/marker-icon-2x.png',
      shadowUrl: 'assets/vendor/leaflet/marker-shadow.png'
    });
  }

  function isFiniteNumber(value) {
    return Number.isFinite(Number(value));
  }

  function normalizeLatLng(raw) {
    if (!raw || !isFiniteNumber(raw.lat) || !isFiniteNumber(raw.lng)) return null;
    var lat = Number(raw.lat);
    var lng = Number(raw.lng);
    if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return null;
    return { lat: lat, lng: lng };
  }

  function escapeHtml(value) {
    return String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function markerClassFor(point) {
    var status = String((point && point.status) || "pending").toLowerCase();
    var priority = String((point && point.priority) || "medium").toLowerCase();
    return "core-geo-pin core-geo-pin--" + status + " core-geo-pin--p-" + priority;
  }

  function sanitizeIconName(value) {
    return String(value || "map-pin").toLowerCase().replace(/[^a-z0-9-]/g, "");
  }

  function sanitizeColor(value) {
    var raw = String(value || "").trim();
    if (/^#[0-9a-f]{6}$/i.test(raw)) return raw.toLowerCase();
    return "";
  }

  function buildNavLink(provider, toPoint, fromPoint) {
    var to = normalizeLatLng(toPoint);
    if (!to) return "#";
    var from = normalizeLatLng(fromPoint);
    var p = String(provider || "google").toLowerCase();
    if (p === "apple") {
      if (from) {
        return "https://maps.apple.com/?saddr=" + encodeURIComponent(from.lat + "," + from.lng) +
          "&daddr=" + encodeURIComponent(to.lat + "," + to.lng) + "&dirflg=d";
      }
      return "https://maps.apple.com/?daddr=" + encodeURIComponent(to.lat + "," + to.lng) + "&dirflg=d";
    }
    if (p === "osm") {
      if (from) {
        return "https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=" +
          encodeURIComponent(from.lat + "," + from.lng + ";" + to.lat + "," + to.lng);
      }
      return "https://www.openstreetmap.org/?mlat=" + encodeURIComponent(to.lat) + "&mlon=" + encodeURIComponent(to.lng) + "#map=14/" + encodeURIComponent(to.lat) + "/" + encodeURIComponent(to.lng);
    }
    if (from) {
      return "https://www.google.com/maps/dir/?api=1&origin=" +
        encodeURIComponent(from.lat + "," + from.lng) + "&destination=" +
        encodeURIComponent(to.lat + "," + to.lng) + "&travelmode=driving";
    }
    return "https://www.google.com/maps/dir/?api=1&destination=" +
      encodeURIComponent(to.lat + "," + to.lng) + "&travelmode=driving";
  }

  function create(container, options) {
    if (!window.L || typeof window.L.map !== "function") {
      throw new Error("Leaflet no disponible.");
    }
    var node = typeof container === "string" ? document.querySelector(container) : container;
    if (!(node instanceof HTMLElement)) throw new Error("Contenedor de mapa invalido.");
    var cfg = options && typeof options === "object" ? options : {};
    var center = normalizeLatLng(cfg.center) || { lat: 40.4168, lng: -3.7038 };
    var zoom = isFiniteNumber(cfg.zoom) ? Number(cfg.zoom) : 6;
    var tileUrl = String(cfg.tileUrl || "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png");
    var tileAttribution = String(cfg.tileAttribution || "&copy; OpenStreetMap contributors");
    var markers = new Map();
    var destroyed = false;

    function isActive() {
      return !destroyed && !!(map && map._container && map._mapPane);
    }

    if (typeof node._leaflet_id !== "undefined") {
      try { node._leaflet_map && node._leaflet_map.remove(); } catch (_err) {}
      node.innerHTML = "";
    }

    var map = L.map(node, {
      zoomControl: true,
      attributionControl: true,
      doubleClickZoom: cfg.doubleClickZoom !== false,
      zoomAnimation: cfg.zoomAnimation !== false
    }).setView([center.lat, center.lng], zoom);
    node._leaflet_map = map;

    L.tileLayer(tileUrl, {
      attribution: tileAttribution,
      maxZoom: 19
    }).addTo(map);

    map.on("click", function (event) {
      if (!isActive()) return;
      if (typeof cfg.onMapClick === "function") {
        cfg.onMapClick({ lat: event.latlng.lat, lng: event.latlng.lng });
      }
    });
    map.on("dblclick", function (event) {
      if (!isActive()) return;
      if (typeof cfg.onMapDoubleClick === "function") {
        cfg.onMapDoubleClick({ lat: event.latlng.lat, lng: event.latlng.lng });
      }
    });

  function makeIcon(point) {
      var orderRaw = point && (point.order || point.route_order || point.index_label);
      var order = parseInt(String(orderRaw || "0"), 10) || 0;
      var orderHtml = order > 0 ? '<span class="core-geo-pin__label">' + String(order) + '</span>' : '';
      var iconName = sanitizeIconName(point && point.marker_icon);
      var iconHtml = '<i class="core-geo-pin__icon" data-core-icon="' + escapeHtml(iconName || "map-pin") + '"></i>';
      var markerColor = sanitizeColor(point && point.marker_color);
      var styleAttr = markerColor ? ' style="--pin-color:' + escapeHtml(markerColor) + ';"' : '';
      return L.divIcon({
        className: markerClassFor(point),
        html: '<span class="core-geo-pin__dot"' + styleAttr + '>' + iconHtml + '</span>' + orderHtml,
        iconSize: [18, 18],
        iconAnchor: [9, 9]
      });
    }

    function updatePoints(points) {
      if (!isActive()) return;
      var next = Array.isArray(points) ? points : [];
      var keep = new Set();
      next.forEach(function (item) {
        var id = String(item && item.id ? item.id : "");
        var latLng = normalizeLatLng(item);
        if (!id || !latLng) return;
        keep.add(id);
        var marker = markers.get(id);
        if (!marker) {
          marker = L.marker([latLng.lat, latLng.lng], {
            icon: makeIcon(item),
            draggable: !!(item && item.draggable)
          }).addTo(map);
          markers.set(id, marker);
          marker.on("click", function () {
            if (typeof cfg.onMarkerClick === "function") cfg.onMarkerClick(item);
          });
        } else {
          marker.setLatLng([latLng.lat, latLng.lng]);
          marker.setIcon(makeIcon(item));
          if (marker.dragging) {
            if (item && item.draggable) marker.dragging.enable();
            else marker.dragging.disable();
          }
        }
        var title = escapeHtml(item.title || "Destino");
        var subtitle = escapeHtml(item.address || "");
        marker.bindTooltip(title + (subtitle ? "<br><span class='core-geo-tooltip-sub'>" + subtitle + "</span>" : ""), { direction: "top" });
      });
      Array.from(markers.keys()).forEach(function (id) {
        if (keep.has(id)) return;
        var marker = markers.get(id);
        if (marker) map.removeLayer(marker);
        markers.delete(id);
      });
      if (window.CoreIcons && typeof window.CoreIcons.mount === "function") {
        window.CoreIcons.mount(node);
      }
    }

    function fitToPoints(points) {
      if (!isActive()) return;
      var valid = (Array.isArray(points) ? points : []).map(normalizeLatLng).filter(Boolean);
      if (valid.length === 0) return;
      var containerEl = typeof map.getContainer === "function" ? map.getContainer() : null;
      var containerVisible = !!(containerEl && containerEl.clientWidth > 0 && containerEl.clientHeight > 0);
      if (!containerVisible) {
        window.setTimeout(function () {
          if (!isActive()) return;
          try {
            if (typeof map.invalidateSize === "function") {
              map.invalidateSize();
            }
            fitToPoints(points);
          } catch (_err) {}
        }, 80);
        return;
      }
      if (typeof map.invalidateSize === "function") {
        try { map.invalidateSize(); } catch (_err2) {}
      }
      if (valid.length === 1) {
        map.setView([valid[0].lat, valid[0].lng], Math.max(14, map.getZoom()));
        return;
      }
      try {
        var bounds = L.latLngBounds(valid.map(function (p) { return [p.lat, p.lng]; }));
        map.fitBounds(bounds.pad(0.18));
      } catch (_err3) {}
    }

    function destroy() {
      if (destroyed) return;
      destroyed = true;
      // Leaflet puede emitir el final de una transición de zoom ya programada
      // después de que HTMX haya retirado el contenedor. Anulamos esa transición
      // antes de desmontar para que no acceda a un mapPane inexistente.
      try { map._animatingZoom = false; } catch (_err) {}
      try { map.stop(); } catch (_err2) {}
      try { map.off(); } catch (_err3) {}
      try { map.remove(); } catch (_err4) {}
      if (node._leaflet_map === map) delete node._leaflet_map;
      markers.clear();
    }

    return {
      map: map,
      setPoints: updatePoints,
      fitToPoints: fitToPoints,
      markerById: function (id) {
        return markers.get(String(id || "")) || null;
      },
      destroy: destroy
    };
  }

  function getCurrentPosition() {
    return new Promise(function (resolve, reject) {
      if (!navigator.geolocation) {
        reject(new Error("Geolocalizacion no disponible."));
        return;
      }
      navigator.geolocation.getCurrentPosition(function (position) {
        resolve({
          lat: Number(position.coords.latitude),
          lng: Number(position.coords.longitude)
        });
      }, function () {
        reject(new Error("No se pudo obtener la ubicacion actual."));
      }, {
        enableHighAccuracy: true,
        maximumAge: 60000,
        timeout: 8000
      });
    });
  }

  function renderQr(target, text) {
    var value = String(text || "").trim();
    if (!(target instanceof HTMLElement) || !value) return Promise.resolve(false);

    if (window.CoreQR && typeof window.CoreQR.render === "function") {
      window.CoreQR.render(target, { text: value });
      return Promise.resolve(true);
    }

    if (window.CoreQr && typeof window.CoreQr.renderToCanvas === "function") {
      target.innerHTML = "";
      var canvas = document.createElement("canvas");
      canvas.width = 240;
      canvas.height = 240;
      target.appendChild(canvas);
      return window.CoreQr.renderToCanvas(canvas, value, { width: 240, margin: 1 })
        .then(function () { return true; })
        .catch(function () {
          target.innerHTML = "";
          return false;
        });
    }

    return Promise.resolve(false);
  }

  window.CoreGeoMap = {
    create: create,
    buildNavLink: buildNavLink,
    getCurrentPosition: getCurrentPosition,
    renderQr: renderQr
  };
})();
