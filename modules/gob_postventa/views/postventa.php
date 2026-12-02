<?php
/**
 * NEX Obras · gob_postventa · Postventa — listado de incidencias ambito='postventa' (D7).
 * INC-…, cliente, obra origen (gob_obra_label), tipo (gob_tipos_incidencia),
 * estado, responsable, vencimiento (gob_countdown_chip) y resolución; badge
 * "en garantía" si la obra tiene garantía activa que cubre el tipo. KPIs:
 * abiertas, tiempo medio de resolución, garantías por vencer ≤60 días y tipo
 * más frecuente. Filtros en vivo, orden, paginación, selección múltiple
 * (gobv_pv_bulk estado/asignar), export (gobv_pv_export) e informe de quejas
 * recurrentes (gobv_pv_informe). Región #go-postventa-region por outerHTML.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$errors  = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old     = is_array($flash) ? ($flash['old'] ?? []) : [];
$partial = ($_GET['partial'] ?? '') === 'table';

/** Garantía activa de la obra que cubre el tipo de incidencia (o null). */
if (!function_exists('gob_pv_garantia_cubre')) {
    function gob_pv_garantia_cubre(PDO $pdo, int $obraId, string $tipoInc): ?array {
        if ($obraId <= 0) return null;
        $map = [
            'estructural'         => ['estructural'],
            'humedades'           => ['acabados', 'estructural'],
            'acabados'            => ['acabados'],
            'defecto_instalacion' => ['instalaciones'],
            'suministro'          => ['instalaciones'],
        ];
        $tipos = $map[$tipoInc] ?? ['acabados', 'instalaciones', 'estructural'];
        $in = implode(',', array_fill(0, count($tipos), '?'));
        $st = $pdo->prepare("SELECT * FROM gob_garantias WHERE obra_id = ? AND estado = 'activa' AND date(fecha_fin) >= " . gob_sql_today($pdo) . "
                              AND tipo IN ($in) ORDER BY date(fecha_fin) DESC LIMIT 1");
        $st->execute(array_merge([$obraId], $tipos));
        $g = $st->fetch();
        return $g ?: null;
    }
}

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = "i.ambito = 'postventa'"; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (i.numero LIKE ? OR i.titulo LIKE ? OR c.name LIKE ? OR o.numero LIKE ? OR o.nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gobo_tipos_incidencia()[$tipo])) {
    $where .= ' AND i.tipo = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gobo_tipos_incidencia()[$tipo]['label']];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobo_estados_incidencia()[$est])) {
    $where .= ' AND i.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobo_estados_incidencia()[$est]['label']];
}
$resp = (int)($_GET['resp'] ?? 0);
if ($resp > 0) {
    $where .= ' AND i.responsable_id = ?'; $params[] = $resp;
    $chips[] = ['k' => 'resp', 'label' => 'Responsable: ' . (gob_users_options()[$resp] ?? ('#' . $resp))];
}
$abiertas = (string)($_GET['abiertas'] ?? '') === '1';
if ($abiertas) {
    $where .= " AND i.estado IN ('abierta','en_curso')";
    $chips[] = ['k' => 'abiertas', 'label' => 'Solo abiertas / en curso'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('numero', 'desc');
$sortMap = [
    'numero' => 'i.numero', 'cliente' => 'c.name', 'obra' => 'o.numero', 'tipo' => 'i.tipo',
    'estado' => 'i.estado', 'limite' => 'i.fecha_limite', 'resolucion' => 'i.fecha_resolucion',
];
$orderBy = ($sortMap[$sortCol] ?? 'i.numero') . ' ' . $sortDir;

$perPage = gob_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM gob_incidencias i LEFT JOIN clients c ON c.id = i.client_id LEFT JOIN gob_obras o ON o.id = i.obra_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT i.*, c.name AS cliente, o.numero AS obra_numero, o.nombre AS obra_nombre, u.name AS responsable
                       FROM gob_incidencias i
                       LEFT JOIN clients c ON c.id = i.client_id
                       LEFT JOIN gob_obras o ON o.id = i.obra_id
                       LEFT JOIN users u ON u.id = i.responsable_id
                      WHERE $where ORDER BY $orderBy, i.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kAbiertas = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE ambito='postventa' AND estado IN ('abierta','en_curso')")->fetchColumn();
$kDias = $pdo->query("SELECT AVG(" . gob_sql_datediff($pdo, 'fecha_resolucion', 'created_at') . ") FROM gob_incidencias
                       WHERE ambito='postventa' AND estado IN ('resuelta','cerrada') AND fecha_resolucion IS NOT NULL")->fetchColumn();
$kGar60 = (int)$pdo->query("SELECT COUNT(*) FROM gob_garantias WHERE estado='activa' AND date(fecha_fin) >= " . gob_sql_today($pdo) . " AND date(fecha_fin) <= " . gob_sql_date_add_days($pdo, 60) . "")->fetchColumn();
$topTipo = $pdo->query("SELECT tipo, COUNT(*) AS n FROM gob_incidencias WHERE ambito='postventa' GROUP BY tipo ORDER BY n DESC LIMIT 1")->fetch();
$kTotal = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE ambito='postventa'")->fetchColumn();

$usuarios = gob_users_options();
$obrasOpc = gob_obras_options(false);

ob_start(); ?>
<div id="go-postventa-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobv-guide-kpis"><?= gob_kpis([
      ['label' => 'Abiertas / en curso', 'value' => $kAbiertas, 'color' => 'amber', 'icon' => 'triangle-alert', 'url' => $urlFn(['abiertas' => '1', 'p' => 1], ['q', 'est'])],
      ['label' => 'Resolución media', 'value' => $kDias !== null && $kDias !== false ? number_format((float)$kDias, 1, ',', '.') . ' días' : '—', 'color' => 'indigo', 'icon' => 'timer', 'sub' => 'de las resueltas/cerradas'],
      ['label' => 'Garantías por vencer', 'value' => $kGar60, 'color' => $kGar60 > 0 ? 'orange' : 'emerald', 'icon' => 'shield-alert', 'sub' => 'en los próximos 60 días'],
      ['label' => 'Tipo más frecuente', 'value' => $topTipo ? s(gobo_tipos_incidencia()[$topTipo['tipo']]['label'] ?? $topTipo['tipo']) : '—', 'color' => 'violet', 'icon' => 'chart-pie',
       'sub' => $topTipo ? (int)$topTipo['n'] . ' de ' . $kTotal . ' incidencias' : 'sin incidencias', 'url' => $topTipo ? $urlFn(['tipo' => (string)$topTipo['tipo'], 'p' => 1], ['q']) : null],
  ], '#go-postventa-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-postventa-region', 'router.php?view=gobv_postventa') ?>

  <div id="gobv-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="w-3.5 h-3.5 rounded border-slate-300"></th>
        <?= gob_th('numero', 'Nº / Incidencia', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th('obra', 'Obra origen', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th_plain('Responsable') ?>
        <?= gob_th('limite', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th('resolucion', 'Resolución', $sortCol, $sortDir, $urlFn, '#go-postventa-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay incidencias de postventa que coincidan con los filtros.', 'wrench'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=gobv_postventa_detalle&id=' . (int)$r['id'];
            $gar    = gob_pv_garantia_cubre($pdo, (int)$r['obra_id'], (string)$r['tipo']);
            $cerrada = in_array($r['estado'], ['resuelta', 'cerrada'], true);
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check w-3.5 h-3.5 rounded border-slate-300" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline font-mono text-[12px]"><?= s($r['numero']) ?></a>
            <div class="text-[12px] text-primary truncate max-w-[240px]"><?= s($r['titulo']) ?></div>
            <?php if ($gar): ?><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'xs'), ENT_QUOTES) ?>" title="Cubierta por garantía <?= s(gobv_tipos_garantia()[$gar['tipo']]['label'] ?? $gar['tipo']) ?> hasta <?= s(gob_date_es($gar['fecha_fin'])) ?>"><i data-lucide="shield-check" class="w-3 h-3"></i>en garantía</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s($r['cliente'] ?? '—') ?></td>
          <td class="px-3 py-2">
            <?php if ($r['obra_numero']): ?>
              <a href="router.php?view=gobo_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-get="router.php?view=gobo_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline">
                <span class="font-mono text-[11px]"><?= s($r['obra_numero']) ?></span></a>
              <div class="text-[11px] text-secondary truncate max-w-[180px]"><?= s($r['obra_nombre']) ?></div>
            <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobo_tipos_incidencia(), $r['tipo']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobo_estados_incidencia(), $r['estado']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if (!empty($r['responsable'])): ?>
              <span class="inline-flex items-center gap-1.5"><?= gob_avatar((string)$r['responsable'], 'w-6 h-6') ?><span class="text-[12px]"><?= s($r['responsable']) ?></span></span>
            <?php else: ?><span class="text-secondary text-xs">Sin asignar</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap"><?= $cerrada ? '<span class="text-secondary text-xs">—</span>' : gob_countdown_chip($r['fecha_limite']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($r['fecha_resolucion']) ?: '—') ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver ficha e historial" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick="goPvDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-postventa-region', 'incidencias') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_postventa" x-data="{modalNueva: <?= $errors ? 'true' : 'false' ?>}">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('wrench', 'Postventa · Incidencias', 'Gestión de defectos tras la entrega: garantías, responsables y resolución',
        '<span id="gobv-guide-nueva"><button type="button" @click="modalNueva=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12.5px] font-semibold hover:bg-indigo-500"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva incidencia</button></span>'
        . '<a id="gobv-guide-quejas" href="router.php?view=gobv_postventa&action=gobv_pv_informe&format=pdf" hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="repeat" class="w-3.5 h-3.5"></i>Quejas recurrentes</a>'
        . '<span id="gobv-guide-export">' . gob_export_menu('router.php?view=gobv_postventa&action=gobv_pv_export', ['q' => $q, 'tipo' => $tipo, 'est' => $est, 'resp' => $resp, 'abiertas' => $abiertas ? '1' : '']) . '</span>'
        . gobv_guide_button('postventa')) ?>
  <div id="gobv-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_postventa') ?></div>

  <form id="gobv-guide-filtros" hx-get="router.php?view=gobv_postventa" hx-target="#go-postventa-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar nº, título, cliente u obra…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px] min-w-[230px]">
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gobo_tipos_incidencia() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobo_estados_incidencia() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="resp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los responsables</option>
      <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int)$uid ?>" <?= $resp === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="abiertas" value="1" <?= $abiertas ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> w-3.5 h-3.5"> Solo abiertas / en curso</label>
  </form>

  <?= $region ?>

  <!-- Barra de selección múltiple: estado o responsable -->
  <div id="gob-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="gob-bulk-count">0</span> seleccionadas</span>
    <select id="go-bulk-estado" class="text-[12px] rounded-lg border-0 bg-slate-700 text-white px-2 py-1.5">
      <option value="">Cambiar estado a…</option>
      <?php foreach (gobo_estados_incidencia() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select id="go-bulk-resp" class="text-[12px] rounded-lg border-0 bg-slate-700 text-white px-2 py-1.5">
      <option value="">Asignar a…</option>
      <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int)$uid ?>"><?= s($un) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="goPvBulk()" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-[12px] font-semibold">Aplicar</button>
  </div>

  <!-- Modal: nueva incidencia de postventa -->
  <div x-show="modalNueva" x-cloak class="fixed inset-0 z-[350] bg-slate-900/50 flex items-center justify-center p-4" @click.self="modalNueva=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="wrench" class="w-4 h-4 text-indigo-500"></i>Nueva incidencia de postventa</p>
        <button type="button" @click="modalNueva=false" class="text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form hx-post="router.php?view=gobv_postventa&action=gobv_pv_save" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data"
            class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[12.5px]">
        <div class="md:col-span-2"><?= gob_label('Título', true) ?>
          <input name="titulo" value="<?= s((string)($old['titulo'] ?? '')) ?>" placeholder="Ej. Humedad en techo del baño" class="<?= gob_input_cls($errors, 'titulo') ?>"><?= gob_field_error($errors, 'titulo') ?></div>
        <div><?= gob_label('Obra origen', true) ?>
          <select name="obra_id" class="<?= gob_input_cls($errors, 'obra_id') ?>">
            <option value="0">— Selecciona obra —</option>
            <?php foreach ($obrasOpc as $oid => $ol): ?><option value="<?= (int)$oid ?>" <?= (int)($old['obra_id'] ?? 0) === (int)$oid ? 'selected' : '' ?>><?= s($ol) ?></option><?php endforeach; ?>
          </select><?= gob_field_error($errors, 'obra_id') ?>
          <p class="text-[10.5px] text-secondary mt-1">El cliente se toma de la obra. Si la garantía activa cubre el tipo, la incidencia queda marcada «en garantía».</p></div>
        <div><?= gob_label('Tipo de defecto') ?>
          <select name="tipo" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]">
            <?php foreach (gobo_tipos_incidencia() as $k => $v): ?><option value="<?= $k ?>" <?= (string)($old['tipo'] ?? '') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
          </select></div>
        <div><?= gob_label('Responsable') ?>
          <select name="responsable_id" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]">
            <option value="0">—</option>
            <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int)$uid ?>" <?= (int)($old['responsable_id'] ?? 0) === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
          </select></div>
        <div><?= gob_label('Fecha límite') ?>
          <input type="date" name="fecha_limite" value="<?= s((string)($old['fecha_limite'] ?? '')) ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"></div>
        <div class="md:col-span-2"><?= gob_label('Descripción') ?>
          <textarea name="descripcion" rows="2" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"><?= s((string)($old['descripcion'] ?? '')) ?></textarea></div>
        <div class="md:col-span-2"><?= gob_label('Evidencias (fotos/ficheros)') ?>
          <input type="file" name="evidencias[]" multiple class="text-[11px] w-full"></div>
        <div class="md:col-span-2 flex justify-end gap-2 mt-1">
          <button type="button" @click="modalNueva=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar incidencia</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobv-guide-steps-postventa">
window.gobvGuideSteps = window.gobvGuideSteps || {};
window.gobvGuideSteps.postventa = [
  { sel: null, title: 'Postventa · Incidencias', text: 'Aquí se gestionan los defectos detectados DESPUÉS de entregar la obra al cliente. Cada incidencia enlaza con su obra de origen y, si corresponde, con la garantía activa que la cubre.' },
  { sel: '#gobv-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Incidencias abiertas o en curso, tiempo medio de resolución (de las ya resueltas/cerradas), garantías que vencen en los próximos 60 días y el tipo de defecto más frecuente. Haz clic en «Abiertas / en curso» o en el tipo más frecuente para filtrar la tabla.' },
  { sel: '#gobv-guide-filtros', title: 'Buscador y filtros', text: 'Busca por número, título, cliente u obra, y combina con tipo de defecto, estado, responsable y la casilla «Solo abiertas / en curso».' },
  { sel: '#gobv-guide-tabla', title: 'Listado de incidencias', text: 'La etiqueta verde «en garantía» indica que la garantía activa de la obra cubre ese tipo de defecto. La columna «Vencimiento» muestra una cuenta atrás hasta la fecha límite de resolución.' },
  { sel: '#gobv-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El icono del ojo abre la ficha completa con historial de acciones; la papelera elimina la incidencia junto con todo su historial (no se puede deshacer).' },
  { sel: '#gob-bulk-bar', title: 'Selección múltiple', text: 'Marca varias incidencias con las casillas de la izquierda: podrás cambiar el estado o reasignar el responsable a todas a la vez desde esta barra.' },
  { sel: '#gobv-guide-nueva', title: 'Nueva incidencia', text: 'Registra un defecto detectado tras la entrega: selecciona la obra de origen (el cliente se toma de ella), el tipo de defecto y, opcionalmente, adjunta evidencias. Si la garantía activa de la obra cubre ese tipo, la incidencia queda marcada automáticamente «en garantía».' },
  { sel: '#gobv-guide-quejas', title: 'Quejas recurrentes', text: 'Genera un informe en PDF con los tipos de defecto que más se repiten entre obras, útil para detectar problemas sistemáticos (un mismo proveedor, un mismo material) y no solo casos aislados.' },
  { sel: '#gobv-guide-export', title: 'Exportar', text: 'Descarga el listado de incidencias, con los filtros aplicados, en Excel o PDF.' },
  { sel: '#gobv-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Postventa: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gobv_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-postventa">
(function () {
  if (window.__gobPostventaInit) return; window.__gobPostventaInit = true;
  window.goPvDelete = function (id, numero) {
    gobConfirm('Se eliminará la incidencia <strong>' + numero + '</strong> y todo su historial de acciones. Esta acción no se puede deshacer.', function () {
      gobPost('router.php?view=gobv_postventa&action=gobv_pv_delete', { id: id }, function (j) {
        if (j && j.ok !== false) gobReload('#go-postventa-region');
      });
    }, { title: '¿Eliminar incidencia?' });
  };
  window.goPvBulk = function () {
    var ids = gobSelectedIds();
    if (!ids.length) { gobToast('Selecciona al menos una incidencia.', 'error'); return; }
    var estado = document.getElementById('go-bulk-estado').value;
    var resp = document.getElementById('go-bulk-resp').value;
    if (!estado && !resp) { gobToast('Elige un estado o un responsable de destino.', 'error'); return; }
    var body = estado ? { ids: ids, op: 'estado', estado: estado } : { ids: ids, op: 'asignar', responsable_id: resp };
    gobPost('router.php?view=gobv_postventa&action=gobv_pv_bulk', body, function (j) {
      if (j && j.ok !== false) gobReload('#go-postventa-region');
    });
  };
})();
</script>
