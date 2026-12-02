<?php
/**
 * whatsapp · Vista wa_contactos — agenda de números que han conversado con el negocio.
 * - Búsqueda en tiempo real + filtros → ?partial=table devuelve SOLO #wa-contactos-region
 *   (hx-swap="outerHTML"); el formulario de filtros vive fuera de la región.
 * - ?partial=vincular&contacto=ID&qv=… devuelve el cuerpo del buscador del modal "Vincular".
 * - Modales vanilla (sin Alpine) para Editar / Vincular / Exportar.
 */
require_once __DIR__ . '/../includes/ui_common.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!function_exists('s')) {
    function s($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('wa_contactos_query')) {
    /**
     * Construye el SQL del listado de contactos a partir de los filtros.
     * Mismo constructor que usa actions/contacto_export.php (copia guardada allí por
     * no poder tocar includes/). Portable MySQL/SQLite, placeholders posicionales.
     * @return array{where:string,params:array,order:string,orden:string,dir:string}
     */
    function wa_contactos_query(array $f): array {
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $digits = preg_replace('/\D+/', '', $q);
            $where[] = '(c.nombre LIKE ? OR c.nombre_perfil_wa LIKE ? OR c.telefono LIKE ?' . ($digits !== '' ? ' OR c.telefono LIKE ?' : '') . ')';
            $params[] = $like; $params[] = $like; $params[] = $like;
            if ($digits !== '') { $params[] = '%' . $digits . '%'; }
        }
        $vinc = (string) ($f['vinc'] ?? '');
        if ($vinc === 'si') { $where[] = '(COALESCE(c.cliente_id, 0) > 0 OR COALESCE(c.prospecto_id, 0) > 0)'; }
        elseif ($vinc === 'no') { $where[] = '(COALESCE(c.cliente_id, 0) = 0 AND COALESCE(c.prospecto_id, 0) = 0)'; }
        elseif ($vinc === 'cliente') { $where[] = 'COALESCE(c.cliente_id, 0) > 0'; }
        elseif ($vinc === 'prospecto') { $where[] = 'COALESCE(c.prospecto_id, 0) > 0'; }
        elseif ($vinc === 'nocontactar') { $where[] = 'c.no_contactar = 1'; }
        $etq = (int) ($f['etiqueta'] ?? 0);
        if ($etq > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM wa_conversaciones cv JOIN wa_conversacion_etiquetas ce ON ce.conversacion_id = cv.id WHERE cv.contacto_id = c.id AND ce.etiqueta_id = ?)';
            $params[] = $etq;
        }
        $ag = (int) ($f['agente'] ?? 0);
        if ($ag > 0) { $where[] = 'c.agente_habitual_id = ?'; $params[] = $ag; }
        elseif ($ag === -1) { $where[] = 'COALESCE(c.agente_habitual_id, 0) = 0'; }
        $desde = (string) ($f['desde'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) { $where[] = 'c.ultima_vez >= ?'; $params[] = $desde . ' 00:00:00'; }
        $hasta = (string) ($f['hasta'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) { $where[] = 'c.ultima_vez <= ?'; $params[] = $hasta . ' 23:59:59'; }
        $ids = $f['ids'] ?? null;
        if ($ids !== null) {
            if (is_string($ids)) { $ids = explode(',', $ids); }
            $ids = array_values(array_filter(array_map('intval', (array) $ids), fn($v) => $v > 0));
            $where[] = $ids === [] ? '1=0' : 'c.id IN (' . implode(',', $ids) . ')';
        }
        $columnas = [
            'nombre' => 'COALESCE(c.nombre, c.nombre_perfil_wa, c.telefono)',
            'telefono' => 'c.telefono',
            'vinculado' => '(CASE WHEN COALESCE(c.cliente_id, 0) > 0 THEN 1 WHEN COALESCE(c.prospecto_id, 0) > 0 THEN 2 ELSE 3 END)',
            'etiquetas' => '(SELECT COUNT(DISTINCT ce2.etiqueta_id) FROM wa_conversaciones cv2 JOIN wa_conversacion_etiquetas ce2 ON ce2.conversacion_id = cv2.id WHERE cv2.contacto_id = c.id)',
            'ultima_vez' => 'c.ultima_vez',
            'primera_vez' => 'c.primera_vez',
            'conversaciones' => 'c.num_conversaciones',
            'agente' => 'COALESCE(u.name, \'\')',
        ];
        $orden = (string) ($f['orden'] ?? 'ultima_vez');
        if (!isset($columnas[$orden])) { $orden = 'ultima_vez'; }
        $dir = strtolower((string) ($f['dir'] ?? '')) === 'asc' ? 'ASC' : (isset($f['dir']) && strtolower((string) $f['dir']) === 'desc' ? 'DESC' : ($orden === 'ultima_vez' || $orden === 'conversaciones' ? 'DESC' : 'ASC'));
        $order = $columnas[$orden] . ' ' . $dir . ', c.id DESC';
        return ['where' => implode(' AND ', $where), 'params' => $params, 'order' => $order, 'orden' => $orden, 'dir' => $dir];
    }
}

$uid = wa_current_user_id();
$agent = wa_current_agent($pdo, $uid);
$rol = $agent['rol'];
$puedeEditar = in_array($rol, ['admin', 'agente'], true);
$esAdmin = $rol === 'admin';

$f = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'vinc' => (string) ($_GET['vinc'] ?? ''),
    'etiqueta' => (int) ($_GET['etiqueta'] ?? 0),
    'agente' => (int) ($_GET['agente'] ?? 0),
    'desde' => (string) ($_GET['desde'] ?? ''),
    'hasta' => (string) ($_GET['hasta'] ?? ''),
    'orden' => (string) ($_GET['orden'] ?? 'ultima_vez'),
    'dir' => (string) ($_GET['dir'] ?? ''),
];
$pag = max(1, (int) ($_GET['pag'] ?? 1));
$porPagina = 25;
$partial = (string) ($_GET['partial'] ?? '');

// Catálogos
$etiquetas = [];
try { $etiquetas = $pdo->query('SELECT id, nombre, color, activa FROM wa_etiquetas ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$agentes = [];
try {
    $agentes = $pdo->query('SELECT u.id, u.name FROM wa_agentes a JOIN users u ON u.id = a.usuario_id WHERE a.activo = 1 ORDER BY u.name')->fetchAll(PDO::FETCH_ASSOC);
    if ($agentes === []) { $agentes = $pdo->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_ASSOC); }
} catch (Throwable $e) {}
$agentesMap = [];
foreach ($agentes as $a) { $agentesMap[(int) $a['id']] = (string) $a['name']; }

/* ───────────────── Partial: buscador del modal "Vincular" ───────────────── */
if ($partial === 'vincular') {
    $cid = (int) ($_GET['contacto'] ?? 0);
    $qv = trim((string) ($_GET['qv'] ?? ''));
    $stmt = $pdo->prepare('SELECT * FROM wa_contactos WHERE id = ?');
    $stmt->execute([$cid]);
    $ct = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ct) { echo '<p class="text-sm" style="color:#b91c1c">El contacto no existe.</p>'; return; }
    $linkUrl = 'router.php?view=wa_contactos&action=contacto_link';
    $telNorm = wa_normalize_phone((string) $ct['telefono']);
    $telDigits = ltrim($telNorm, '+');
    $telLocal = strlen($telDigits) > 9 ? substr($telDigits, -9) : $telDigits;
    $buscar = function (string $tabla, string $etiqueta, string $idParam) use ($pdo, $qv, $telLocal, $cid, $linkUrl): string {
        $html = '';
        try {
            if ($qv !== '') {
                $like = '%' . $qv . '%';
                $st = $pdo->prepare('SELECT id, name, phone, email FROM ' . $tabla . ' WHERE name LIKE ? OR phone LIKE ? OR email LIKE ? ORDER BY name LIMIT 8');
                $st->execute([$like, $like, $like]);
            } else {
                $st = $pdo->prepare('SELECT id, name, phone, email FROM ' . $tabla . ' WHERE phone LIKE ? ORDER BY name LIMIT 5');
                $st->execute(['%' . $telLocal . '%']);
            }
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return '<p class="text-xs" style="color:#94a3b8">' . s($etiqueta) . 's: no disponible en este entorno.</p>';
        }
        if ($rows === []) { return ''; }
        foreach ($rows as $r) {
            $coincide = $telLocal !== '' && str_contains(preg_replace('/\D+/', '', (string) $r['phone']), $telLocal);
            $html .= '<div class="flex items-center gap-3 rounded-xl px-3 py-2" style="border:1px solid #e2e8f0;background:#fff">'
                . wa_avatar_html((string) $r['name'], 30, $tabla === 'clients' ? '#128C7E' : '#f59e0b')
                . '<div class="min-w-0 flex-1"><div class="text-sm font-medium truncate" style="color:#0f172a">' . s($r['name'])
                . ' <span class="text-xs font-normal" style="color:#64748b">· ' . s($etiqueta) . ' #' . (int) $r['id'] . '</span>'
                . ($coincide ? ' <span class="text-xs rounded-full px-1.5" style="background:#dcfce7;color:#166534">mismo teléfono</span>' : '') . '</div>'
                . '<div class="text-xs truncate" style="color:#64748b">' . s($r['phone'] ? wa_format_phone((string) $r['phone']) : '—') . ($r['email'] ? ' · ' . s($r['email']) : '') . '</div></div>'
                . '<button type="button" class="rounded-lg px-3 py-1.5 text-xs font-semibold" style="background:var(--wa-dark);color:#fff" data-wa-action="' . s($linkUrl) . '" data-wa-params="' . s(json_encode(['contacto_id' => $cid, $idParam => (int) $r['id']])) . '">Vincular</button>'
                . '</div>';
        }
        return $html;
    };
    $htmlCli = $buscar('clients', 'Cliente', 'cliente_id');
    $htmlPro = $buscar('prospects', 'Prospecto', 'prospecto_id');
    if ($htmlCli === '' && $htmlPro === '') {
        echo '<p class="text-sm rounded-xl px-3 py-3" style="background:#f8fafc;color:#64748b">'
            . ($qv !== '' ? 'Sin resultados para «' . s($qv) . '». Prueba con otro nombre, teléfono o email, o crea la ficha abajo.' : 'No hay clientes ni prospectos con el teléfono ' . s(wa_format_phone($telNorm)) . '. Busca por nombre o crea la ficha abajo.') . '</p>';
    } else {
        echo '<p class="text-xs font-semibold uppercase tracking-wide mb-1" style="color:#64748b">' . ($qv !== '' ? 'Resultados' : 'Sugerencias por teléfono') . '</p>';
        echo '<div class="grid gap-2">' . $htmlCli . $htmlPro . '</div>';
    }
    return;
}

/* ───────────────── Datos del listado ───────────────── */
$qb = wa_contactos_query($f);
$error = '';
$total = 0; $rows = [];
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM wa_contactos c LEFT JOIN users u ON u.id = c.agente_habitual_id WHERE ' . $qb['where']);
    $st->execute($qb['params']);
    $total = (int) $st->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    if ($pag > $paginas) { $pag = $paginas; }
    $offset = ($pag - 1) * $porPagina;
    $st = $pdo->prepare('SELECT c.*, u.name AS agente_nombre FROM wa_contactos c LEFT JOIN users u ON u.id = c.agente_habitual_id WHERE ' . $qb['where']
        . ' ORDER BY ' . $qb['order'] . ' LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) $offset);
    $st->execute($qb['params']);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = 'No se pudo cargar el listado: ' . $e->getMessage();
    $paginas = 1; $pag = 1;
}

$ids = array_map(fn($r) => (int) $r['id'], $rows);
$tagsPorContacto = []; $ultimaConv = []; $nombresCli = []; $nombresPro = [];
if ($ids !== []) {
    $in = implode(',', $ids);
    try {
        $q = $pdo->query('SELECT cv.contacto_id, e.id, e.nombre, e.color FROM wa_conversacion_etiquetas ce JOIN wa_conversaciones cv ON cv.id = ce.conversacion_id JOIN wa_etiquetas e ON e.id = ce.etiqueta_id WHERE cv.contacto_id IN (' . $in . ') ORDER BY e.nombre');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) { $tagsPorContacto[(int) $t['contacto_id']][(int) $t['id']] = $t; }
        $q = $pdo->query('SELECT id, contacto_id FROM wa_conversaciones WHERE contacto_id IN (' . $in . ') ORDER BY archivada ASC, ultimo_mensaje_en ASC, id ASC');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $cv) { $ultimaConv[(int) $cv['contacto_id']] = (int) $cv['id']; }
    } catch (Throwable $e) {}
    $cliIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['cliente_id'], $rows))));
    if ($cliIds !== []) { try { foreach ($pdo->query('SELECT id, name FROM clients WHERE id IN (' . implode(',', $cliIds) . ')')->fetchAll(PDO::FETCH_ASSOC) as $c) { $nombresCli[(int) $c['id']] = (string) $c['name']; } } catch (Throwable $e) {} }
    $proIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['prospecto_id'], $rows))));
    if ($proIds !== []) { try { foreach ($pdo->query('SELECT id, name FROM prospects WHERE id IN (' . implode(',', $proIds) . ')')->fetchAll(PDO::FETCH_ASSOC) as $c) { $nombresPro[(int) $c['id']] = (string) $c['name']; } } catch (Throwable $e) {} }
}

$hayFiltros = $f['q'] !== '' || $f['vinc'] !== '' || $f['etiqueta'] > 0 || $f['agente'] !== 0 || $f['desde'] !== '' || $f['hasta'] !== '';
$baseUrl = 'router.php?view=wa_contactos';
$actUrl = fn(string $a) => $baseUrl . '&action=' . $a;

if (!function_exists('wa_contactos_th')) {
    function wa_contactos_th(string $col, string $label, array $qb, string $align = 'left'): string {
        $activo = $qb['orden'] === $col;
        $next = $activo && $qb['dir'] === 'ASC' ? 'desc' : 'asc';
        $icon = $activo ? ($qb['dir'] === 'ASC' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down';
        return '<th class="px-3 py-2 text-xs font-semibold uppercase tracking-wide select-none" style="text-align:' . $align . ';color:' . ($activo ? '#0f172a' : '#64748b') . ';white-space:nowrap">'
            . '<button type="button" class="inline-flex items-center gap-1 hover:underline" data-wa-sort="' . s($col) . '" data-wa-dir="' . $next . '" title="Ordenar por ' . s($label) . '">'
            . s($label) . '<i data-lucide="' . $icon . '" style="width:12px;height:12px;opacity:' . ($activo ? '1' : '.5') . '"></i></button></th>';
    }
}

/* ───────────────── Región de la tabla (partial=table o inline) ───────────────── */
$renderRegion = function () use ($rows, $total, $pag, $paginas, $porPagina, $qb, $tagsPorContacto, $ultimaConv, $nombresCli, $nombresPro, $agentesMap, $puedeEditar, $esAdmin, $hayFiltros, $error, $actUrl, $etiquetas, $agentes) {
    ?>
<div id="wa-contactos-region">
  <?php if ($error !== ''): ?>
    <div class="rounded-xl px-4 py-3 mb-3 text-sm" style="background:#fee2e2;color:#b91c1c"><?= s($error) ?></div>
  <?php endif; ?>

  <?php if ($puedeEditar && $rows !== []): ?>
  <div id="wa-bulk-bar" class="rounded-2xl mb-3 px-4 py-3 flex flex-wrap items-center gap-2" style="display:none;background:#0f172a;color:#fff">
    <span class="text-sm font-semibold"><span id="wa-bulk-count">0</span> seleccionado(s)</span>
    <span style="width:1px;height:22px;background:#334155"></span>
    <div class="flex items-center gap-1">
      <select id="wa-bulk-etiqueta" class="rounded-lg text-sm px-2 py-1.5" style="background:#1e293b;color:#fff;border:1px solid #334155">
        <option value="">Etiqueta…</option>
        <?php foreach ($etiquetas as $e): if (!(int) $e['activa']) continue; ?><option value="<?= (int) $e['id'] ?>"><?= s($e['nombre']) ?></option><?php endforeach; ?>
      </select>
      <button type="button" class="rounded-lg px-2.5 py-1.5 text-sm font-medium" style="background:var(--wa-green);color:#0b3d2e" data-wa-bulk="etiqueta"><i data-lucide="tag" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> Añadir etiqueta</button>
    </div>
    <div class="flex items-center gap-1">
      <select id="wa-bulk-agente" class="rounded-lg text-sm px-2 py-1.5" style="background:#1e293b;color:#fff;border:1px solid #334155">
        <option value="">Agente habitual…</option>
        <option value="0">— Sin agente —</option>
        <?php foreach ($agentes as $a): ?><option value="<?= (int) $a['id'] ?>"><?= s($a['name']) ?></option><?php endforeach; ?>
      </select>
      <button type="button" class="rounded-lg px-2.5 py-1.5 text-sm font-medium" style="background:#334155;color:#fff" data-wa-bulk="agente"><i data-lucide="user-check" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> Asignar</button>
    </div>
    <button type="button" class="rounded-lg px-2.5 py-1.5 text-sm font-medium" style="background:#334155;color:#fff" data-wa-bulk="export"><i data-lucide="download" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> Exportar selección</button>
    <?php if ($esAdmin): ?>
    <button type="button" class="rounded-lg px-2.5 py-1.5 text-sm font-medium" style="background:#7f1d1d;color:#fff" data-wa-bulk="no_contactar"><i data-lucide="ban" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> No contactar</button>
    <?php endif; ?>
    <button type="button" class="ml-auto text-sm underline" style="color:#cbd5e1" data-wa-bulk="clear">Quitar selección</button>
  </div>
  <?php endif; ?>

  <div class="rounded-2xl border bg-white overflow-hidden" style="border-color:#e2e8f0">
    <?php if ($rows === []): ?>
      <div class="px-6 py-14 text-center">
        <span style="width:64px;height:64px;border-radius:20px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="<?= $hayFiltros ? 'search-x' : 'users' ?>" style="width:30px;height:30px"></i></span>
        <?php if ($hayFiltros): ?>
          <h3 class="mt-4 text-base font-semibold" style="color:#0f172a">Ningún contacto coincide con los filtros</h3>
          <p class="mt-1 text-sm" style="color:#64748b">Prueba a cambiar la búsqueda o <button type="button" class="underline font-medium" style="color:var(--wa-dark)" data-wa-filtros-reset>limpiar los filtros</button>.</p>
        <?php else: ?>
          <h3 class="mt-4 text-base font-semibold" style="color:#0f172a">Todavía no hay contactos</h3>
          <p class="mt-1 text-sm" style="color:#64748b">Aparecerán aquí en cuanto alguien escriba a tu número de WhatsApp<?= $puedeEditar ? ', o puedes añadir uno manualmente con «Nuevo contacto»' : '' ?>.</p>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table class="w-full text-sm" style="min-width:960px;border-collapse:collapse">
        <thead style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
          <tr>
            <?php if ($puedeEditar): ?><th class="px-3 py-2" style="width:36px"><input type="checkbox" id="wa-chk-all" aria-label="Seleccionar todos" style="accent-color:#128C7E"></th><?php endif; ?>
            <?= wa_contactos_th('nombre', 'Nombre', $qb) ?>
            <?= wa_contactos_th('telefono', 'Teléfono', $qb) ?>
            <?= wa_contactos_th('vinculado', 'Vinculado a', $qb) ?>
            <?= wa_contactos_th('etiquetas', 'Etiquetas', $qb) ?>
            <?= wa_contactos_th('ultima_vez', 'Último mensaje', $qb) ?>
            <?= wa_contactos_th('conversaciones', 'Conversaciones', $qb, 'center') ?>
            <?= wa_contactos_th('agente', 'Agente habitual', $qb) ?>
            <th class="px-3 py-2 text-xs font-semibold uppercase tracking-wide" style="text-align:right;color:#64748b">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r):
            $id = (int) $r['id'];
            $nombre = (string) ($r['nombre'] ?: $r['nombre_perfil_wa'] ?: wa_format_phone((string) $r['telefono']));
            $noContactar = (int) $r['no_contactar'] === 1;
            $convId = $ultimaConv[$id] ?? 0;
            $chatUrl = $convId > 0 ? 'router.php?view=wa_inbox&conversacion=' . $convId : 'router.php?view=wa_inbox&contacto=' . $id;
            $item = ['id' => $id, 'nombre' => (string) ($r['nombre'] ?? ''), 'perfil' => (string) ($r['nombre_perfil_wa'] ?? ''), 'telefono' => (string) $r['telefono'],
                'telefono_fmt' => wa_format_phone((string) $r['telefono']), 'agente_habitual_id' => (int) ($r['agente_habitual_id'] ?? 0), 'no_contactar' => $noContactar ? 1 : 0,
                'cliente_id' => (int) ($r['cliente_id'] ?? 0), 'prospecto_id' => (int) ($r['prospecto_id'] ?? 0)];
            $itemJson = s(json_encode($item, JSON_UNESCAPED_UNICODE));
        ?>
          <tr style="border-bottom:1px solid #f1f5f9<?= $noContactar ? ';background:#fff7f7' : '' ?>" class="wa-row">
            <?php if ($puedeEditar): ?><td class="px-3 py-2"><input type="checkbox" class="wa-chk" value="<?= $id ?>" aria-label="Seleccionar <?= s($nombre) ?>" style="accent-color:#128C7E"></td><?php endif; ?>
            <td class="px-3 py-2">
              <div class="flex items-center gap-2.5">
                <?= wa_avatar_html($nombre, 34, $noContactar ? '#9ca3af' : '#128C7E') ?>
                <div class="min-w-0">
                  <div class="font-medium truncate" style="color:#0f172a;max-width:220px"><?= s($nombre) ?></div>
                  <div class="text-xs truncate" style="color:#64748b;max-width:220px">
                    <?php if ($r['nombre_perfil_wa'] && $r['nombre']): ?>Perfil WA: <?= s($r['nombre_perfil_wa']) ?><?php elseif (!$r['nombre'] && $r['nombre_perfil_wa']): ?>Nombre de perfil de WhatsApp<?php else: ?>Sin nombre de perfil<?php endif; ?>
                  </div>
                  <?php if ($noContactar): ?><span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium mt-0.5" style="background:#fee2e2;color:#b91c1c"><i data-lucide="ban" style="width:11px;height:11px"></i>No contactar</span><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="px-3 py-2" style="white-space:nowrap;color:#334155">
              <button type="button" class="inline-flex items-center gap-1 hover:underline" title="Copiar teléfono" data-wa-copy="<?= s($r['telefono']) ?>"><?= s(wa_format_phone((string) $r['telefono'])) ?><i data-lucide="copy" style="width:12px;height:12px;opacity:.5"></i></button>
            </td>
            <td class="px-3 py-2">
              <?php if ((int) $r['cliente_id'] > 0): ?>
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="background:#e6f7ee;color:#0b6b52"><i data-lucide="briefcase" style="width:11px;height:11px"></i>Cliente · <?= s($nombresCli[(int) $r['cliente_id']] ?? ('#' . (int) $r['cliente_id'])) ?></span>
              <?php elseif ((int) $r['prospecto_id'] > 0): ?>
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="background:#fef3c7;color:#92400e"><i data-lucide="user-plus" style="width:11px;height:11px"></i>Prospecto · <?= s($nombresPro[(int) $r['prospecto_id']] ?? ('#' . (int) $r['prospecto_id'])) ?></span>
              <?php else: ?>
                <span class="text-xs" style="color:#94a3b8">Sin vincular</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex flex-wrap gap-1" style="max-width:240px">
                <?php foreach ($tagsPorContacto[$id] ?? [] as $t) { echo wa_tag_chip((string) $t['nombre'], (string) $t['color']); } ?>
                <?php if (empty($tagsPorContacto[$id])): ?><span class="text-xs" style="color:#cbd5e1">—</span><?php endif; ?>
              </div>
            </td>
            <td class="px-3 py-2" style="white-space:nowrap;color:#334155" title="<?= s($r['ultima_vez'] ?: '') ?>">
              <?= $r['ultima_vez'] ? s(wa_fecha_relativa((string) $r['ultima_vez'])) : '<span style="color:#94a3b8">—</span>' ?>
              <?php if ($r['primera_vez']): ?><div class="text-xs" style="color:#94a3b8">desde <?= s(date('d/m/Y', strtotime((string) $r['primera_vez']))) ?></div><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-center" style="color:#334155"><span class="inline-flex items-center justify-center rounded-full text-xs font-semibold" style="min-width:26px;height:22px;padding:0 8px;background:#f1f5f9"><?= (int) $r['num_conversaciones'] ?></span></td>
            <td class="px-3 py-2" style="white-space:nowrap;color:#334155">
              <?php if ($r['agente_nombre']): ?><span class="inline-flex items-center gap-1.5"><?= wa_avatar_html((string) $r['agente_nombre'], 22, '#475569') ?><?= s($r['agente_nombre']) ?></span><?php else: ?><span class="text-xs" style="color:#94a3b8">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2" style="white-space:nowrap;text-align:right">
              <div class="inline-flex items-center gap-1">
                <a <?= wa_nav_attrs($chatUrl) ?> class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold" style="background:var(--wa-green);color:#0b3d2e" title="Abrir chat"><i data-lucide="message-circle" style="width:13px;height:13px"></i>Abrir chat</a>
                <?php if ($puedeEditar): ?>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" style="border:1px solid #e2e8f0;color:#334155" title="Vincular con cliente o prospecto" data-wa-open="vincular" data-wa-item="<?= $itemJson ?>"><i data-lucide="link" style="width:14px;height:14px"></i></button>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" style="border:1px solid #e2e8f0;color:#334155" title="Editar" data-wa-open="editar" data-wa-item="<?= $itemJson ?>"><i data-lucide="pencil" style="width:14px;height:14px"></i></button>
                <?php endif; ?>
                <?php if ($esAdmin): ?>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" style="border:1px solid #fecaca;color:#b91c1c" title="Eliminar contacto" data-wa-action="<?= s($actUrl('contacto_delete')) ?>" data-wa-params="<?= s(json_encode(['id' => $id])) ?>" data-wa-confirm="¿Eliminar el contacto «<?= s($nombre) ?>»? Sus conversaciones quedarán archivadas y los mensajes se conservan."><i data-lucide="trash-2" style="width:14px;height:14px"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="flex flex-wrap items-center gap-2 px-4 py-3 text-sm" style="border-top:1px solid #e2e8f0;color:#64748b">
      <span><?= $total ?> contacto<?= $total === 1 ? '' : 's' ?> · página <?= $pag ?> de <?= $paginas ?></span>
      <div class="ml-auto inline-flex items-center gap-1">
        <button type="button" class="rounded-lg px-2.5 py-1" style="border:1px solid #e2e8f0;color:#334155<?= $pag <= 1 ? ';opacity:.4' : '' ?>" data-wa-pag="<?= max(1, $pag - 1) ?>" <?= $pag <= 1 ? 'disabled' : '' ?>><i data-lucide="chevron-left" style="width:14px;height:14px"></i></button>
        <?php
          $ini = max(1, $pag - 2); $fin = min($paginas, $ini + 4); $ini = max(1, $fin - 4);
          for ($p = $ini; $p <= $fin; $p++): ?>
          <button type="button" class="rounded-lg px-2.5 py-1 text-sm" style="<?= $p === $pag ? 'background:var(--wa-dark);color:#fff;font-weight:600' : 'border:1px solid #e2e8f0;color:#334155' ?>" data-wa-pag="<?= $p ?>"><?= $p ?></button>
        <?php endfor; ?>
        <button type="button" class="rounded-lg px-2.5 py-1" style="border:1px solid #e2e8f0;color:#334155<?= $pag >= $paginas ? ';opacity:.4' : '' ?>" data-wa-pag="<?= min($paginas, $pag + 1) ?>" <?= $pag >= $paginas ? 'disabled' : '' ?>><i data-lucide="chevron-right" style="width:14px;height:14px"></i></button>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
    <?php
};

if ($partial === 'table') { $renderRegion(); return; }

/* ───────────────── Página completa ───────────────── */
$acciones = '';
if ($puedeEditar) {
    $acciones .= '<button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold" style="background:var(--wa-green);color:#0b3d2e" data-wa-open="editar" data-wa-item="' . s(json_encode(['id' => 0])) . '"><i data-lucide="user-plus" style="width:16px;height:16px"></i>Nuevo contacto</button>';
}
$acciones .= '<button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium" style="background:#fff;color:#334155;border:1px solid #e2e8f0" data-wa-open="export"><i data-lucide="download" style="width:16px;height:16px"></i>Exportar</button>';

wa_shell_open($pdo, [
    'active' => 'wa_contactos',
    'title' => 'WhatsApp · Contactos',
    'description' => 'Todos los números que han conversado con tu negocio y su vínculo con el CRM.',
    'actions_html' => $acciones,
]);
?>

<form id="wa-contactos-filtros" class="rounded-2xl border bg-white px-4 py-3 mb-3 flex flex-wrap items-end gap-2" style="border-color:#e2e8f0"
      hx-get="router.php?view=wa_contactos" hx-target="#wa-contactos-region" hx-swap="outerHTML"
      hx-trigger="input changed delay:350ms from:#wa-f-q, change, wa:refresh"
      hx-indicator="#wa-f-spin" autocomplete="off">
  <input type="hidden" name="partial" value="table">
  <input type="hidden" name="orden" id="wa-f-orden" value="<?= s($qb['orden']) ?>">
  <input type="hidden" name="dir" id="wa-f-dir" value="<?= s(strtolower($qb['dir'])) ?>">
  <input type="hidden" name="pag" id="wa-f-pag" value="<?= (int) $pag ?>">
  <label class="flex-1" style="min-width:220px">
    <span class="block text-xs font-medium mb-1" style="color:#64748b">Buscar</span>
    <span class="relative block">
      <i data-lucide="search" style="width:15px;height:15px;position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#94a3b8"></i>
      <input type="search" id="wa-f-q" name="q" value="<?= s($f['q']) ?>" placeholder="Nombre, perfil o teléfono…" class="<?= htmlspecialchars(ui_button_classes('ghost', 'md'), ENT_QUOTES) ?> w-full" style="padding-left:32px;padding-right:32px;border:1px solid #e2e8f0">
      <i id="wa-f-spin" data-lucide="loader-2" class="htmx-indicator" style="width:15px;height:15px;position:absolute;right:10px;top:50%;transform:translateY(-50%);color:#128C7E;animation:wa-spin 1s linear infinite"></i>
    </span>
  </label>
  <label>
    <span class="block text-xs font-medium mb-1" style="color:#64748b">Vínculo CRM</span>
    <select name="vinc" class="rounded-lg text-sm py-2 px-2" style="border:1px solid #e2e8f0">
      <option value="">Todos</option>
      <option value="si" <?= $f['vinc'] === 'si' ? 'selected' : '' ?>>Vinculados</option>
      <option value="cliente" <?= $f['vinc'] === 'cliente' ? 'selected' : '' ?>>· Solo clientes</option>
      <option value="prospecto" <?= $f['vinc'] === 'prospecto' ? 'selected' : '' ?>>· Solo prospectos</option>
      <option value="no" <?= $f['vinc'] === 'no' ? 'selected' : '' ?>>Sin vincular</option>
      <option value="nocontactar" <?= $f['vinc'] === 'nocontactar' ? 'selected' : '' ?>>Marcados «No contactar»</option>
    </select>
  </label>
  <label>
    <span class="block text-xs font-medium mb-1" style="color:#64748b">Etiqueta</span>
    <select name="etiqueta" class="rounded-lg text-sm py-2 px-2" style="border:1px solid #e2e8f0">
      <option value="">Todas</option>
      <?php foreach ($etiquetas as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $f['etiqueta'] === (int) $e['id'] ? 'selected' : '' ?>><?= s($e['nombre']) ?><?= (int) $e['activa'] ? '' : ' (inactiva)' ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>
    <span class="block text-xs font-medium mb-1" style="color:#64748b">Agente habitual</span>
    <select name="agente" class="rounded-lg text-sm py-2 px-2" style="border:1px solid #e2e8f0">
      <option value="">Todos</option>
      <option value="-1" <?= $f['agente'] === -1 ? 'selected' : '' ?>>Sin agente</option>
      <?php foreach ($agentes as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $f['agente'] === (int) $a['id'] ? 'selected' : '' ?>><?= s($a['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>
    <span class="block text-xs font-medium mb-1" style="color:#64748b">Último mensaje desde</span>
    <input type="date" name="desde" value="<?= s($f['desde']) ?>" class="rounded-lg text-sm py-2 px-2" style="border:1px solid #e2e8f0">
  </label>
  <label>
    <span class="block text-xs font-medium mb-1" style="color:#64748b">hasta</span>
    <input type="date" name="hasta" value="<?= s($f['hasta']) ?>" class="rounded-lg text-sm py-2 px-2" style="border:1px solid #e2e8f0">
  </label>
  <button type="button" class="rounded-lg px-3 py-2 text-sm" style="border:1px solid #e2e8f0;color:#334155<?= $hayFiltros ? '' : ';display:none' ?>" data-wa-filtros-reset title="Limpiar filtros"><i data-lucide="x" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> Limpiar</button>
</form>

<?php $renderRegion(); ?>

<?php if ($puedeEditar): ?>
<!-- Modal: Nuevo / Editar contacto -->
<div id="wa-modal-editar" class="wa-ct-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="wa-modal-editar-title">
  <div class="wa-ct-card">
    <div class="flex items-center gap-2 mb-4">
      <span style="width:36px;height:36px;border-radius:10px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="user-pen" style="width:18px;height:18px"></i></span>
      <h2 id="wa-modal-editar-title" class="text-base font-semibold" style="color:#0f172a;margin:0">Editar contacto</h2>
      <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> ml-auto" style="color:#64748b" data-wa-close aria-label="Cerrar"><i data-lucide="x" style="width:18px;height:18px"></i></button>
    </div>
    <form class="wa-ajax-form grid gap-3" hx-boost="false" action="<?= s($actUrl('contacto_save')) ?>" id="wa-form-editar">
      <input type="hidden" name="id" value="0">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> grid gap-1">
        <span class="font-medium" style="color:#334155">Nombre</span>
        <input type="text" name="nombre" maxlength="190" placeholder="Nombre con el que lo identificas" class="rounded-lg px-3 py-2" style="border:1px solid #e2e8f0">
        <span class="text-xs" style="color:#94a3b8" id="wa-editar-perfil"></span>
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> grid gap-1">
        <span class="font-medium" style="color:#334155">Teléfono <span style="color:#dc2626">*</span></span>
        <input type="tel" name="telefono" required placeholder="+34 600 000 000" class="rounded-lg px-3 py-2" style="border:1px solid #e2e8f0">
        <span class="text-xs" style="color:#94a3b8">Formato internacional. Si escribes 9 dígitos se asume España (+34).</span>
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> grid gap-1">
        <span class="font-medium" style="color:#334155">Agente habitual</span>
        <select name="agente_habitual_id" class="rounded-lg px-3 py-2" style="border:1px solid #e2e8f0">
          <option value="0">— Sin agente —</option>
          <?php foreach ($agentes as $a): ?><option value="<?= (int) $a['id'] ?>"><?= s($a['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-start gap-2" style="background:#fff7f7;border:1px solid #fecaca">
        <input type="checkbox" name="no_contactar" value="1" style="accent-color:#dc2626;margin-top:3px">
        <span><span class="font-medium" style="color:#b91c1c">No contactar</span><br><span class="text-xs" style="color:#7f1d1d">El contacto ha pedido no recibir mensajes. La bandeja bloqueará el inicio de chats nuevos con este número.</span></span>
      </label>
      <div class="flex justify-end gap-2 mt-1">
        <button type="button" class="rounded-lg px-4 py-2 text-sm" style="border:1px solid #e2e8f0;color:#334155" data-wa-close>Cancelar</button>
        <button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold" style="background:var(--wa-dark);color:#fff">Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Vincular con el CRM -->
<div id="wa-modal-vincular" class="wa-ct-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="wa-modal-vincular-title">
  <div class="wa-ct-card" style="max-width:560px">
    <div class="flex items-center gap-2 mb-1">
      <span style="width:36px;height:36px;border-radius:10px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="link" style="width:18px;height:18px"></i></span>
      <div>
        <h2 id="wa-modal-vincular-title" class="text-base font-semibold" style="color:#0f172a;margin:0">Vincular con el CRM</h2>
        <p class="text-xs" style="color:#64748b;margin:0" id="wa-vincular-sub"></p>
      </div>
      <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> ml-auto" style="color:#64748b" data-wa-close aria-label="Cerrar"><i data-lucide="x" style="width:18px;height:18px"></i></button>
    </div>
    <div id="wa-vincular-actual" class="text-sm rounded-xl px-3 py-2 my-3" style="background:#f8fafc;color:#334155;display:none"></div>
    <div class="mt-3">
      <input type="hidden" id="wa-vincular-cid" name="contacto" value="0">
      <span class="relative block">
        <i data-lucide="search" style="width:15px;height:15px;position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#94a3b8"></i>
        <input type="search" id="wa-vincular-q" name="qv" placeholder="Buscar cliente o prospecto por nombre, teléfono o email…" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>" style="padding-left:32px;border:1px solid #e2e8f0"
               hx-get="router.php?view=wa_contactos&partial=vincular" hx-include="#wa-vincular-cid" hx-target="#wa-vincular-resultados" hx-swap="innerHTML"
               hx-trigger="input changed delay:300ms, search, wa:buscar">
      </span>
    </div>
    <div id="wa-vincular-resultados" class="mt-3 grid gap-2" style="max-height:260px;overflow-y:auto"></div>
    <div class="mt-4 pt-4" style="border-top:1px dashed #e2e8f0">
      <p class="text-xs font-semibold uppercase tracking-wide mb-2" style="color:#64748b">O crear una ficha nueva</p>
      <form class="wa-ajax-form grid gap-2" hx-boost="false" action="<?= s($actUrl('contacto_link')) ?>" id="wa-form-crear">
        <input type="hidden" name="contacto_id" value="0">
        <input type="hidden" name="crear" value="">
        <div class="grid gap-2" style="grid-template-columns:1fr 1fr">
          <input type="text" name="nombre" placeholder="Nombre" class="rounded-lg px-3 py-2 text-sm" style="border:1px solid #e2e8f0">
          <input type="text" name="telefono_visible" placeholder="Teléfono" class="rounded-lg px-3 py-2 text-sm" style="border:1px solid #e2e8f0;background:#f8fafc" readonly>
        </div>
        <input type="email" name="email" placeholder="Email (opcional)" class="rounded-lg px-3 py-2 text-sm" style="border:1px solid #e2e8f0">
        <div class="flex flex-wrap justify-end gap-2">
          <button type="submit" class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold" style="background:var(--wa-dark);color:#fff" data-wa-crear="cliente"><i data-lucide="briefcase" style="width:14px;height:14px"></i>Crear cliente</button>
          <button type="submit" class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold" style="background:#f59e0b;color:#fff" data-wa-crear="prospecto"><i data-lucide="user-plus" style="width:14px;height:14px"></i>Crear prospecto</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Modal: Exportar -->
<div id="wa-modal-export" class="wa-ct-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="wa-modal-export-title">
  <div class="wa-ct-card">
    <div class="flex items-center gap-2 mb-4">
      <span style="width:36px;height:36px;border-radius:10px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="download" style="width:18px;height:18px"></i></span>
      <h2 id="wa-modal-export-title" class="text-base font-semibold" style="color:#0f172a;margin:0">Exportar contactos</h2>
      <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> ml-auto" style="color:#64748b" data-wa-close aria-label="Cerrar"><i data-lucide="x" style="width:18px;height:18px"></i></button>
    </div>
    <form method="get" action="router.php?view=wa_contactos&action=contacto_export" hx-boost="false" target="_blank" id="wa-form-export" class="grid gap-3 text-sm">
      <input type="hidden" name="view" value="wa_contactos">
      <input type="hidden" name="action" value="contacto_export">
      <div id="wa-export-filtros"></div>
      <div class="grid gap-1">
        <span class="font-medium" style="color:#334155">Qué exportar</span>
        <label class="flex items-center gap-2"><input type="radio" name="periodo" value="activo" checked style="accent-color:#128C7E"> Contactos según los filtros actuales</label>
        <label class="flex items-center gap-2"><input type="radio" name="periodo" value="mes" style="accent-color:#128C7E"> Último mensaje en el mes
          <select name="periodo_mes_m" class="rounded-lg px-2 py-1" style="border:1px solid #e2e8f0"><?php foreach (['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $i => $m): ?><option value="<?= $i + 1 ?>" <?= ($i + 1) === (int) date('n') ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select>
          <input type="number" name="periodo_mes_y" value="<?= date('Y') ?>" min="2000" max="2100" class="rounded-lg px-2 py-1" style="border:1px solid #e2e8f0;width:84px"></label>
        <label class="flex items-center gap-2"><input type="radio" name="periodo" value="anyo" style="accent-color:#128C7E"> Último mensaje en el año
          <input type="number" name="periodo_anyo" value="<?= date('Y') ?>" min="2000" max="2100" class="rounded-lg px-2 py-1" style="border:1px solid #e2e8f0;width:84px"></label>
        <label class="flex items-center gap-2 flex-wrap"><input type="radio" name="periodo" value="rango" style="accent-color:#128C7E"> Último mensaje entre
          <input type="date" name="periodo_desde" class="rounded-lg px-2 py-1" style="border:1px solid #e2e8f0"> y <input type="date" name="periodo_hasta" class="rounded-lg px-2 py-1" style="border:1px solid #e2e8f0"></label>
        <label class="flex items-center gap-2"><input type="radio" name="periodo" value="todo" style="accent-color:#128C7E"> Todos los contactos</label>
      </div>
      <div class="grid gap-1">
        <span class="font-medium" style="color:#334155">Formato</span>
        <div class="flex gap-2">
          <label class="flex items-center gap-1.5 rounded-lg px-3 py-2" style="border:1px solid #e2e8f0"><input type="radio" name="formato" value="csv" checked style="accent-color:#128C7E"> CSV</label>
          <label class="flex items-center gap-1.5 rounded-lg px-3 py-2" style="border:1px solid #e2e8f0"><input type="radio" name="formato" value="excel" style="accent-color:#128C7E"> Excel</label>
          <label class="flex items-center gap-1.5 rounded-lg px-3 py-2" style="border:1px solid #e2e8f0"><input type="radio" name="formato" value="pdf" style="accent-color:#128C7E"> PDF</label>
        </div>
      </div>
      <div class="flex justify-end gap-2 mt-1">
        <button type="button" class="rounded-lg px-4 py-2 text-sm" style="border:1px solid #e2e8f0;color:#334155" data-wa-close>Cancelar</button>
        <button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold" style="background:var(--wa-dark);color:#fff">Descargar</button>
      </div>
    </form>
  </div>
</div>
<!-- Form oculto: exportar selección (GET en pestaña nueva) -->
<form method="get" action="router.php?view=wa_contactos&action=contacto_export" hx-boost="false" target="_blank" id="wa-form-export-sel" style="display:none">
  <input type="hidden" name="view" value="wa_contactos"><input type="hidden" name="action" value="contacto_export">
  <input type="hidden" name="periodo" value="todo"><input type="hidden" name="formato" value="csv"><div id="wa-export-sel-ids"></div>
</form>

<style>
  @keyframes wa-spin { to { transform: translateY(-50%) rotate(360deg); } }
  #wa-f-spin { opacity: 0; } #wa-f-spin.htmx-request, .htmx-request #wa-f-spin { opacity: 1; }
  .wa-ct-modal { position: fixed; inset: 0; z-index: 9000; align-items: center; justify-content: center; padding: 20px; background: rgba(15,23,42,.55); backdrop-filter: blur(2px); }
  .wa-ct-card { background: #fff; border-radius: 16px; width: 100%; max-width: 480px; max-height: calc(100vh - 40px); overflow-y: auto; box-shadow: 0 20px 50px rgba(0,0,0,.25); padding: 22px; }
  .wa-row:hover { background: #f8fafc; }
</style>

<script data-fragment-script="wa-contactos">
(function () {
    var WA_CT = '1.0';
    if (window.__waContactosInit === WA_CT) { return; }
    if (window.__waContactosTeardown) { window.__waContactosTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__waContactosTeardown = [];
    window.__waContactosInit = WA_CT;
    function on(tipo, fn, cap) { document.addEventListener(tipo, fn, cap); window.__waContactosTeardown.push(function () { document.removeEventListener(tipo, fn, cap); }); }
    function $(id) { return document.getElementById(id); }
    function filtros() { return $('wa-contactos-filtros'); }
    function refrescar() { var f = filtros(); if (f && window.htmx) { htmx.trigger(f, 'wa:refresh'); } }

    /* ── Modales ── */
    var abierto = null;
    function abrir(id) {
        cerrar();
        var m = $(id); if (!m) return;
        m.style.display = 'flex'; abierto = m; document.body.style.overflow = 'hidden';
        if (window.waIcons) waIcons();
        var foco = m.querySelector('input:not([type=hidden]):not([readonly]), select, button'); if (foco) { try { foco.focus(); } catch (e) {} }
    }
    function cerrar() { if (abierto) { abierto.style.display = 'none'; abierto = null; document.body.style.overflow = ''; } }
    window.waContactosCerrar = cerrar;

    on('click', function (ev) {
        var t = ev.target;
        var abrirBtn = t.closest && t.closest('[data-wa-open]');
        if (abrirBtn) {
            ev.preventDefault();
            var tipo = abrirBtn.dataset.waOpen, item = {};
            try { item = JSON.parse(abrirBtn.dataset.waItem || '{}'); } catch (e) {}
            if (tipo === 'editar') { prepararEditar(item); abrir('wa-modal-editar'); }
            else if (tipo === 'vincular') { prepararVincular(item); abrir('wa-modal-vincular'); }
            else if (tipo === 'export') { prepararExport(); abrir('wa-modal-export'); }
            return;
        }
        if (t.closest && t.closest('[data-wa-close]')) { ev.preventDefault(); cerrar(); return; }
        if (abierto && t === abierto) { cerrar(); return; }
        var copy = t.closest && t.closest('[data-wa-copy]');
        if (copy) { ev.preventDefault(); if (window.waCopy) waCopy(copy.dataset.waCopy); return; }
        var sort = t.closest && t.closest('[data-wa-sort]');
        if (sort) { ev.preventDefault(); $('wa-f-orden').value = sort.dataset.waSort; $('wa-f-dir').value = sort.dataset.waDir; $('wa-f-pag').value = '1'; refrescar(); return; }
        var pag = t.closest && t.closest('[data-wa-pag]');
        if (pag && !pag.disabled) { ev.preventDefault(); $('wa-f-pag').value = pag.dataset.waPag; refrescar(); return; }
        var reset = t.closest && t.closest('[data-wa-filtros-reset]');
        if (reset) {
            ev.preventDefault(); var f = filtros(); if (!f) return;
            ['q', 'vinc', 'etiqueta', 'agente', 'desde', 'hasta'].forEach(function (n) { var el = f.elements[n]; if (el) el.value = ''; });
            $('wa-f-pag').value = '1'; reset.style.display = 'none'; refrescar(); return;
        }
        var crear = t.closest && t.closest('[data-wa-crear]');
        if (crear) { var fc = crear.closest('form'); if (fc) fc.elements['crear'].value = crear.dataset.waCrear; return; }
        var bulk = t.closest && t.closest('[data-wa-bulk]');
        if (bulk) { ev.preventDefault(); accionMasiva(bulk.dataset.waBulk); return; }
    });
    // El Enter en el buscador no debe enviar el formulario de filtros por navegación nativa.
    on('submit', function (ev) { if (ev.target && ev.target.id === 'wa-contactos-filtros') { ev.preventDefault(); ev.stopPropagation(); refrescar(); } }, true);
    on('keydown', function (ev) { if (ev.key === 'Escape' && abierto && !document.querySelector('[data-wa-modal="confirm"]')) { cerrar(); } });

    // Cualquier cambio en los filtros (no en los ocultos) vuelve a la página 1.
    on('input', function (ev) {
        var f = filtros(); if (!f || !f.contains(ev.target) || ev.target.type === 'hidden') return;
        $('wa-f-pag').value = '1';
        var r = f.querySelector('[data-wa-filtros-reset]'); if (r) r.style.display = '';
    });
    on('change', function (ev) { var f = filtros(); if (f && f.contains(ev.target) && ev.target.type !== 'hidden') { $('wa-f-pag').value = '1'; } });

    /* ── Editar ── */
    function prepararEditar(item) {
        var form = $('wa-form-editar'); if (!form) return;
        var nuevo = !item.id;
        $('wa-modal-editar-title').textContent = nuevo ? 'Nuevo contacto' : 'Editar contacto';
        form.elements['id'].value = item.id || 0;
        form.elements['nombre'].value = item.nombre || '';
        form.elements['telefono'].value = nuevo ? '' : (item.telefono_fmt || item.telefono || '');
        form.elements['agente_habitual_id'].value = String(item.agente_habitual_id || 0);
        form.elements['no_contactar'].checked = !!item.no_contactar;
        $('wa-editar-perfil').textContent = item.perfil ? 'Nombre de perfil en WhatsApp: ' + item.perfil + ' (solo lectura)' : (nuevo ? '' : 'Sin nombre de perfil de WhatsApp todavía.');
    }

    /* ── Vincular ── */
    function prepararVincular(item) {
        $('wa-vincular-cid').value = item.id;
        $('wa-vincular-sub').textContent = (item.nombre || item.perfil || item.telefono_fmt) + ' · ' + item.telefono_fmt;
        var actual = $('wa-vincular-actual');
        if (item.cliente_id || item.prospecto_id) {
            actual.style.display = '';
            actual.innerHTML = '';
            var span = document.createElement('span');
            span.textContent = 'Actualmente vinculado a ' + (item.cliente_id ? 'cliente #' + item.cliente_id : 'prospecto #' + item.prospecto_id) + '. ';
            var b = document.createElement('button'); b.type = 'button'; b.className = 'underline font-medium'; b.style.color = '#b91c1c';
            b.textContent = 'Desvincular';
            b.setAttribute('data-wa-action', 'router.php?view=wa_contactos&action=contacto_link');
            b.setAttribute('data-wa-params', JSON.stringify({ contacto_id: item.id, desvincular: 1 }));
            b.setAttribute('data-wa-confirm', '¿Quitar el vínculo de este contacto con el CRM? No se borra ninguna ficha.');
            actual.appendChild(span); actual.appendChild(b);
        } else { actual.style.display = 'none'; actual.innerHTML = ''; }
        var q = $('wa-vincular-q'); q.value = '';
        var res = $('wa-vincular-resultados'); res.innerHTML = '<p class="text-xs" style="color:#94a3b8">Buscando coincidencias…</p>';
        var fc = $('wa-form-crear');
        fc.elements['contacto_id'].value = item.id; fc.elements['crear'].value = '';
        fc.elements['nombre'].value = item.nombre || item.perfil || ''; fc.elements['telefono_visible'].value = item.telefono_fmt || ''; fc.elements['email'].value = '';
        if (window.htmx) { htmx.process($('wa-modal-vincular')); htmx.trigger(q, 'wa:buscar'); }
    }

    /* ── Exportar ── */
    function prepararExport() {
        var cont = $('wa-export-filtros'); if (!cont) return;
        cont.innerHTML = '';
        var f = filtros(); if (!f) return;
        ['q', 'vinc', 'etiqueta', 'agente', 'desde', 'hasta', 'orden', 'dir'].forEach(function (n) {
            var el = f.elements[n]; if (!el || el.value === '') return;
            var h = document.createElement('input'); h.type = 'hidden'; h.name = n; h.value = el.value; cont.appendChild(h);
        });
    }

    /* ── Selección y acciones masivas ── */
    function seleccion() { return Array.prototype.map.call(document.querySelectorAll('.wa-chk:checked'), function (c) { return c.value; }); }
    function pintarBarra() {
        var bar = $('wa-bulk-bar'); if (!bar) return;
        var n = seleccion().length;
        bar.style.display = n > 0 ? 'flex' : 'none';
        $('wa-bulk-count').textContent = n;
        var all = $('wa-chk-all'); if (all) { var tot = document.querySelectorAll('.wa-chk').length; all.checked = tot > 0 && n === tot; all.indeterminate = n > 0 && n < tot; }
    }
    on('change', function (ev) {
        if (ev.target.id === 'wa-chk-all') { document.querySelectorAll('.wa-chk').forEach(function (c) { c.checked = ev.target.checked; }); pintarBarra(); }
        else if (ev.target.classList && ev.target.classList.contains('wa-chk')) { pintarBarra(); }
    });
    function accionMasiva(op) {
        var ids = seleccion();
        if (op === 'clear') { document.querySelectorAll('.wa-chk, #wa-chk-all').forEach(function (c) { c.checked = false; }); pintarBarra(); return; }
        if (!ids.length) { waToast('Selecciona al menos un contacto.', false); return; }
        var url = 'router.php?view=wa_contactos&action=contacto_bulk';
        if (op === 'export') {
            var cont = $('wa-export-sel-ids'); cont.innerHTML = '';
            ids.forEach(function (id) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'ids[]'; h.value = id; cont.appendChild(h); });
            $('wa-form-export-sel').submit(); return;
        }
        if (op === 'etiqueta') {
            var e = $('wa-bulk-etiqueta').value; if (!e) { waToast('Elige la etiqueta a añadir.', false); return; }
            waPost(url, { op: 'etiqueta', etiqueta_id: e, ids: ids }).then(fin); return;
        }
        if (op === 'agente') {
            var a = $('wa-bulk-agente').value; if (a === '') { waToast('Elige el agente habitual.', false); return; }
            waPost(url, { op: 'agente', agente_id: a, ids: ids }).then(fin); return;
        }
        if (op === 'no_contactar') {
            waConfirm('¿Marcar ' + ids.length + ' contacto(s) como «No contactar»? No se podrán iniciar chats nuevos con ellos.', { tone: 'danger', okLabel: 'Sí, marcar' }).then(function (ok) {
                if (!ok) return;
                waPost(url, { op: 'no_contactar', valor: 1, ids: ids }).then(fin);
            });
        }
    }
    function fin(r) { if (r && r.ok) { waToast(r.mensaje || 'Hecho'); refrescar(); } else { waToast((r && r.error) || 'Error', false); } }

    // Tras cada swap de la región: iconos y barra de selección limpia.
    on('htmx:afterSwap', function (ev) { if (ev.target && ev.target.id === 'wa-contactos-region') { pintarBarra(); if (window.waIcons) waIcons(); } });
    // Modal cerrado cuando una acción del shell recarga la vista.
    on('wa:done', function () { cerrar(); });
    on('htmx:beforeSwap', function (ev) { if (abierto && ev.target && ev.target.id === 'main-content') { cerrar(); } });
})();
</script>

<?php wa_shell_close(); ?>
