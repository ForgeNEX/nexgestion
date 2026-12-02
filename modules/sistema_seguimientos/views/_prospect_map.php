<?php
/**
 * Partial · mapa Leaflet con dos modos: pines individuales o heatmap por densidad.
 * Carga datos vía router.php?view=gpc_prospects&action=prospect_map_data
 */
?>
<section class="bg-surface rounded-lg border border-secondary/15 p-4"
         x-data="{ mode: 'pins' }"
         x-init="$watch('mode', v => window.dispatchEvent(new CustomEvent('gpc:map-mode', { detail: { mode: v } })))">
    <div class="flex items-center justify-between mb-3">
        <div>
            <h3 class="font-display font-bold text-primary text-base">Mapa de prospectos</h3>
            <p class="text-[12px] text-secondary mt-0.5">Pines por color de sector o heatmap por densidad. Filtra arriba para acotar el mapa.</p>
        </div>
        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-md border border-secondary/20 overflow-hidden text-[11px]">
                <button @click="mode='pins'" :class="mode==='pins' ? 'bg-tertiary text-white' : 'bg-neutral text-primary'"
                        class="px-2.5 py-1 inline-flex items-center gap-1">
                    <i data-lucide="map-pin" class="w-3 h-3"></i> Pines
                </button>
                <button @click="mode='heatmap'" :class="mode==='heatmap' ? 'bg-tertiary text-white' : 'bg-neutral text-primary'"
                        class="px-2.5 py-1 inline-flex items-center gap-1">
                    <i data-lucide="flame" class="w-3 h-3"></i> Heatmap
                </button>
            </div>
            <a href="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12px] text-secondary hover:text-primary">← Volver</a>
        </div>
    </div>

    <div id="gpc-prospect-map" class="rounded-md border border-secondary/15" style="height: 540px; background: #f1f5f9;"></div>
    <p class="text-[11px] text-secondary mt-2">
        <span x-show="mode==='heatmap'">Heatmap: cada círculo agrupa prospectos en una celda de ~50&nbsp;km. Tamaño = densidad, color = sector dominante.</span>
        <span x-show="mode==='pins'">Pines: un punto por prospecto, coloreado por sector. Los marcados con borde punteado son aproximados (por provincia, sin coordenadas exactas). Click para ver datos.</span>
    </p>

    <script data-fragment-script="gpc-leaflet">
    (function(){
      const el = document.getElementById('gpc-prospect-map');
      if (!el || el.dataset.inited === '1') return;
      el.dataset.inited = '1';
      if (!window.L) {
        el.innerHTML = '<div class="p-6 text-[12px] text-secondary">Leaflet aún no está disponible en este entorno preview.</div>';
        return;
      }
      const map = window.L.map(el).setView([40.4168, -3.7038], 6);
      window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);

      let pinsLayer = window.L.layerGroup().addTo(map);
      let heatLayer = window.L.layerGroup();
      let cachedPts = [];

      function renderPins() {
          pinsLayer.clearLayers();
          const bounds = [];
          cachedPts.forEach(p => {
              const color = p.color || '#6366f1';
              const m = window.L.circleMarker([p.lat, p.lng], {
                  radius: p.approx ? 5 : 7,
                  color: color,
                  weight: p.approx ? 1 : 2,
                  dashArray: p.approx ? '2,3' : null,
                  fillColor: color,
                  fillOpacity: p.approx ? 0.25 : 0.55,
              }).addTo(pinsLayer);
              const note = p.approx ? '<br><em style="color:#94a3b8;font-size:11px">Ubicación aproximada por provincia</em>' : '';
              m.bindPopup('<strong>' + (p.name || '') + '</strong><br><span style="color:#64748b">' + (p.sector || '') + '</span>' + note);
              bounds.push([p.lat, p.lng]);
          });
          if (bounds.length) map.fitBounds(bounds, { padding: [40, 40] });
      }

      function renderHeatmap() {
          heatLayer.clearLayers();
          if (!cachedPts.length) return;
          // Agrupar en celdas de ~0.5° (≈50 km en España)
          const cell = 0.5;
          const buckets = {};
          cachedPts.forEach(p => {
              const cy = Math.round(p.lat / cell) * cell;
              const cx = Math.round(p.lng / cell) * cell;
              const key = cy + ',' + cx;
              if (!buckets[key]) buckets[key] = { lat: cy, lng: cx, count: 0, sectors: {} };
              buckets[key].count++;
              const sec = p.sector || 'sin sector';
              buckets[key].sectors[sec] = (buckets[key].sectors[sec] || 0) + 1;
              buckets[key].colorHint = p.color || buckets[key].colorHint;
          });
          const bounds = [];
          const max = Math.max(...Object.values(buckets).map(b => b.count));
          Object.values(buckets).forEach(b => {
              // Sector dominante
              const dom = Object.entries(b.sectors).sort((a, c) => c[1] - a[1])[0];
              const color = b.colorHint || '#6366f1';
              const radius = 15000 + (b.count / max) * 55000; // entre 15 y 70 km
              const c = window.L.circle([b.lat, b.lng], {
                  radius: radius,
                  color: color, weight: 1, fillColor: color, fillOpacity: 0.35,
              }).addTo(heatLayer);
              c.bindPopup('<strong>' + b.count + ' prospectos</strong><br>Dominante: ' + dom[0] + ' (' + dom[1] + ')');
              bounds.push([b.lat, b.lng]);
          });
          if (bounds.length) map.fitBounds(bounds, { padding: [40, 40] });
      }

      function applyMode(mode) {
          if (mode === 'heatmap') {
              if (map.hasLayer(pinsLayer)) map.removeLayer(pinsLayer);
              if (!map.hasLayer(heatLayer)) heatLayer.addTo(map);
              renderHeatmap();
          } else {
              if (map.hasLayer(heatLayer)) map.removeLayer(heatLayer);
              if (!map.hasLayer(pinsLayer)) pinsLayer.addTo(map);
              renderPins();
          }
      }

      fetch('router.php?view=gpc_prospects&action=prospect_map_data')
        .then(r => r.ok ? r.json() : { points: [] })
        .then(d => {
          cachedPts = (d && d.points) || [];
          applyMode('pins');
        });

      window.addEventListener('gpc:map-mode', e => applyMode(e.detail.mode));
    })();
    </script>
</section>
