<?php
/**
 * Recepción · aviso de coincidencias en una ventana centrada, que se queda
 * abierta hasta que la persona la cierra (✕ o «Entendido»).
 *
 * Se abre:
 * - al cargar, si los datos de la lista de espera coinciden con un cliente del
 *   CRM ($gtLevExistente) o el vehículo figura a nombre de otro ($gtPreAjeno);
 * - tras «Registrar ingreso», si save_order reutilizó un cliente o un vehículo
 *   ($module_action_result['coincidencias']);
 * - mientras se rellena: si la matrícula o el bastidor escritos ya están
 *   registrados (y no es el vehículo elegido en el selector).
 *
 * Variables de recepcion.php: $pdo, $vehicles, $gtLevExistente, $gtPreAjeno,
 * $module_action_result.
 */

$gtCoinIniciales = [];
if (isset($module_action_result) && is_array($module_action_result) && ($module_action_result['ok'] ?? false) === true) {
    foreach ((array) ($module_action_result['coincidencias'] ?? []) as $gtCoinTxt) {
        $gtCoinIniciales[] = (string) $gtCoinTxt;
    }
} else {
    if (($gtLevExistente ?? '') !== '') {
        $gtCoinIniciales[] = 'Estos datos coinciden con un cliente que ya está en el CRM: «' . $gtLevExistente . '». Al registrar el ingreso se usará ese cliente; no se creará otro.';
    }
    if (($gtPreAjeno ?? '') !== '') {
        $gtCoinIniciales[] = 'El vehículo ya está registrado a nombre de «' . $gtPreAjeno . '». Se usará igualmente, sin cambiar su propietario.';
    }
}

// Matrículas y bastidores ya registrados (normalizados) → vehículo y cliente, para el aviso mientras se escribe.
$gtCoinMapa = [];
try {
    $gtCoinIds = array_values(array_unique(array_filter(array_map(static fn ($v) => (int) ($v['client_id'] ?? 0), (array) ($vehicles ?? [])))));
    $gtCoinNombres = [];
    if ($gtCoinIds !== []) {
        $gtCoinSt = $pdo->prepare('SELECT id, name FROM clients WHERE id IN (' . implode(',', array_fill(0, count($gtCoinIds), '?')) . ')');
        $gtCoinSt->execute($gtCoinIds);
        foreach ($gtCoinSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $gtCoinC) {
            $gtCoinNombres[(int) $gtCoinC['id']] = (string) $gtCoinC['name'];
        }
    }
    foreach ((array) ($vehicles ?? []) as $gtCoinV) {
        $gtCoinDato = [
            'id' => (int) ($gtCoinV['id'] ?? 0),
            'vehiculo' => trim((string) ($gtCoinV['plate'] ?? '') . ' · ' . trim((string) ($gtCoinV['brand'] ?? '') . ' ' . (string) ($gtCoinV['model'] ?? ''))),
            'cliente' => $gtCoinNombres[(int) ($gtCoinV['client_id'] ?? 0)] ?? '',
        ];
        $gtCoinPlaca = strtoupper((string) preg_replace('/[\s\-\.]+/', '', (string) ($gtCoinV['plate'] ?? '')));
        if ($gtCoinPlaca !== '' && !str_starts_with($gtCoinPlaca, 'SM')) {
            $gtCoinMapa['p:' . $gtCoinPlaca] = $gtCoinDato;
        }
        $gtCoinVin = strtoupper(trim((string) ($gtCoinV['vin'] ?? '')));
        if ($gtCoinVin !== '') {
            $gtCoinMapa['v:' . $gtCoinVin] = $gtCoinDato;
        }
    }
} catch (Throwable $e) {
    $gtCoinMapa = [];
}
$gtCoinJson = static fn ($v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div data-gt-coincidencia="1" style="display:none" class="fixed inset-0 z-[1900] flex items-center justify-center bg-black/50 p-4" data-gt-coin-iniciales="<?php echo s($gtCoinJson($gtCoinIniciales)); ?>" data-gt-coin-mapa="<?php echo s($gtCoinJson($gtCoinMapa)); ?>">
    <div role="alertdialog" aria-modal="true" aria-labelledby="gt-coin-titulo" aria-describedby="gt-coin-lista" class="relative w-full max-w-lg rounded-xl border-2 border-amber-500/60 bg-surface p-6 shadow-2xl space-y-4">
        <button type="button" data-gt-coin-cerrar="1" aria-label="Cerrar el aviso" title="Cerrar" class="absolute right-3 top-3 inline-flex h-9 w-9 items-center justify-center rounded-full border border-secondary/20 text-secondary hover:text-primary hover:bg-neutral/40 text-lg leading-none">✕</button>
        <div class="flex items-start gap-3 pr-10">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-amber-700"><i <?php echo function_exists('core_icon_attrs') ? core_icon_attrs('user-check', 'h-5 w-5') : ''; ?>></i></span>
            <div>
                <h3 id="gt-coin-titulo" class="font-display font-bold text-primary uppercase tracking-tight">Coincidencia con datos ya registrados</h3>
                <p class="text-xs text-secondary">Revísalo antes de seguir.</p>
            </div>
        </div>
        <ul id="gt-coin-lista" data-gt-coin-lista="1" class="space-y-2 text-sm text-primary"></ul>
        <div class="flex justify-end">
            <button type="button" data-gt-coin-cerrar="1" class="<?php echo s(function_exists('ui_button_classes') ? ui_button_classes('primary', 'md') : 'px-4 py-2 rounded-md bg-tertiary text-white'); ?> inline-flex">Entendido</button>
        </div>
    </div>
</div>
<script data-fragment-script="gt-recepcion-coincidencia">
(() => {
    // Ventana centrada de coincidencias: no se cierra sola ni al pulsar fuera; solo con ✕, «Entendido» o Esc.
    const caja = document.querySelector('[data-gt-coincidencia="1"]');
    if (!caja || caja.dataset.gtBound === '1') return;
    caja.dataset.gtBound = '1';
    const lista = caja.querySelector('[data-gt-coin-lista]');
    let mapa = {};
    let iniciales = [];
    try { mapa = JSON.parse(caja.getAttribute('data-gt-coin-mapa') || '{}'); } catch (e) { mapa = {}; }
    try { iniciales = JSON.parse(caja.getAttribute('data-gt-coin-iniciales') || '[]'); } catch (e) { iniciales = []; }
    let origen = null;
    const abrir = (mensajes) => {
        if (!mensajes.length) return;
        lista.textContent = '';
        mensajes.forEach((m) => {
            const li = document.createElement('li');
            li.className = 'rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2';
            li.textContent = m;
            lista.appendChild(li);
        });
        origen = document.activeElement;
        caja.style.display = 'flex';
        caja.querySelector('[data-gt-coin-cerrar]')?.focus();
    };
    const cerrar = () => {
        caja.style.display = 'none';
        if (origen && typeof origen.focus === 'function') origen.focus();
    };
    caja.querySelectorAll('[data-gt-coin-cerrar]').forEach((b) => b.addEventListener('click', cerrar));
    caja.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') { ev.preventDefault(); cerrar(); }
        if (ev.key === 'Tab') {
            const f = Array.from(caja.querySelectorAll('button'));
            const i = f.indexOf(document.activeElement);
            if (ev.shiftKey && i <= 0) { ev.preventDefault(); f[f.length - 1].focus(); }
            else if (!ev.shiftKey && i === f.length - 1) { ev.preventDefault(); f[0].focus(); }
        }
    });
    // Mientras se rellena: matrícula o bastidor que ya existen.
    const vistos = new Set();
    const comprobar = (campo, prefijo) => {
        const el = document.getElementById(campo);
        if (!el) return;
        el.addEventListener('change', () => {
            const raw = (el.value || '').toUpperCase().trim();
            const clave = prefijo + (prefijo === 'p:' ? raw.replace(/[\s.\-]+/g, '') : raw);
            const v = mapa[clave];
            const elegido = document.getElementById('gt-vehicle-id');
            if (!raw || !v || vistos.has(clave) || (elegido && String(elegido.value) === String(v.id))) return;
            vistos.add(clave);
            abrir([(prefijo === 'p:' ? 'La matrícula ' : 'El bastidor ') + raw + ' ya está registrada en el taller: ' + v.vehiculo
                + (v.cliente ? ', a nombre de «' + v.cliente + '»' : '') + '. Al registrar el ingreso se usará ese vehículo; no se creará otro.']);
        });
    };
    comprobar('gt-plate', 'p:');
    comprobar('gt-vin', 'v:');
    if (iniciales.length) setTimeout(() => abrir(iniciales), 50);
})();
</script>
