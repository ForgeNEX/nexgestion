<?php
// gestor_rrss · vista rrss_calendario — Calendario de contenido de la marca activa.
// Vistas mes/semana/día, mini-cards por estado con iconos de plataforma,
// drag & drop a otra fecha (post_move), bandeja "Sin programar" y export ICS/CSV.
require_once __DIR__ . '/../includes/ui.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_calendario', 'require_brand' => true]);
if ($marca === false) { return; }
$marcaId = (int) $marca['id'];

// ── Parámetros GET ──────────────────────────────────────────────────────────
$mes = trim((string) ($_GET['mes'] ?? ''));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) { $mes = date('Y-m'); }
$vista = (string) ($_GET['vista'] ?? 'mes');
if (!in_array($vista, ['mes', 'semana', 'dia'], true)) { $vista = 'mes'; }
$fecha = trim((string) ($_GET['fecha'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || strtotime($fecha) === false) {
    $fecha = ($mes === date('Y-m')) ? date('Y-m-d') : $mes . '-01';
}
if ($vista !== 'mes') { $mes = substr($fecha, 0, 7); } // en semana/día el mes se deriva del día base

$hoy = date('Y-m-d');
$primerDia = $mes . '-01';
$primerSig = date('Y-m-01', strtotime($primerDia . ' +1 month')); // rango [primer día, primer día mes siguiente)

// Rango a consultar según vista (calculado en PHP — SQL portable)
if ($vista === 'mes') {
    $rIni = $primerDia; $rFin = $primerSig;
} elseif ($vista === 'semana') {
    $dow = (int) date('N', strtotime($fecha));
    $rIni = date('Y-m-d', strtotime($fecha . ' -' . ($dow - 1) . ' days'));
    $rFin = date('Y-m-d', strtotime($rIni . ' +7 days'));
} else {
    $rIni = $fecha; $rFin = date('Y-m-d', strtotime($fecha . ' +1 day'));
}

// ── Posts del rango (por published_at si ya publicado, si no scheduled_at) ──
$st = $pdo->prepare('SELECT p.*, COALESCE(p.published_at, p.scheduled_at) AS fecha_cal
                     FROM gr_posts p
                     WHERE p.marca_id = ?
                       AND COALESCE(p.published_at, p.scheduled_at) >= ?
                       AND COALESCE(p.published_at, p.scheduled_at) < ?
                     ORDER BY COALESCE(p.published_at, p.scheduled_at)');
$st->execute([$marcaId, $rIni . ' 00:00:00', $rFin . ' 00:00:00']);
$posts = $st->fetchAll(PDO::FETCH_ASSOC);

// Borradores sin fecha → bandeja "Sin programar"
$sq = $pdo->prepare("SELECT p.* FROM gr_posts p
                     WHERE p.marca_id = ? AND p.estado = 'borrador' AND p.scheduled_at IS NULL
                     ORDER BY p.created_at DESC LIMIT 30");
$sq->execute([$marcaId]);
$sinFecha = $sq->fetchAll(PDO::FETCH_ASSOC);

// Plataformas de los destinos de todos los posts listados
$plataformas = [];
$todos = array_merge($posts, $sinFecha);
if ($todos) {
    $ids = array_values(array_unique(array_map(static fn($p) => (int) $p['id'], $todos)));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $dq = $pdo->prepare("SELECT d.post_id, c.plataforma
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id IN ($ph) ORDER BY c.plataforma");
    $dq->execute($ids);
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $plataformas[(int) $d['post_id']][] = (string) $d['plataforma'];
    }
    foreach ($plataformas as $k => $v) { $plataformas[$k] = array_values(array_unique($v)); }
}

// Agrupar por día
$porDia = [];
foreach ($posts as $p) { $porDia[substr((string) $p['fecha_cal'], 0, 10)][] = $p; }

// ── Utilidades de presentación ──────────────────────────────────────────────
$mesesEs = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
            'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$diasEs  = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

$grColor = static function (string $estado): string {
    return ['borrador' => '#94a3b8', 'pendiente_aprobacion' => '#eab308', 'rechazado' => '#dc2626',
            'programado' => '#6366f1', 'publicando' => '#f59e0b', 'publicado' => '#22c55e',
            'parcial' => '#f97316', 'fallido' => '#ef4444', 'cancelado' => '#cbd5e1'][$estado] ?? '#94a3b8';
};
$grTipoIcon = static function (string $tipo): string {
    return ['imagen' => 'image', 'video' => 'video', 'carrusel' => 'images',
            'texto' => 'type', 'story' => 'circle-play', 'reel' => 'clapperboard'][$tipo] ?? 'file';
};
$grTrunc = static function (?string $s, int $n = 40): string {
    $s = trim((string) $s);
    if (mb_strlen($s) <= $n) { return $s; }
    return rtrim(mb_substr($s, 0, $n)) . '…';
};
$grUrl = static function (array $extra = []) use ($vista): string {
    return 'router.php?' . http_build_query(array_filter(['view' => 'rrss_calendario', 'vista' => $vista] + $extra,
        static fn($v) => $v !== '' && $v !== null));
};

$movibles = ['borrador', 'programado'];
$editables = ['borrador', 'programado', 'pendiente_aprobacion', 'rechazado'];

/** Mini-card de post para una celda del calendario. */
$grCard = static function (array $p, bool $conHora = false) use ($grColor, $grTipoIcon, $grTrunc, $plataformas, $movibles, $editables): string {
    $estado = (string) $p['estado'];
    $color = $grColor($estado);
    $movable = in_array($estado, $movibles, true);
    $hora = $p['fecha_cal'] ?? $p['scheduled_at'] ?? null;
    $horaTxt = $hora ? substr((string) $hora, 11, 5) : '';
    if (in_array($estado, $editables, true)) {
        $href = 'router.php?view=rrss_post_form&id=' . (int) $p['id'];
    } else {
        $href = 'router.php?view=rrss_posts&q=' . rawurlencode($grTrunc((string) $p['texto'], 25));
    }
    [$label] = gr_badge_estado($estado);
    $html = '<div class="gr-cal-card rounded-md mb-1 text-xs" draggable="' . ($movable ? 'true' : 'false') . '"'
        . ' data-gr-post="' . (int) $p['id'] . '" data-gr-movable="' . ($movable ? '1' : '0') . '"'
        . ' data-gr-href="' . s($href) . '"'
        . ' title="' . s($label . ($horaTxt !== '' ? ' · ' . $horaTxt : '') . ' — ' . trim((string) $p['texto'])) . '"'
        . ' style="border-left:3px solid ' . s($color) . ';background:' . s($color) . '14;padding:3px 5px;'
        . 'cursor:' . ($movable ? 'grab' : 'pointer') . ';overflow:hidden">';
    $html .= '<div class="flex items-center gap-1" style="min-width:0">';
    foreach (array_slice($plataformas[(int) $p['id']] ?? [], 0, 4) as $plat) {
        $pl = gr_platform($plat);
        if ($pl) {
            $html .= '<i data-lucide="' . s($pl['icono']) . '" style="width:11px;height:11px;flex:none;color:' . s($pl['color']) . '"></i>';
        }
    }
    $html .= '<i data-lucide="' . s($grTipoIcon((string) $p['tipo'])) . '" style="width:11px;height:11px;flex:none;color:#64748b" title="' . s((string) $p['tipo']) . '"></i>';
    if ($conHora && $horaTxt !== '') {
        $html .= '<span class="font-medium" style="color:#475569;flex:none">' . s($horaTxt) . '</span>';
    }
    $html .= '</div>';
    $html .= '<div style="color:#334155;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' . s($grTrunc((string) $p['texto'])) . '</div>';
    $html .= '</div>';
    return $html;
};

// Navegación anterior/siguiente/hoy según vista
if ($vista === 'mes') {
    $prevUrl = $grUrl(['mes' => date('Y-m', strtotime($primerDia . ' -1 month'))]);
    $nextUrl = $grUrl(['mes' => date('Y-m', strtotime($primerDia . ' +1 month'))]);
    $titulo  = $mesesEs[(int) substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4);
} elseif ($vista === 'semana') {
    $prevUrl = $grUrl(['fecha' => date('Y-m-d', strtotime($fecha . ' -7 days'))]);
    $nextUrl = $grUrl(['fecha' => date('Y-m-d', strtotime($fecha . ' +7 days'))]);
    $titulo  = 'Semana del ' . date('d/m', strtotime($rIni)) . ' al ' . date('d/m/Y', strtotime($rFin . ' -1 day'));
} else {
    $prevUrl = $grUrl(['fecha' => date('Y-m-d', strtotime($fecha . ' -1 day'))]);
    $nextUrl = $grUrl(['fecha' => date('Y-m-d', strtotime($fecha . ' +1 day'))]);
    $titulo  = $diasEs[(int) date('N', strtotime($fecha)) - 1] . ' ' . date('d', strtotime($fecha)) . ' de '
             . $mesesEs[(int) date('n', strtotime($fecha))] . ' ' . date('Y', strtotime($fecha));
}
$hoyUrl = $grUrl(['mes' => $vista === 'mes' ? date('Y-m') : '', 'fecha' => $vista !== 'mes' ? $hoy : '']);

$exportBase = ['view' => 'rrss_calendario', 'action' => 'calendario_export', 'mes' => $mes];
$exportIcs = 'router.php?' . http_build_query($exportBase + ['formato' => 'ics']);
$exportCsv = 'router.php?' . http_build_query($exportBase + ['formato' => 'csv']);
$leyenda = ['borrador', 'pendiente_aprobacion', 'programado', 'publicado', 'parcial', 'fallido'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Calendario';
    $moduleHeroDescription = 'Gestión operativa de Redes · Calendario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

</div>

<div id="gr-cal-grid" class="rounded-2xl border bg-white p-3 mb-4">
    <div class="flex flex-wrap items-center gap-2 mb-3">
        <a href="<?= s($prevUrl) ?>" class="rounded-lg border px-2 py-1.5" title="Anterior" style="color:#334155">
            <i data-lucide="chevron-left" style="width:16px;height:16px"></i></a>
        <span class="text-base font-semibold" style="color:#1e293b;min-width:180px;text-align:center"><?= s($titulo) ?></span>
        <a href="<?= s($nextUrl) ?>" class="rounded-lg border px-2 py-1.5" title="Siguiente" style="color:#334155">
            <i data-lucide="chevron-right" style="width:16px;height:16px"></i></a>
        <a href="<?= s($hoyUrl) ?>" class="rounded-lg border px-3 py-1.5 text-sm" style="color:#334155">Hoy</a>
        <div class="inline-flex rounded-lg border overflow-hidden ml-2">
            <?php foreach (['mes' => 'Mes', 'semana' => 'Semana', 'dia' => 'Día'] as $vk => $vl):
                $sel = $vk === $vista;
                $vUrl = 'router.php?' . http_build_query(array_filter([
                    'view' => 'rrss_calendario', 'vista' => $vk,
                    'mes' => $vk === 'mes' ? $mes : '', 'fecha' => $vk !== 'mes' ? $fecha : '',
                ], static fn($v) => $v !== '')); ?>
            <a href="<?= s($vUrl) ?>" class="px-3 py-1.5 text-sm"
               style="<?= $sel ? 'background:var(--gr-primary);color:#fff;font-weight:600' : 'background:#fff;color:#334155' ?>"><?= s($vl) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-2 text-xs" style="color:#64748b">
            <?php foreach ($leyenda as $le): [$label] = gr_badge_estado($le); ?>
            <span class="inline-flex items-center gap-1">
                <span style="width:9px;height:9px;border-radius:3px;background:<?= s($grColor($le)) ?>;display:inline-block"></span><?= s($label) ?>
            </span>
            <?php endforeach; ?>
        </div>
    </div>

<?php if ($vista === 'dia'): ?>
    <?php $delDia = $porDia[$fecha] ?? []; ?>
    <div data-gr-fecha="<?= s($fecha) ?>" data-gr-newhref="router.php?view=rrss_post_form&fecha=<?= s($fecha) ?>"
         class="gr-cal-cell rounded-xl" style="min-height:220px;background:#f8fafc;padding:10px">
        <?php if (!$delDia): ?>
        <div class="text-sm" style="color:#94a3b8;padding:24px;text-align:center">
            Sin contenido este día. Haz clic aquí o arrastra un post para programarlo.</div>
        <?php endif; ?>
        <div data-gr-cards style="max-width:560px">
            <?php foreach ($delDia as $p) { echo $grCard($p, true); } ?>
        </div>
    </div>
<?php else: ?>
    <?php
    // Rejilla 7 columnas L-D (mes: semanas completas con relleno; semana: 7 días exactos)
    if ($vista === 'mes') {
        $dowIni = (int) date('N', strtotime($primerDia));
        $gridIni = date('Y-m-d', strtotime($primerDia . ' -' . ($dowIni - 1) . ' days'));
        $diasMes = (int) date('t', strtotime($primerDia));
        $nCeldas = (int) (ceil(($diasMes + $dowIni - 1) / 7) * 7);
        $altura = 'min-height:112px';
    } else {
        $gridIni = $rIni; $nCeldas = 7; $altura = 'min-height:340px';
    }
    ?>
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:4px 4px;margin-bottom:4px">
        <?php foreach ($diasEs as $d): ?>
        <div class="text-xs font-semibold" style="color:#64748b;text-align:center;padding:2px 0"><?= s($d) ?></div>
        <?php endforeach; ?>
    </div>
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:4px">
        <?php for ($i = 0; $i < $nCeldas; $i++):
            $dFecha = date('Y-m-d', strtotime($gridIni . ' +' . $i . ' days'));
            $enMes = substr($dFecha, 0, 7) === $mes;
            $esHoy = $dFecha === $hoy;
            $delDia = $porDia[$dFecha] ?? [];
            $bg = $enMes ? '#f8fafc' : '#f1f5f9';
        ?>
        <div data-gr-fecha="<?= s($dFecha) ?>" data-gr-newhref="router.php?view=rrss_post_form&fecha=<?= s($dFecha) ?>"
             class="gr-cal-cell rounded-lg" style="<?= $altura ?>;background:<?= $bg ?>;padding:4px;overflow:hidden;<?= $esHoy ? 'box-shadow:inset 0 0 0 2px var(--gr-primary)' : '' ?>">
            <div class="text-xs mb-1" style="text-align:right">
                <span style="<?= $esHoy
                    ? 'background:var(--gr-primary);color:#fff;border-radius:9999px;padding:1px 7px;font-weight:700'
                    : 'color:' . ($enMes ? '#475569' : '#b6c2d2') . ';padding:1px 4px' ?>"><?= (int) substr($dFecha, 8, 2) ?></span>
            </div>
            <div data-gr-cards>
                <?php foreach ($delDia as $p) { echo $grCard($p, $vista === 'semana'); } ?>
            </div>
        </div>
        <?php endfor; ?>
    </div>
<?php endif; ?>
</div>

<?php if ($sinFecha): ?>
<div id="gr-cal-sinfecha" class="rounded-2xl border bg-white p-3 mb-4">
    <div class="flex items-center gap-2 mb-2">
        <i data-lucide="archive" style="width:16px;height:16px;color:#64748b"></i>
        <h3 class="text-sm font-semibold" style="color:#1e293b">Sin programar</h3>
        <span class="text-xs" style="color:#64748b">Arrastra un borrador a un día del calendario para programarlo (a las 10:00).</span>
    </div>
    <div class="flex flex-wrap gap-2" data-gr-tray>
        <?php foreach ($sinFecha as $p): $color = $grColor('borrador'); ?>
        <div class="gr-cal-card rounded-md text-xs" draggable="true"
             data-gr-post="<?= (int) $p['id'] ?>" data-gr-movable="1" data-gr-convertir="1"
             data-gr-href="router.php?view=rrss_post_form&id=<?= (int) $p['id'] ?>"
             title="<?= s('Borrador sin fecha — ' . trim((string) $p['texto'])) ?>"
             style="border-left:3px solid <?= s($color) ?>;background:<?= s($color) ?>14;padding:4px 8px;cursor:grab;max-width:240px">
            <div class="flex items-center gap-1">
                <i data-lucide="<?= s($grTipoIcon((string) $p['tipo'])) ?>" style="width:11px;height:11px;flex:none;color:#64748b"></i>
                <span style="color:#334155;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= s($grTrunc((string) $p['texto'])) ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<script data-fragment-script="gr-guide-steps-calendario">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.calendario = [
  { sel: null, title: 'Calendario de contenido', text: 'Planifica visualmente las publicaciones de la marca activa en vista de mes, semana o día.' },
  { sel: '#gr-cal-acciones', title: 'Añadir contenido y exportar', text: '«Añadir contenido» abre el composer (con la fecha ya precargada si estás en vista día). «Exportar ICS» genera un calendario que puedes importar en Google Calendar/Outlook; «CSV» exporta el listado plano.' },
  { sel: '#gr-cal-grid', title: 'Navegación y tarjetas', text: 'Cada tarjeta muestra los iconos de las plataformas de destino y el tipo de contenido, coloreada según su estado (leyenda abajo del selector de vista). Arrastra una tarjeta a otro día para reprogramarla; haz clic en un hueco vacío para crear una publicación en esa fecha.' },
  { sel: '#gr-cal-sinfecha', title: 'Sin programar', text: 'Borradores que aún no tienen fecha. Arrástralos a un día del calendario para programarlos automáticamente a las 10:00.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>

<script data-fragment-script>
(function () {
    if (window.__grCalInit) { return; }
    window.__grCalInit = true;
    var dragging = null;

    function clearHi() {
        document.querySelectorAll('.gr-cal-cell[data-gr-hi]').forEach(function (el) {
            el.removeAttribute('data-gr-hi'); el.style.outline = '';
        });
    }

    document.addEventListener('dragstart', function (ev) {
        var c = ev.target.closest && ev.target.closest('.gr-cal-card[data-gr-movable="1"]');
        if (!c) { return; }
        dragging = c;
        try { ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', c.dataset.grPost || ''); } catch (e) {}
        setTimeout(function () { c.style.opacity = '.4'; }, 0);
    });

    document.addEventListener('dragend', function () {
        if (dragging) { dragging.style.opacity = ''; }
        dragging = null; clearHi();
    });

    document.addEventListener('dragover', function (ev) {
        if (!dragging) { return; }
        var cell = ev.target.closest && ev.target.closest('.gr-cal-cell[data-gr-fecha]');
        if (!cell) { return; }
        ev.preventDefault();
        try { ev.dataTransfer.dropEffect = 'move'; } catch (e) {}
        if (!cell.hasAttribute('data-gr-hi')) {
            clearHi();
            cell.setAttribute('data-gr-hi', '1');
            cell.style.outline = '2px dashed var(--gr-primary)';
        }
    });

    document.addEventListener('drop', function (ev) {
        var cell = ev.target.closest && ev.target.closest('.gr-cal-cell[data-gr-fecha]');
        if (!cell || !dragging) { return; }
        ev.preventDefault();
        var card = dragging;
        dragging = null; clearHi(); card.style.opacity = '';
        var fecha = cell.dataset.grFecha;
        var origen = card.parentNode;
        var destino = cell.querySelector('[data-gr-cards]') || cell;
        if (origen === destino) { return; }
        destino.appendChild(card); // optimista
        var params = { id: card.dataset.grPost, fecha: fecha };
        if (card.dataset.grConvertir === '1') { params.convertir = 1; }
        grPost('router.php?view=rrss_calendario&action=post_move', params).then(function (r) {
            if (r.ok) {
                grToast(r.message || 'Publicación movida al ' + fecha);
                if (card.dataset.grConvertir === '1') { card.dataset.grConvertir = '0'; card.style.maxWidth = ''; }
            } else {
                grToast(r.error || 'No se pudo mover la publicación', false);
                origen.appendChild(card); // revertir
            }
        }).catch(function () {
            grToast('Error de red al mover la publicación', false);
            origen.appendChild(card);
        });
    });

    // Clic: card → editar/ver · zona vacía del día → nuevo post con la fecha precargada
    document.addEventListener('click', function (ev) {
        var card = ev.target.closest && ev.target.closest('.gr-cal-card[data-gr-href]');
        if (card) { grGo(card.dataset.grHref); return; }
        var cell = ev.target.closest && ev.target.closest('.gr-cal-cell[data-gr-newhref]');
        if (cell) { grGo(cell.dataset.grNewhref); }
    });
})();
</script>
