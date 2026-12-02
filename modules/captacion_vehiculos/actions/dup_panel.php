<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · dup_panel.
 *
 * Revisión periódica de duplicados: pasa TODAS las captaciones vivas por el
 * motor cv_dup_buscar() y devuelve las parejas sospechosas sin repetir (A-B se
 * muestra una sola vez), con el porcentaje, el motivo y acceso a ambas fichas.
 *
 * Se sirve como fragmento HTML para la pestaña «Duplicados detectados» de
 * capt_config (hx-get con hx-trigger="load"): emite su propio cuerpo y hace
 * `return;` sin array, según el contrato de acciones del BUILD_SPEC §1.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-[12.5px]">'
       . s((string)($guard['msg'] ?? 'No tienes permiso para ver el panel de duplicados.')) . '</div>';
    return;
}
require_once __DIR__ . '/../includes/campos.php';

$pdo = $GLOBALS['pdo'];

if (!cv_es_admin()) {
    echo '<div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-[12.5px]">'
       . 'El panel de duplicados solo lo puede consultar un administrador.</div>';
    return;
}

$src    = $_POST + $_GET;
$limite = (int)($src['limite'] ?? 500);
if ($limite < 50)   $limite = 50;
if ($limite > 2000) $limite = 2000;
$umbral = (int)($src['umbral'] ?? 0);   // 0 = el umbral de aviso configurado

$u    = cv_dup_umbrales();
$minP = $umbral > 0 ? min(100, max(1, $umbral)) : (int)$u['aviso'];

// Captaciones vivas (ni borradas ni archivadas): son las que pueden solaparse.
$st = $pdo->prepare('SELECT id, matricula, vin, prop_nombre, prop_tel1, prop_tel2, prop_email, poblacion, anuncio_url,
                            marca, modelo, anio, estado, plataforma, comercial_id, comercial_nombre, created_at,
                            ultimo_contacto_at, archivado_en, liberado_en
                     FROM cv_captaciones
                     WHERE deleted_at IS NULL AND archivado_en IS NULL
                     ORDER BY id DESC LIMIT ' . $limite);
$st->execute();
$vivas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$parejas = [];
$vistos  = [];
foreach ($vivas as $c) {
    $id = (int)$c['id'];
    $cands = cv_dup_buscar([
        'matricula' => (string)($c['matricula'] ?? ''),
        'vin'       => (string)($c['vin'] ?? ''),
        'tel1'      => (string)($c['prop_tel1'] ?? ''),
        'tel2'      => (string)($c['prop_tel2'] ?? ''),
        'nombre'    => (string)($c['prop_nombre'] ?? ''),
        'email'     => (string)($c['prop_email'] ?? ''),
        'poblacion' => (string)($c['poblacion'] ?? ''),
        'url'       => (string)($c['anuncio_url'] ?? ''),
    ], $id);
    foreach ($cands as $cand) {
        if ($cand['nivel'] === 'archivo') continue;             // el archivo no bloquea ni solapa trabajo
        $otra = $cand['captacion'];
        $oid  = (int)($otra['id'] ?? 0);
        if ($oid <= 0) continue;
        if ((int)$cand['pct'] < $minP) continue;
        $k = min($id, $oid) . '-' . max($id, $oid);
        if (isset($vistos[$k])) continue;
        $vistos[$k] = true;
        $parejas[] = ['a' => $c, 'b' => $otra, 'pct' => (int)$cand['pct'],
                      'campo' => (string)$cand['campo'], 'motivo' => (string)$cand['motivo'], 'nivel' => (string)$cand['nivel']];
    }
}

usort($parejas, function ($x, $y) { return $y['pct'] <=> $x['pct']; });

$nivelChip = function (string $n): string {
    $map = [
        'bloqueo' => ['bg-red-50 text-red-700 border-red-200', 'octagon-alert', 'Bloqueante'],
        'aviso'   => ['bg-amber-50 text-amber-700 border-amber-200', 'triangle-alert', 'Posible duplicado'],
        'libre'   => ['bg-slate-100 text-slate-600 border-slate-300', 'unlock', 'Liberada'],
    ];
    [$cls, $ico, $txt] = $map[$n] ?? $map['aviso'];
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap '
         . $cls . '"><i data-lucide="' . $ico . '" class="w-3 h-3"></i>' . $txt . '</span>';
};

$ficha = function (array $c): string {
    $id  = (int)($c['id'] ?? 0);
    $url = 'router.php?view=capt_ficha&id=' . $id;
    $veh = trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? ''));
    return '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="block group">'
         . '<span class="text-[12.5px] font-semibold text-indigo-600 group-hover:underline">'
         . s((string)($c['matricula'] ?: '#' . $id)) . '</span>'
         . '<span class="block text-[11.5px] text-primary">' . s($veh !== '' ? $veh : '—') . '</span>'
         . '<span class="block text-[11px] text-secondary">' . s((string)($c['prop_nombre'] ?? '—'))
         . ' · ' . s((string)($c['prop_tel1'] ?? '—')) . '</span>'
         . '<span class="block text-[11px] text-secondary">' . s((string)($c['comercial_nombre'] ?: 'Sin asignar'))
         . ' · ' . s(cv_date_es((string)($c['created_at'] ?? ''))) . '</span></a>';
};

$total = count($parejas);

// ═══════════════════════════════════════════════════════════════════════════
// DUPLICADOS YA GUARDADOS EN LOS DATOS (1.5.9)
// ═══════════════════════════════════════════════════════════════════════════
// La tabla de arriba solo mira captaciones VIVAS y por parejas del motor
// difuso. Los duplicados que el usuario tiene de verdad llegaron por otras
// vías (importaciones antiguas, altas anteriores al bloqueo, filas de la
// bandeja) y NADIE los sacaba a la luz: el chip rojo de la fila se veía si
// entrabas justo a esa pantalla, y punto.
//
// Aquí se agrupan por teléfono normalizado TODAS las captaciones no borradas
// —incluidas archivadas, liberadas y las que siguen en la bandeja de
// Scrapeados— con una consulta agrupada (GROUP BY … HAVING COUNT(*) > 1), no
// un bucle por fila: dos consultas en total, sea cual sea el volumen.
$grupos = [];
try {
    $sqlGrupos =
        'SELECT tel, COUNT(DISTINCT id) AS n FROM (
            SELECT id, prop_tel1_norm AS tel FROM cv_captaciones
             WHERE deleted_at IS NULL AND prop_tel1_norm IS NOT NULL AND prop_tel1_norm <> \'\'
            UNION ALL
            SELECT id, prop_tel2_norm AS tel FROM cv_captaciones
             WHERE deleted_at IS NULL AND prop_tel2_norm IS NOT NULL AND prop_tel2_norm <> \'\'
         ) t
         GROUP BY tel
        HAVING COUNT(DISTINCT id) > 1
         ORDER BY n DESC, tel ASC
         LIMIT 200';
    $tels = $pdo->query($sqlGrupos)->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($tels) {
        $claves = array_column($tels, 'tel');
        $ph     = implode(',', array_fill(0, count($claves), '?'));
        $st2    = $pdo->prepare(
            'SELECT id, matricula, marca, modelo, prop_nombre, prop_tel1, prop_tel2,
                    prop_tel1_norm, prop_tel2_norm, estado, comercial_id, comercial_nombre,
                    created_at, archivado_en, liberado_en, asignacion_pendiente
               FROM cv_captaciones
              WHERE deleted_at IS NULL
                AND (prop_tel1_norm IN (' . $ph . ') OR prop_tel2_norm IN (' . $ph . '))
              ORDER BY id ASC');
        $st2->execute(array_merge($claves, $claves));
        $filasTel = $st2->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $porTel = [];
        foreach ($filasTel as $f) {
            foreach ([(string)($f['prop_tel1_norm'] ?? ''), (string)($f['prop_tel2_norm'] ?? '')] as $n) {
                if ($n === '' || !in_array($n, $claves, true)) continue;
                if (!isset($porTel[$n])) $porTel[$n] = [];
                if (!isset($porTel[$n][(int)$f['id']])) $porTel[$n][(int)$f['id']] = $f;
            }
        }
        foreach ($tels as $t) {
            $n = (string)$t['tel'];
            if (count($porTel[$n] ?? []) < 2) continue;
            $grupos[] = ['tel' => $n, 'n' => (int)$t['n'], 'filas' => array_values($porTel[$n])];
        }
    }
} catch (Throwable $e) {
    $grupos = [];
    error_log('[captacion dup_panel] duplicados existentes: ' . $e->getMessage());
}
$totalGrupos = count($grupos);
$totalFichas = 0;
foreach ($grupos as $g) $totalFichas += count($g['filas']);
?>
<div id="cv-dup-panel-region" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 bg-slate-50/60">
    <div>
      <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="copy-check" class="w-4 h-4 text-indigo-500"></i>Posibles duplicados entre captaciones vivas
      </h3>
      <p class="text-[11.5px] text-secondary mt-0.5">
        Revisadas <?= count($vivas) ?> captación(es) con el motor de duplicados. Se muestran las parejas con al menos
        <strong><?= (int)$minP ?> %</strong> de coincidencia (umbral de aviso configurado: <?= (int)$u['aviso'] ?> %,
        bloqueo: <?= (int)$u['bloqueo'] ?> %).
      </p>
    </div>
    <button type="button"
            hx-post="router.php?view=capt_config&action=dup_panel"
            hx-vals='<?= s(json_encode(['limite' => $limite, 'umbral' => $minP], JSON_UNESCAPED_UNICODE)) ?>'
            hx-target="#cv-dup-panel-region" hx-swap="outerHTML"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
      <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Volver a revisar
    </button>
  </div>

  <?php if ($total === 0): ?>
    <div class="px-4 py-10 text-center">
      <span class="w-12 h-12 mx-auto mb-2.5 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center">
        <i data-lucide="shield-check" class="w-6 h-6 text-emerald-600"></i>
      </span>
      <p class="text-[13px] font-semibold text-primary">No hay duplicados por encima del <?= (int)$minP ?> %.</p>
      <p class="text-[11.5px] text-secondary mt-1">Ninguna pareja de captaciones vivas comparte teléfono, matrícula, bastidor, email, anuncio ni propietario.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-[12.5px]">
        <thead class="bg-slate-900">
          <tr>
            <?= cv_th_plain('Coincidencia', 'center') ?>
            <?= cv_th_plain('Captación A') ?>
            <?= cv_th_plain('Captación B') ?>
            <?= cv_th_plain('Motivo') ?>
            <?= cv_th_plain('', 'right') ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($parejas as $p): ?>
          <tr class="hover:bg-slate-50/60 align-top">
            <td class="px-3 py-2.5 text-center whitespace-nowrap">
              <span class="block text-[15px] font-bold <?= $p['pct'] >= (int)$u['bloqueo'] ? 'text-red-600' : 'text-amber-600' ?>">
                <?= (int)$p['pct'] ?> %
              </span>
              <?= $nivelChip($p['nivel']) ?>
            </td>
            <td class="px-3 py-2.5"><?= $ficha($p['a']) ?></td>
            <td class="px-3 py-2.5"><?= $ficha($p['b']) ?></td>
            <td class="px-3 py-2.5">
              <p class="text-[12px] text-primary leading-snug"><?= s($p['motivo']) ?></p>
              <p class="text-[11px] text-secondary mt-0.5">Campo: <?= s($p['campo']) ?></p>
              <div class="flex flex-wrap gap-1 mt-1">
                <?= cv_estado_badge((string)($p['a']['estado'] ?? '')) ?>
                <?= cv_estado_badge((string)($p['b']['estado'] ?? '')) ?>
              </div>
            </td>
            <td class="px-3 py-2.5">
              <div class="flex items-center justify-end gap-1">
                <a href="router.php?view=capt_ficha&id=<?= (int)$p['a']['id'] ?>"
                   hx-get="router.php?view=capt_ficha&id=<?= (int)$p['a']['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   title="Abrir la ficha A"
                   class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                  <i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
                <a href="router.php?view=capt_ficha&id=<?= (int)$p['b']['id'] ?>"
                   hx-get="router.php?view=capt_ficha&id=<?= (int)$p['b']['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   title="Abrir la ficha B"
                   class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                  <i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">
      <p class="text-[11.5px] text-secondary">
        <?= $total ?> pareja(s) detectada(s). Abre las dos fichas para decidir: si son la misma oportunidad, quédate con una y
        archiva o elimina la otra; si no lo son, no hace falta hacer nada — el aviso solo aparece aquí.
      </p>
    </div>
  <?php endif; ?>

  <!-- ── Duplicados YA GUARDADOS en los datos (1.5.9) ───────────────────── -->
  <div id="cv-dup-existentes" class="border-t-4 border-slate-200">
    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="phone-off" class="w-4 h-4 text-red-500"></i>Duplicados existentes en los datos
      </h3>
      <p class="text-[11.5px] text-secondary mt-0.5">
        Mismo teléfono en más de una captación, contando TODAS las que hay guardadas: las vivas, las archivadas,
        las liberadas y las que siguen en la bandeja de Scrapeados. Estos ya están en la base de datos —el bloqueo
        del alta impide crear nuevos, pero no borra los que entraron antes.
      </p>
    </div>

    <?php if ($totalGrupos === 0): ?>
      <div class="px-4 py-10 text-center">
        <span class="w-12 h-12 mx-auto mb-2.5 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center">
          <i data-lucide="shield-check" class="w-6 h-6 text-emerald-600"></i>
        </span>
        <p class="text-[13px] font-semibold text-primary">No hay duplicados guardados.</p>
        <p class="text-[11.5px] text-secondary mt-1">Ningún teléfono se repite entre las captaciones de la base de datos.</p>
      </div>
    <?php else: ?>
      <div class="px-4 py-2.5 bg-red-50 border-b border-red-200">
        <p class="text-[12.5px] font-semibold text-red-800">
          <?= (int)$totalGrupos ?> teléfono(s) repetido(s) · <?= (int)$totalFichas ?> captación(es) implicada(s).
        </p>
      </div>
      <div class="divide-y divide-slate-100">
        <?php foreach ($grupos as $g): ?>
        <div class="px-4 py-3">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-[13px] font-bold text-red-700"><?= s((string)$g['tel']) ?></span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-red-200 bg-red-50 text-[11px] font-semibold text-red-700">
              <?= count($g['filas']) ?> captaciones con este número
            </span>
          </div>
          <div class="mt-2 overflow-x-auto">
            <table class="w-full text-[12.5px]">
              <tbody class="divide-y divide-slate-100">
              <?php foreach ($g['filas'] as $f):
                  $fid  = (int)$f['id'];
                  $furl = 'router.php?view=capt_ficha&id=' . $fid;
                  $veh  = trim((string)($f['marca'] ?? '') . ' ' . (string)($f['modelo'] ?? ''));
                  $band = (int)($f['asignacion_pendiente'] ?? 0) === 1;
                  $arch = (string)($f['archivado_en'] ?? '') !== '';
                  $lib  = (string)($f['liberado_en'] ?? '') !== ''; ?>
                <tr class="align-top">
                  <td class="py-1.5 pr-3">
                    <a href="<?= s($furl) ?>" hx-get="<?= s($furl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                       class="text-[12.5px] font-semibold text-indigo-600 hover:underline">
                      <?= s((string)($f['matricula'] ?: '#' . $fid)) ?></a>
                    <span class="block text-[11.5px] text-primary"><?= s($veh !== '' ? $veh : '—') ?></span>
                    <span class="block text-[11px] text-secondary"><?= s((string)($f['prop_nombre'] ?: '—')) ?></span>
                  </td>
                  <td class="py-1.5 pr-3 whitespace-nowrap">
                    <span class="text-[12px] text-primary font-medium"><?= s((string)($f['comercial_nombre'] ?: 'Sin asignar')) ?></span>
                    <span class="block text-[11px] text-secondary">alta <?= s(cv_date_es((string)($f['created_at'] ?? ''))) ?></span>
                  </td>
                  <td class="py-1.5 pr-3 whitespace-nowrap"><?= cv_estado_badge((string)($f['estado'] ?? '')) ?></td>
                  <td class="py-1.5 whitespace-nowrap text-right">
                    <?php if ($band): ?>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-amber-200 bg-amber-50 text-[11px] font-semibold text-amber-700">
                        <i data-lucide="inbox" class="w-3 h-3"></i>En la bandeja</span>
                    <?php endif; ?>
                    <?php if ($arch): ?>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-slate-300 bg-slate-100 text-[11px] font-semibold text-slate-600">
                        <i data-lucide="archive" class="w-3 h-3"></i>Archivada</span>
                    <?php endif; ?>
                    <?php if ($lib): ?>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-slate-300 bg-slate-100 text-[11px] font-semibold text-slate-600">
                        <i data-lucide="unlock" class="w-3 h-3"></i>Liberada</span>
                    <?php endif; ?>
                    <?php if (!$band && !$arch && !$lib): ?>
                      <span class="text-[11px] text-secondary">Viva</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">
        <p class="text-[11.5px] text-secondary">
          Abre las fichas de cada grupo y decide: si son la misma oportunidad, quédate con una y archiva o elimina el
          resto; si no lo son, corrige el teléfono equivocado. Mientras convivan, el pop-up de aviso seguirá saltando.
        </p>
      </div>
    <?php endif; ?>
  </div>
</div>
<script data-fragment-script="cv-dup-panel-icons">if (window.cvIcons) window.cvIcons();</script>
<?php
return;
