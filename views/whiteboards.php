<?php
/**
 * Core Whiteboards - ideas colaborativas (portable offline)
 */

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

$modo_param = strtolower(trim((string) ($_GET['modo'] ?? '')));
// MD4-300: Pizarras deja de tener una vista de dashboard dedicada. Su vista
// operativa es la lista, de modo que `modo=dashboard`, un `modo` vacío o
// cualquier otro valor son aliases compatibles que aterrizan aquí sin perder
// el resto de la URL (`search`, `client_id`, `prospect_id`, `sort`, `page` y
// `per_page` se siguen leyendo abajo). `modo=editor` conserva su rama propia:
// es el lienzo de edición, no un dashboard.
$modo = $modo_param === 'editor' ? 'editor' : 'lista';
$editingId = max(0, (int) ($_GET['id'] ?? 0));
$openEditor = $modo === 'editor';
$isWhiteboardsList = !$openEditor && $modo === 'lista';
$currentUserId = (int) ($current_user_id ?? 0);
$whiteboardsSearch = mb_substr(trim((string) ($_GET['search'] ?? '')), 0, 200, 'UTF-8');
$whiteboardsClientFilter = max(0, (int) ($_GET['client_id'] ?? 0));
$whiteboardsProspectFilter = max(0, (int) ($_GET['prospect_id'] ?? 0));
$whiteboardsSortOptions = [
    'updated_desc' => 'Recientes',
    'updated_asc' => 'Antiguos',
    'title_asc' => 'Título A-Z',
    'title_desc' => 'Título Z-A',
];
$whiteboardsSort = strtolower(trim((string) ($_GET['sort'] ?? 'updated_desc')));
if (!array_key_exists($whiteboardsSort, $whiteboardsSortOptions)) {
    $whiteboardsSort = 'updated_desc';
}
$whiteboardsPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($whiteboardsPerPage, [10, 25, 50, 100], true)) {
    $whiteboardsPerPage = 10;
}
$whiteboardsPage = max(1, (int) ($_GET['page'] ?? 1));
$whiteboardsListTotal = 0;

$clients = [];
$prospects = [];
$users = [];
$usersById = [];
$whiteboards = [];
$participantsByBoard = [];
$canEditBoard = [];
$editing = ['id' => 0, 'title' => '', 'scene_json' => ''];
$hasParticipantsTable = false;
$hasPublicLinksTable = false;
$whiteboardColumns = [
    'id' => true,
    'title' => true,
    'client' => true,
    'prospect' => true,
    'team' => true,
    'updated' => true,
    'actions' => true,
];
$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);

try {
    $st = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1000');
    $clients = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {}
try {
    $st = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 1000');
    $prospects = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {}
$whiteboardsClientOptions = [];
foreach ($clients as $client) {
    $clientId = (int) ($client['id'] ?? 0);
    if ($clientId > 0) {
        $whiteboardsClientOptions[(string) $clientId] = (string) ($client['name'] ?? ('Cliente #' . $clientId));
    }
}
$whiteboardsProspectOptions = [];
foreach ($prospects as $prospect) {
    $prospectId = (int) ($prospect['id'] ?? 0);
    if ($prospectId > 0) {
        $whiteboardsProspectOptions[(string) $prospectId] = (string) ($prospect['name'] ?? ('Lead #' . $prospectId));
    }
}
if ($whiteboardsClientFilter > 0 && !array_key_exists((string) $whiteboardsClientFilter, $whiteboardsClientOptions)) {
    $whiteboardsClientFilter = 0;
}
if ($whiteboardsProspectFilter > 0 && !array_key_exists((string) $whiteboardsProspectFilter, $whiteboardsProspectOptions)) {
    $whiteboardsProspectFilter = 0;
}
try {
    $st = $pdo->query('SELECT id, name, email, avatar_style, avatar_seed FROM users WHERE is_active = 1 ORDER BY name ASC LIMIT 2000');
    $users = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($users as $u) {
        $usersById[(int) ($u['id'] ?? 0)] = $u;
    }
} catch (Throwable $e) {
    try {
        $st = $pdo->query('SELECT id, name, email, avatar_style, avatar_seed FROM users ORDER BY name ASC LIMIT 2000');
        $users = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($users as $u) {
            $usersById[(int) ($u['id'] ?? 0)] = $u;
        }
    } catch (Throwable $ignored) {}
}

try {
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stx = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stx->execute([':name' => 'core_whiteboard_public_links']);
            $hasPublicLinksTable = (bool) $stx->fetchColumn();
        } else {
            $stx = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
            $stx->execute([':name' => 'core_whiteboard_public_links']);
            $hasPublicLinksTable = ((int) $stx->fetchColumn()) > 0;
        }
    } catch (Throwable $ignored) {}
    $publicSelect = $hasPublicLinksTable ? ', l.token AS public_token' : ', NULL AS public_token';
    $publicJoin = $hasPublicLinksTable ? ' LEFT JOIN core_whiteboard_public_links l ON l.whiteboard_id = w.id AND l.is_active = 1 ' : '';
    $whiteboardsWhere = [];
    $whiteboardsParams = [];
    if ($isWhiteboardsList && $whiteboardsSearch !== '') {
        $whiteboardsWhere[] = '(
            LOWER(COALESCE(w.title, \'\')) LIKE LOWER(:whiteboards_search_title)
            OR LOWER(COALESCE(c.name, \'\')) LIKE LOWER(:whiteboards_search_client)
            OR LOWER(COALESCE(p.name, \'\')) LIKE LOWER(:whiteboards_search_prospect)
        )';
        $whiteboardsSearchLike = '%' . $whiteboardsSearch . '%';
        $whiteboardsParams[':whiteboards_search_title'] = $whiteboardsSearchLike;
        $whiteboardsParams[':whiteboards_search_client'] = $whiteboardsSearchLike;
        $whiteboardsParams[':whiteboards_search_prospect'] = $whiteboardsSearchLike;
    }
    if ($isWhiteboardsList && $whiteboardsClientFilter > 0) {
        $whiteboardsWhere[] = 'w.client_id = :whiteboards_client_id';
        $whiteboardsParams[':whiteboards_client_id'] = $whiteboardsClientFilter;
    }
    if ($isWhiteboardsList && $whiteboardsProspectFilter > 0) {
        $whiteboardsWhere[] = 'w.prospect_id = :whiteboards_prospect_id';
        $whiteboardsParams[':whiteboards_prospect_id'] = $whiteboardsProspectFilter;
    }
    $whiteboardsWhereSql = $whiteboardsWhere === [] ? '' : ' WHERE ' . implode(' AND ', $whiteboardsWhere);
    $whiteboardsBaseFrom = '
        FROM core_whiteboards w
        LEFT JOIN clients c ON c.id = w.client_id
        LEFT JOIN prospects p ON p.id = w.prospect_id
        LEFT JOIN users u ON u.id = w.updated_by_user_id
        ' . $publicJoin;

    if ($isWhiteboardsList) {
        $countStatement = $pdo->prepare('SELECT COUNT(DISTINCT w.id) ' . $whiteboardsBaseFrom . $whiteboardsWhereSql);
        $countStatement->execute($whiteboardsParams);
        $whiteboardsListTotal = (int) $countStatement->fetchColumn();
        $whiteboardsPages = max(1, (int) ceil($whiteboardsListTotal / $whiteboardsPerPage));
        $whiteboardsPage = min($whiteboardsPage, $whiteboardsPages);
    }

    $whiteboardsOrderSql = match ($whiteboardsSort) {
        'updated_asc' => 'w.updated_at ASC, w.id ASC',
        'title_asc' => 'w.title ASC, w.id ASC',
        'title_desc' => 'w.title DESC, w.id DESC',
        default => 'w.updated_at DESC, w.id DESC',
    };
    $whiteboardsLimitSql = $isWhiteboardsList ? ' LIMIT :whiteboards_limit OFFSET :whiteboards_offset' : ' LIMIT 300';
    $sql = "
        SELECT w.*, c.name AS client_name, p.name AS prospect_name, u.name AS updated_by_name
               {$publicSelect}
        {$whiteboardsBaseFrom}
        {$whiteboardsWhereSql}
        ORDER BY " . ($isWhiteboardsList ? $whiteboardsOrderSql : 'w.updated_at DESC, w.id DESC') . $whiteboardsLimitSql;
    $st = $pdo->prepare($sql);
    foreach ($whiteboardsParams as $parameter => $value) {
        $st->bindValue($parameter, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    if ($isWhiteboardsList) {
        $st->bindValue(':whiteboards_limit', $whiteboardsPerPage, PDO::PARAM_INT);
        $st->bindValue(':whiteboards_offset', ($whiteboardsPage - 1) * $whiteboardsPerPage, PDO::PARAM_INT);
    }
    $st->execute();
    $whiteboards = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {}

$boardIds = array_values(array_filter(array_map(static fn($r) => (int) ($r['id'] ?? 0), $whiteboards), static fn($v) => $v > 0));
if ($boardIds !== []) {
    try {
        $hasParticipantsTable = true;
        $ph = implode(',', array_fill(0, count($boardIds), '?'));
        $pst = $pdo->prepare("SELECT whiteboard_id, user_id, can_edit FROM core_whiteboard_participants WHERE whiteboard_id IN ($ph)");
        $pst->execute($boardIds);
        $rows = $pst->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $wid = (int) ($row['whiteboard_id'] ?? 0);
            if (!isset($participantsByBoard[$wid])) $participantsByBoard[$wid] = [];
            $participantsByBoard[$wid][] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'can_edit' => (int) ($row['can_edit'] ?? 0) === 1,
            ];
        }
    } catch (Throwable $e) {}
}

foreach ($whiteboards as $row) {
    $wid = (int) ($row['id'] ?? 0);
    $ownerId = (int) ($row['created_by_user_id'] ?? 0);
    $updatedById = (int) ($row['updated_by_user_id'] ?? 0);
    $editable = $isAdminGroup || $ownerId === $currentUserId || $updatedById === $currentUserId || $ownerId === 0;
    if ($hasParticipantsTable && !$editable) {
        foreach (($participantsByBoard[$wid] ?? []) as $p) {
            if ((int) ($p['user_id'] ?? 0) === $currentUserId && !empty($p['can_edit'])) {
                $editable = true;
                break;
            }
        }
    }
    $canEditBoard[$wid] = $editable;
}

$whiteboardsTotal = count($whiteboards);
$whiteboardsLinkedClients = 0;
$whiteboardsLinkedProspects = 0;
$whiteboardsLinkedBoth = 0;
$whiteboardsUnlinked = 0;
$whiteboardsPublic = 0;
$whiteboardsEditable = 0;
$whiteboardsCollaborative = 0;
$whiteboardsParticipantsTotal = 0;
$whiteboardsRecentRows = array_slice($whiteboards, 0, 5);
foreach ($whiteboards as $row) {
    $wid = (int) ($row['id'] ?? 0);
    $hasClient = (int) ($row['client_id'] ?? 0) > 0;
    $hasProspect = (int) ($row['prospect_id'] ?? 0) > 0;
    if ($hasClient && $hasProspect) {
        $whiteboardsLinkedBoth++;
    } elseif ($hasClient) {
        $whiteboardsLinkedClients++;
    } elseif ($hasProspect) {
        $whiteboardsLinkedProspects++;
    } else {
        $whiteboardsUnlinked++;
    }
    if (trim((string) ($row['public_token'] ?? '')) !== '') {
        $whiteboardsPublic++;
    }
    if (!empty($canEditBoard[$wid])) {
        $whiteboardsEditable++;
    }
    $participantsCount = count($participantsByBoard[$wid] ?? []);
    $whiteboardsParticipantsTotal += $participantsCount;
    if ($participantsCount > 0) {
        $whiteboardsCollaborative++;
    }
}
$whiteboardsAvgParticipants = $whiteboardsTotal > 0 ? round($whiteboardsParticipantsTotal / $whiteboardsTotal, 1) : 0;

// ---------------------------------------------------------------------------
// MD4-300: mini dashboard de área. El listado sólo admite `client_id` y
// `prospect_id` como filtros reales (`ListFilter` más abajo): ningún bloque
// puede enlazar a un destino filtrado por editable/público/colaborativo, así
// que los cinco bloques navegan a `modo=lista` conservando el contexto de
// búsqueda y vínculo activos, sin filtro propio adicional.
// ---------------------------------------------------------------------------
$whiteboardsMiniContextParams = ['view' => 'whiteboards', 'modo' => 'lista'];
if ($whiteboardsSearch !== '') {
    $whiteboardsMiniContextParams['search'] = $whiteboardsSearch;
}
if ($whiteboardsClientFilter > 0) {
    $whiteboardsMiniContextParams['client_id'] = (string) $whiteboardsClientFilter;
}
if ($whiteboardsProspectFilter > 0) {
    $whiteboardsMiniContextParams['prospect_id'] = (string) $whiteboardsProspectFilter;
}
$whiteboardsMiniContextQuery = http_build_query($whiteboardsMiniContextParams);
$whiteboardsMiniCard = static function (string $id, string $label, string $value, string $tone) use ($whiteboardsMiniContextQuery): array {
    return [
        'id' => $id,
        'label' => $label,
        'value' => $value,
        'tone' => $tone,
        'href' => 'admin.php?' . $whiteboardsMiniContextQuery,
        'hx' => [
            'get' => 'router.php?' . $whiteboardsMiniContextQuery,
            'target' => '#main-content',
            'pushUrl' => 'admin.php?' . $whiteboardsMiniContextQuery,
        ],
    ];
};
$whiteboardsMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'tableros' => ['label' => 'Tableros', 'card' => $whiteboardsMiniCard('tableros', 'Tableros', number_format($whiteboardsTotal, 0, ',', '.'), 'neutral')],
    'editables' => ['label' => 'Editables', 'card' => $whiteboardsMiniCard('editables', 'Editables', number_format($whiteboardsEditable, 0, ',', '.'), 'neutral')],
    'publicos' => ['label' => 'Públicos', 'card' => $whiteboardsMiniCard('publicos', 'Públicos', number_format($whiteboardsPublic, 0, ',', '.'), 'neutral')],
    'colaborativos' => ['label' => 'Colaborativos', 'card' => $whiteboardsMiniCard('colaborativos', 'Colaborativos', number_format($whiteboardsCollaborative, 0, ',', '.'), 'neutral')],
    'media_equipo' => ['label' => 'Media equipo', 'card' => $whiteboardsMiniCard('media_equipo', 'Media equipo', number_format((float) $whiteboardsAvgParticipants, 1, ',', '.'), 'neutral')],
];
$whiteboardsMiniDefaults = ['tableros', 'editables', 'publicos', 'colaborativos'];

if ($openEditor && $editingId > 0) {
    try {
        $st = $pdo->prepare('SELECT id, title, scene_json FROM core_whiteboards WHERE id = :id LIMIT 1');
        $st->execute([':id' => $editingId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (is_array($row)) {
            $editing['id'] = (int) ($row['id'] ?? 0);
            $editing['title'] = (string) ($row['title'] ?? '');
            $editing['scene_json'] = (string) ($row['scene_json'] ?? '');
        }
    } catch (Throwable $e) {}
}
?>

<style>
    .wb-shell { display: flex; flex-direction: column; gap: 16px; }
    .wb-card { background: #fff; border: 1px solid rgba(148,163,184,.12); border-radius: 16px; }
    .wb-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .wb-table th { font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); padding: 14px 16px; text-align: left; }
    .wb-table td { padding: 16px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .wb-row:hover { background: rgba(148,163,184,.06); }
    .wb-actions { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; opacity: 1; transition: opacity .18s ease; }
    .wb-actions form,
    .wb-actions span { display: inline-flex; }
    .wb-btn { border: 1px solid rgba(148,163,184,.22); border-radius: 8px; padding: 8px 12px; font-size: 12px; background: rgba(248,250,252,.95); color: #0f172a; transition: border-color .15s ease, color .15s ease, background .15s ease; }
    .wb-btn:hover { border-color: rgba(59,130,246,.22); color: #2563eb; background: #fff; }
    .wb-icon-btn {
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(148,163,184,.16);
        border-radius: 6px;
        background: rgba(248,250,252,.92);
        color: #64748b;
        transition: color .18s ease, border-color .18s ease, background-color .18s ease, transform .18s ease, opacity .18s ease;
    }
    .wb-icon-btn:hover {
        color: #0f172a;
        border-color: rgba(59,130,246,.22);
        background: #fff;
        transform: translateY(-1px);
    }
    .wb-icon-btn svg {
        width: 16px;
        height: 16px;
        stroke: currentColor;
    }
    .wb-icon-btn-danger:hover {
        color: #b91c1c;
        border-color: rgba(239,68,68,.28);
        background: rgba(254,242,242,.92);
    }
    .wb-btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; }
    .wb-btn-primary:hover { color: #fff; filter: brightness(1.05); }
    @media (min-width: 768px) {
        .wb-actions { opacity: 0; }
        .wb-row:hover .wb-actions,
        .wb-row:focus-within .wb-actions { opacity: 1; }
    }
    /* Solo geometria: el color de la pildora sale de `ui_badge_skin_classes()` en el marcado. */
    .wb-chip { display: inline-flex; align-items: center; border-radius: 999px; padding: 2px 8px; font-size: 10px; letter-spacing: .08em; text-transform: uppercase; }
    .wb-title { font-weight: 600; color: #0f172a; line-height: 1.2; }
    .wb-subtle { color: #64748b; font-size: 12px; }
    .wb-avatars { display: flex; align-items: center; gap: 0; }
    .wb-avatar { width: 26px; height: 26px; border-radius: 999px; border: 2px solid #fff; margin-left: -7px; object-fit: cover; background: #e2e8f0; }
    .wb-avatar:first-child { margin-left: 0; }
    .wb-modal { position: fixed; inset: 0; z-index: 80; display: none; }
    .wb-modal.is-open { display: block; }
    .wb-backdrop { position: absolute; inset: 0; background: rgba(15,23,42,.48); backdrop-filter: blur(6px); }
    .wb-dialog-wrap { position: relative; z-index: 1; width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; padding: 16px; }
    .wb-dialog { width: min(980px, 100%); max-height: calc(100vh - 32px); overflow: auto; background: #fff; border-radius: 12px; border: 1px solid rgba(148,163,184,.3); }
    .wb-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px; }
    .wb-label { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; margin-bottom: 6px; }
    .wb-rich { border: 1px solid rgba(148,163,184,.35); border-radius: 10px; min-height: 180px; padding: 8px; background: #fff; }
    .wb-tagify-user-item { display: flex; align-items: center; gap: 10px; }
    .wb-tagify-user-avatar { width: 24px; height: 24px; border-radius: 999px; border: 1px solid rgba(148,163,184,.25); object-fit: cover; background: #fff; }
    .wb-tagify-user-meta { min-width: 0; display: flex; flex-direction: column; line-height: 1.1; }
    .wb-tagify-user-name { font-size: 12px; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
    .wb-tagify-user-email { font-size: 11px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
    .wb-tagify-user-id { margin-left: auto; font-size: 10px; color: #94a3b8; }
    @media (max-width: 960px) { .wb-grid { grid-template-columns: 1fr; } }
</style>

<div class="wb-shell">
    <?php if ($isWhiteboardsList): ?>
    <?php ob_start(); ?>
        <button type="button" hx-get="router.php?view=whiteboards&modo=editor" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=whiteboards&modo=editor" class="<?php echo ui_button_classes('primary', 'md'); ?>">Nuevo tablero</button>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'whiteboards';
        $moduleHeroTitle = 'Pizarras';
        $moduleHeroDescription = 'Listado operativo de tableros, vínculos CRM, equipo y accesos públicos.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php
        // MD4-300: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="whiteboards"]`, porque el
        // compositor CoreList gobierna su propio interior.
        //
        // `scope` estrena identidad (`whiteboards_mini`) en vez de reutilizar
        // `whiteboards_dashboard`: esa scope guardaba geometria GridStack de
        // cinco widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'whiteboards-mini-dashboard',
            'scope' => 'whiteboards_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Pizarras',
            'catalog' => $whiteboardsMiniCatalog,
            'default_ids' => $whiteboardsMiniDefaults,
            'pdo' => $pdo,
            'user_id' => $currentUserId,
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>
    <?php
        // CRMUI-500 / lote 0: este bloque incluía module_hero.php una segunda
        // vez dentro de la misma rama $isWhiteboardsList, con "Ver dashboard"
        // apuntando a modo=dashboard (retirado por MD4-500) duplicando además
        // "Nuevo tablero". El hero real de esta vista es el primero, más
        // arriba; no queda una segunda cabecera ni la acción muerta.
        $coreListDefinition = new ListDefinition(
            'whiteboards',
            'Pizarras',
            [
                new ListColumn('id', 'ID', static fn(array $row): string => ''),
                new ListColumn('title', 'Título', static fn(array $row): string => '', sortValues: ['asc' => 'title_asc', 'desc' => 'title_desc']),
                new ListColumn('client', 'Cliente', static fn(array $row): string => ''),
                new ListColumn('prospect', 'Lead', static fn(array $row): string => ''),
                new ListColumn('team', 'Equipo', static fn(array $row): string => ''),
                new ListColumn('updated', 'Actualizado', static fn(array $row): string => '', sortValues: ['asc' => 'updated_asc', 'desc' => 'updated_desc']),
                new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
            ],
            [
                new ListFilter('client_id', 'Cliente', 'select', $whiteboardsClientOptions),
                new ListFilter('prospect_id', 'Lead', 'select', $whiteboardsProspectOptions),
            ],
            search: ListSearch::server('search', 'Buscar por título, cliente o lead...', ['title', 'client.name', 'prospect.name'], 350),
            sort: new ListSort($whiteboardsSortOptions, 'updated_desc'),
            pagination: ListPagination::paged([10, 25, 50, 100], 10),
            navigation: new ListNavigation('router.php?view=whiteboards&modo=lista', 'admin.php?view=whiteboards&modo=lista'),
            surface: new ListSurface('whiteboards', 'whiteboards_columns_v1', contractVersion: 'v2')
        );
        $coreListState = new ListState(
            search: $whiteboardsSearch,
            filters: [
                'client_id' => $whiteboardsClientFilter > 0 ? (string) $whiteboardsClientFilter : '',
                'prospect_id' => $whiteboardsProspectFilter > 0 ? (string) $whiteboardsProspectFilter : '',
            ],
            sort: $whiteboardsSort,
            page: $whiteboardsPage,
            perPage: $whiteboardsPerPage
        );
        $coreListResult = new ListResult($whiteboards, $whiteboardsListTotal, 'No hay tableros para los filtros actuales.');
    ?>
    <?php ob_start(); ?>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <label class="block min-w-0">
                <span class="label-mono mb-2 block text-[10px] text-secondary">Cliente</span>
                <select name="client_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Todos los clientes" class="h-10 <?php echo ui_field_classes('select'); ?>">
                    <option value="">Todos los clientes</option>
                <?php foreach ($clients as $clientFilter): ?>
                    <?php $clientFilterId = (int) ($clientFilter['id'] ?? 0); ?>
                    <option value="<?php echo $clientFilterId; ?>" <?php echo $whiteboardsClientFilter === $clientFilterId ? 'selected' : ''; ?>><?php echo s((string) ($clientFilter['name'] ?? '')); ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label class="block min-w-0">
                <span class="label-mono mb-2 block text-[10px] text-secondary">Lead</span>
                <select name="prospect_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Todos los leads" class="h-10 <?php echo ui_field_classes('select'); ?>">
                    <option value="">Todos los leads</option>
                <?php foreach ($prospects as $prospectFilter): ?>
                    <?php $prospectFilterId = (int) ($prospectFilter['id'] ?? 0); ?>
                    <option value="<?php echo $prospectFilterId; ?>" <?php echo $whiteboardsProspectFilter === $prospectFilterId ? 'selected' : ''; ?>><?php echo s((string) ($prospectFilter['name'] ?? '')); ?></option>
                <?php endforeach; ?>
                </select>
            </label>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
    <?php if (isset($whiteboard_action_result) && is_array($whiteboard_action_result)): ?>
        <?php if ((bool) ($whiteboard_action_result['ok'] ?? false)): ?>
            <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 label-mono text-[10px] text-emerald-700">Operación realizada correctamente.</div>
            <?php if (!empty($whiteboard_action_result['share_url'])): ?>
                <div class="rounded-md border border-sky-500/30 bg-sky-500/10 px-4 py-3 text-[11px] text-sky-800 break-all">
                    Enlace público (solo lectura): <a href="<?php echo s((string) $whiteboard_action_result['share_url']); ?>" target="_blank" rel="noopener" class="underline"><?php echo s((string) $whiteboard_action_result['share_url']); ?></a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string) ($whiteboard_action_result['error'] ?? 'Error desconocido.')); ?></div>
        <?php endif; ?>
    <?php endif; ?>
    <?php $coreListFeedbackHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
            <?php foreach ($whiteboards as $row): ?>
                <?php
                $wid = (int) ($row['id'] ?? 0);
                $editable = (bool) ($canEditBoard[$wid] ?? false);
                $people = $participantsByBoard[$wid] ?? [];
                ?>
                <tr class="wb-row group" data-core-list-row="<?php echo $wid; ?>" data-wb-row="1" data-wb-id="<?php echo $wid; ?>">
                    <td data-core-list-column="id"><span data-core-list-cell="identifier">#<?php echo $wid; ?></span></td>
                    <td data-core-list-column="title">
                        <div class="wb-title"><?php echo s((string) ($row['title'] ?? 'Idea sin título')); ?></div>
                    </td>
                    <td data-core-list-column="client" class="text-secondary">
                        <span class="wb-chip <?php echo ui_badge_skin_classes('neutral', 'soft'); ?>"><?php echo s((string) ($row['client_name'] ?? '-')); ?></span>
                    </td>
                    <td data-core-list-column="prospect" class="text-secondary">
                        <span class="wb-chip <?php echo ui_badge_skin_classes('neutral', 'soft'); ?>"><?php echo s((string) ($row['prospect_name'] ?? '-')); ?></span>
                    </td>
                    <td data-core-list-column="team">
                        <div class="wb-avatars">
                            <?php foreach (array_slice($people, 0, 6) as $p): ?>
                                <?php
                                $uid = (int) ($p['user_id'] ?? 0);
                                $u = $usersById[$uid] ?? null;
                                if (!$u) continue;
                                $avatar = user_avatar_choice((string) ($u['avatar_style'] ?? ''), (string) ($u['avatar_seed'] ?? ''), (string) ($u['email'] ?? $u['name'] ?? ('user_' . $uid)));
                                $avatarUrl = user_avatar_url($avatar['style'], $avatar['seed'], 40);
                                ?>
                                <img src="<?php echo s($avatarUrl); ?>" alt="<?php echo s((string) ($u['name'] ?? 'Usuario')); ?>" class="wb-avatar" title="<?php echo s((string) ($u['name'] ?? 'Usuario')); ?>">
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td data-core-list-column="updated"><?php $wbUpdatedTs = strtotime((string) ($row['updated_at'] ?? 'now')); ?><div data-core-list-cell="meta" data-core-list-cell-variant="datetime"><p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $wbUpdatedTs)); ?></p><p data-core-list-cell="secondary"><?php echo s(date('H:i', $wbUpdatedTs)); ?></p></div></td>
                    <td data-core-list-column="actions">
                        <div class="wb-actions">
                            <?php if ($editable): ?>
                                <button type="button" hx-get="router.php?view=whiteboards&modo=editor&id=<?php echo $wid; ?>" hx-target="#main-content" hx-swap="innerHTML" class="wb-icon-btn" title="Abrir tablero" aria-label="Abrir tablero">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M15 3h6v6"></path>
                                        <path d="M10 14 21 3"></path>
                                        <path d="M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5"></path>
                                    </svg>
                                </button>
                            <?php else: ?>
                                <form method="post" action="router.php?view=whiteboards&modo=lista&action=clone" hx-post="router.php?view=whiteboards&modo=lista&action=clone" hx-target="#main-content" hx-swap="innerHTML">
                                    <input type="hidden" name="id" value="<?php echo $wid; ?>">
                                    <button type="submit" class="wb-icon-btn" title="Clonar tablero" aria-label="Clonar tablero">
                                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <rect x="9" y="9" width="13" height="13" rx="2"></rect>
                                            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                        </svg>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <button
                                type="button"
                                data-wb-meta-open="1"
                                data-id="<?php echo $wid; ?>"
                                data-title="<?php echo s((string) ($row['title'] ?? '')); ?>"
                                data-description="<?php echo s((string) ($row['description'] ?? '')); ?>"
                                data-description-json="<?php echo s((string) ($row['description_json'] ?? '')); ?>"
                                data-client-id="<?php echo (int) ($row['client_id'] ?? 0); ?>"
                                data-prospect-id="<?php echo (int) ($row['prospect_id'] ?? 0); ?>"
                                data-participant-ids="<?php echo s(implode(',', array_map(static fn($p) => (string) ((int) ($p['user_id'] ?? 0)), $people))); ?>"
                                class="wb-icon-btn"
                                title="Editar metadatos"
                                aria-label="Editar metadatos"
                            ><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9"></path>
                                    <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"></path>
                                </svg></button>
                            <span data-wb-share-links="<?php echo $wid; ?>">
                            <?php if (!empty($row['public_token'])): ?>
                                <?php
                                $publicUrl = app_path('public_whiteboard.php?t=' . (string) $row['public_token']);
                                $mailSubject = 'Tablero compartido: ' . (string) ($row['title'] ?? 'Idea');
                                $mailBody = "Hola,\n\nTe compartimos este tablero en modo solo lectura:\n" . $publicUrl . "\n\nSaludos.";
                                $mailHref = 'mailto:?subject=' . rawurlencode($mailSubject) . '&body=' . rawurlencode($mailBody);
                                ?>
                                <a href="<?php echo s($publicUrl); ?>" target="_blank" rel="noopener" class="wb-icon-btn" title="Ver enlace público" aria-label="Ver enlace público">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12Z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                </a>
                                <button type="button" class="wb-icon-btn" data-copy-link="<?php echo s($publicUrl); ?>" title="Copiar enlace público" aria-label="Copiar enlace público">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="9" y="9" width="13" height="13" rx="2"></rect>
                                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                    </svg>
                                </button>
                                <a href="<?php echo s($mailHref); ?>" class="wb-icon-btn" title="Enviar por correo" aria-label="Enviar por correo">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2Z"></path>
                                        <path d="m22 6-10 7L2 6"></path>
                                    </svg>
                                </a>
                            <?php endif; ?>
                            </span>
                            <?php if ($editable): ?>
                                <form data-wb-share-create-form="1" method="post" action="router.php?view=whiteboards&modo=lista&action=share_create" hx-post="router.php?view=whiteboards&modo=lista&action=share_create" hx-target="#main-content" hx-swap="innerHTML">
                                    <input type="hidden" name="id" value="<?php echo $wid; ?>">
                                    <button type="submit" class="wb-icon-btn" data-wb-share-create-btn="<?php echo $wid; ?>" title="<?php echo !empty($row['public_token']) ? 'Regenerar enlace público' : 'Crear enlace público'; ?>" aria-label="<?php echo !empty($row['public_token']) ? 'Regenerar enlace público' : 'Crear enlace público'; ?>">
                                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
                                            <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
                                        </svg>
                                    </button>
                                </form>
                                <?php if (!empty($row['public_token'])): ?>
                                    <form data-wb-share-revoke-form="1" method="post" action="router.php?view=whiteboards&modo=lista&action=share_revoke" hx-post="router.php?view=whiteboards&modo=lista&action=share_revoke" hx-target="#main-content" hx-swap="innerHTML">
                                        <input type="hidden" name="id" value="<?php echo $wid; ?>">
                                        <button type="submit" class="wb-icon-btn" title="Revocar enlace público" aria-label="Revocar enlace público">
                                            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="m18 6-12 12"></path>
                                                <path d="m6 6 12 12"></path>
                                            </svg>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($editable): ?>
                            <form data-wb-delete-form="1" method="post" action="router.php?view=whiteboards&modo=lista&action=delete" hx-post="router.php?view=whiteboards&modo=lista&action=delete" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="id" value="<?php echo $wid; ?>">
                                <button type="submit" class="wb-icon-btn wb-icon-btn-danger" title="Eliminar tablero" aria-label="Eliminar tablero">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M3 6h18"></path>
                                        <path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"></path>
                                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path>
                                        <path d="M10 11v6"></path>
                                        <path d="M14 11v6"></path>
                                    </svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
    <?php
        $coreListRowsHtml = trim((string) ob_get_clean());
        $coreListTableClass = 'wb-table min-w-[920px] lg:min-w-0';
        $coreListTableBodyAttributes = ['data-auto-animate' => '1'];
        include __DIR__ . '/partials/core_list_complete.php';
    ?>
    <?php endif; ?>
</div>

<?php if ($isWhiteboardsList): ?>
<div id="wb-meta-modal" class="wb-modal">
    <div id="wb-meta-backdrop" class="wb-backdrop"></div>
    <div class="wb-dialog-wrap items-end sm:items-center p-0 sm:p-4">
        <div class="wb-dialog w-full max-w-none sm:max-w-4xl h-[100dvh] sm:h-auto rounded-none sm:rounded-lg overflow-hidden">
            <form id="wb-meta-form" method="post" action="router.php?view=whiteboards&modo=lista&action=update_meta"
                  hx-post="router.php?view=whiteboards&modo=lista&action=update_meta"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  class="p-4 space-y-3 h-[100dvh] sm:h-auto overflow-auto">
                <div class="flex items-center justify-between border-b border-secondary/15 pb-3">
                    <h3 class="font-display font-bold text-primary uppercase">Metadatos del tablero</h3>
                    <button id="wb-meta-close" type="button" class="w-10 h-10 rounded border border-secondary/20">×</button>
                </div>
                <input id="wb-meta-id" type="hidden" name="id" value="">
                <input id="wb-meta-description-json" type="hidden" name="description_json" value="">
                <div class="wb-grid">
                    <label>
                        <span class="wb-label">Título</span>
                        <input id="wb-meta-title" type="text" name="title" class="<?php echo ui_field_classes('text'); ?>" required>
                    </label>
                    <label>
                        <span class="wb-label">Cliente</span>
                        <select id="wb-meta-client" name="client_id" data-core-select data-core-select-placeholder="Cliente" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="0">Sin cliente</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo (int) ($c['id'] ?? 0); ?>"><?php echo s((string) ($c['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="wb-grid">
                    <label>
                        <span class="wb-label">Lead</span>
                        <select id="wb-meta-prospect" name="prospect_id" data-core-select data-core-select-placeholder="Lead" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="0">Sin lead</option>
                            <?php foreach ($prospects as $p): ?>
                                <option value="<?php echo (int) ($p['id'] ?? 0); ?>"><?php echo s((string) ($p['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="wb-label">Permisos de edición (equipo)</span>
                        <input id="wb-meta-participants-search" type="text" class="<?php echo ui_field_classes('text'); ?>" placeholder="Buscar y añadir usuarios con acceso de edición...">
                        <select id="wb-meta-participants" name="participant_ids[]" multiple class="hidden">
                            <?php foreach ($users as $u): ?>
                                <?php $uLabel = trim((string) (($u['name'] ?? '') !== '' ? $u['name'] : (($u['email'] ?? '') !== '' ? $u['email'] : ('Usuario #' . (int) ($u['id'] ?? 0))))); ?>
                                <?php
                                $avatar = user_avatar_choice((string) ($u['avatar_style'] ?? ''), (string) ($u['avatar_seed'] ?? ''), (string) ($u['email'] ?? $uLabel));
                                $avatarUrl = user_avatar_url($avatar['style'], $avatar['seed'], 40);
                                ?>
                                <option value="<?php echo (int) ($u['id'] ?? 0); ?>" data-avatar="<?php echo s($avatarUrl); ?>" data-email="<?php echo s((string) ($u['email'] ?? '')); ?>"><?php echo s($uLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-[11px] text-slate-500 mt-1">Solo los usuarios seleccionados (y el creador) podrán editar.</p>
                    </label>
                </div>
                <div>
                    <span class="wb-label">Descripción</span>
                    <div id="wb-meta-description-editor" class="wb-rich"></div>
                    <textarea id="wb-meta-description" name="description" class="hidden"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button id="wb-meta-cancel" type="button" class="wb-btn">Cancelar</button>
                    <button type="submit" class="wb-btn wb-btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($openEditor): ?>
<link rel="stylesheet" href="<?php echo s(app_path('assets/js/whiteboards-excalidraw.bundle.css?v=8')); ?>">
<div id="wb-editor-shell" class="fixed inset-0 z-[80] bg-surface">
    <div id="wb-excal-root" class="w-full h-full"></div>
</div>
<?php endif; ?>

<script>
(function () {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreSelect.mount(document));
    }
    const listSurface = document.getElementById('whiteboards-surface');
    const editorShell = document.getElementById('wb-editor-shell');
    if (!listSurface && !editorShell) return;

    document.body.classList.remove('crm-overlay-active');
    const metaModal = document.getElementById('wb-meta-modal');
    const participantsSelect = document.getElementById('wb-meta-participants');
    const participantsSearch = document.getElementById('wb-meta-participants-search');
    const descHtml = document.getElementById('wb-meta-description');
    const descJson = document.getElementById('wb-meta-description-json');
    let participantsTagify = null;
    let descEditor = null;
    const esc = (v) => String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const syncTagifyToSelect = () => {
        if (!participantsTagify || !participantsSelect) return;
        const selected = (participantsTagify.value || []).map((x) => String(x && x.value ? x.value : '').trim()).filter(Boolean);
        Array.from(participantsSelect.options).forEach((opt) => { opt.selected = selected.includes(String(opt.value)); });
    };
    const syncSelectToTagify = () => {
        if (!participantsTagify || !participantsSelect) return;
        const values = Array.from(participantsSelect.selectedOptions).map((opt) => ({ value: String(opt.value), name: String(opt.textContent || '') }));
        participantsTagify.removeAllTags();
        if (values.length > 0) participantsTagify.addTags(values);
    };

    const initMetaEnhancers = async () => {
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function' && metaModal) {
            window.requestAnimationFrame(() => window.CoreSelect.mount(metaModal));
        }
        if (!participantsTagify && window.CoreTagify && participantsSearch && participantsSelect) {
            const whitelist = Array.from(participantsSelect.options).map((opt) => ({
                value: String(opt.value),
                name: String(opt.textContent || ''),
                email: String(opt.dataset.email || ''),
                avatar: String(opt.dataset.avatar || ''),
                searchBy: (String(opt.textContent || '') + ' ' + String(opt.dataset.email || '')).trim(),
            }));
            participantsTagify = window.CoreTagify.initInput(participantsSearch, { maxTags: 80, whitelist: whitelist, tagTextProp: 'name', dropdownEnabled: 1 });
            if (participantsTagify) {
                participantsTagify.settings.enforceWhitelist = true;
                participantsTagify.settings.templates = Object.assign({}, participantsTagify.settings.templates || {}, {
                    tag: function(tagData) {
                        const value = esc(String(tagData && tagData.value ? tagData.value : ''));
                        const name = esc(String(tagData && (tagData.name || tagData.value) ? (tagData.name || tagData.value) : ''));
                        return `<tag title="${name}" contenteditable="false" spellcheck="false" tabindex="-1" class="tagify__tag" value="${value}">
                            <x title="Quitar" class="tagify__tag__removeBtn" role="button" aria-label="Quitar tag"></x>
                            <div><span class="tagify__tag-text">${name}</span></div>
                        </tag>`;
                    },
                    dropdownItem: function(tagData) {
                        const value = esc(String(tagData && tagData.value ? tagData.value : ''));
                        const name = esc(String(tagData && (tagData.name || tagData.value) ? (tagData.name || tagData.value) : ''));
                        const email = esc(String(tagData && tagData.email ? tagData.email : ''));
                        const avatar = esc(String(tagData && tagData.avatar ? tagData.avatar : ''));
                        return `<div class="tagify__dropdown__item wb-tagify-user-item" tabindex="0" role="option" value="${value}">
                            <img src="${avatar}" alt="" class="wb-tagify-user-avatar">
                            <div class="wb-tagify-user-meta">
                                <div class="wb-tagify-user-name">${name}</div>
                                ${email ? `<div class="wb-tagify-user-email">${email}</div>` : ''}
                            </div>
                            <span class="wb-tagify-user-id">#${value}</span>
                        </div>`;
                    }
                });
                participantsTagify.on('change', syncTagifyToSelect);
                participantsSearch.addEventListener('focus', () => participantsTagify.dropdown.show(''));
                participantsSearch.addEventListener('input', () => participantsTagify.dropdown.show(participantsSearch.value || ''));
            }
        }
        if (!descEditor && window.CoreRichEditor) {
            descEditor = await window.CoreRichEditor.createEditor({
                holder: 'wb-meta-description-editor',
                initialHtml: descHtml ? descHtml.value : '',
                initialJson: descJson ? descJson.value : '',
                autofocus: false
            });
        }
    };

    const openMeta = async (btn) => {
        if (!metaModal) return;
        document.getElementById('wb-meta-id').value = String(btn.dataset.id || '');
        document.getElementById('wb-meta-title').value = String(btn.dataset.title || '');
        if (descHtml) descHtml.value = String(btn.dataset.description || '');
        if (descJson) descJson.value = String(btn.dataset.descriptionJson || '');
        document.getElementById('wb-meta-client').value = String(btn.dataset.clientId || '0');
        document.getElementById('wb-meta-prospect').value = String(btn.dataset.prospectId || '0');

        if (participantsSelect) {
            const ids = String(btn.dataset.participantIds || '').split(',').map((x) => x.trim()).filter(Boolean);
            Array.from(participantsSelect.options).forEach((opt) => { opt.selected = ids.includes(String(opt.value)); });
        }
        await initMetaEnhancers();
        syncSelectToTagify();

        metaModal.classList.add('is-open');
        document.body.classList.add('crm-overlay-active');
    };
    const closeMeta = () => {
        if (!metaModal) return;
        metaModal.classList.remove('is-open');
        document.body.classList.remove('crm-overlay-active');
    };

    document.querySelectorAll('[data-wb-meta-open="1"]').forEach((btn) => btn.addEventListener('click', () => openMeta(btn)));
    document.getElementById('wb-meta-close')?.addEventListener('click', closeMeta);
    document.getElementById('wb-meta-cancel')?.addEventListener('click', closeMeta);
    document.getElementById('wb-meta-form')?.addEventListener('submit', async () => {
        syncTagifyToSelect();
        if (window.CoreRichEditor && descEditor && descHtml && descJson) {
            await window.CoreRichEditor.syncHidden(descEditor, descHtml, descJson);
        }
    });
    document.querySelectorAll('[data-copy-link]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = String(btn.getAttribute('data-copy-link') || '').trim();
            if (!url) return;
            try {
                await navigator.clipboard.writeText(url);
                const prev = btn.textContent;
                btn.textContent = 'Copiado';
                setTimeout(() => { btn.textContent = prev || 'Copiar enlace'; }, 1200);
            } catch (_) {
                window.prompt('Copia este enlace:', url);
            }
        });
    });

    const postWbAction = async (form) => {
        const actionRaw = String(form.getAttribute('hx-post') || form.getAttribute('action') || '').trim();
        if (!actionRaw) throw new Error('Acción no disponible.');
        const actionUrl = actionRaw.includes('?') ? (actionRaw + '&ajax=1') : (actionRaw + '?ajax=1');
        const rsp = await fetch(actionUrl, {
            method: 'POST',
            headers: {
                'HX-Request': 'true',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new FormData(form),
            credentials: 'same-origin'
        });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida.' }));
        if (!rsp.ok || !data || data.ok !== true) {
            throw new Error(String((data && data.error) || ('HTTP ' + rsp.status)));
        }
        return data;
    };

    const buildMailHref = (title, publicUrl) => {
        const subject = 'Tablero compartido: ' + String(title || 'Idea');
        const body = 'Hola,\n\nTe compartimos este tablero en modo solo lectura:\n' + String(publicUrl || '') + '\n\nSaludos.';
        return 'mailto:?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body);
    };

    const wireCopyButton = (btn) => {
        if (!(btn instanceof HTMLElement) || btn.dataset.copyBound === '1') return;
        btn.dataset.copyBound = '1';
        btn.addEventListener('click', async () => {
            const url = String(btn.getAttribute('data-copy-link') || '').trim();
            if (!url) return;
            try {
                await navigator.clipboard.writeText(url);
                const prevTitle = String(btn.getAttribute('title') || 'Copiar enlace público');
                const prevLabel = String(btn.getAttribute('aria-label') || prevTitle);
                btn.setAttribute('title', 'Enlace copiado');
                btn.setAttribute('aria-label', 'Enlace copiado');
                setTimeout(() => {
                    btn.setAttribute('title', prevTitle);
                    btn.setAttribute('aria-label', prevLabel);
                }, 1200);
            } catch (_) {
                window.prompt('Copia este enlace:', url);
            }
        });
    };

    const whiteboardActionIcons = {
        view: '<svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>',
        copy: '<svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>',
        mail: '<svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2Z"></path><path d="m22 6-10 7L2 6"></path></svg>',
        link: '<svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>',
        revoke: '<svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-12 12"></path><path d="m6 6 12 12"></path></svg>',
    };

    const updateShareUi = (row, publicUrlOrNull) => {
        if (!(row instanceof HTMLElement)) return;
        const boardId = String(row.getAttribute('data-wb-id') || '').trim();
        const title = String(row.getAttribute('data-wb-title') || 'Idea');
        const shareLinksWrap = row.querySelector('[data-wb-share-links]');
        if (!(shareLinksWrap instanceof HTMLElement)) return;
        const actionsWrap = row.querySelector('.wb-actions');
        const createBtn = row.querySelector('[data-wb-share-create-btn]');
        const hasUrl = typeof publicUrlOrNull === 'string' && publicUrlOrNull.trim() !== '';
        if (createBtn instanceof HTMLElement) {
            const createLabel = hasUrl ? 'Regenerar enlace público' : 'Crear enlace público';
            createBtn.setAttribute('title', createLabel);
            createBtn.setAttribute('aria-label', createLabel);
        }
        shareLinksWrap.innerHTML = '';
        if (hasUrl) {
            const publicUrl = String(publicUrlOrNull).trim();
            const view = document.createElement('a');
            view.href = publicUrl;
            view.target = '_blank';
            view.rel = 'noopener';
            view.className = 'wb-icon-btn';
            view.title = 'Ver enlace público';
            view.setAttribute('aria-label', 'Ver enlace público');
            view.innerHTML = whiteboardActionIcons.view;

            const copy = document.createElement('button');
            copy.type = 'button';
            copy.className = 'wb-icon-btn';
            copy.setAttribute('data-copy-link', publicUrl);
            copy.setAttribute('title', 'Copiar enlace público');
            copy.setAttribute('aria-label', 'Copiar enlace público');
            copy.innerHTML = whiteboardActionIcons.copy;
            wireCopyButton(copy);

            const mail = document.createElement('a');
            mail.href = buildMailHref(title, publicUrl);
            mail.className = 'wb-icon-btn';
            mail.title = 'Enviar por correo';
            mail.setAttribute('aria-label', 'Enviar por correo');
            mail.innerHTML = whiteboardActionIcons.mail;

            shareLinksWrap.appendChild(view);
            shareLinksWrap.appendChild(copy);
            shareLinksWrap.appendChild(mail);

            if (actionsWrap && !row.querySelector('[data-wb-share-revoke-form="1"]')) {
                const revokeForm = document.createElement('form');
                revokeForm.setAttribute('data-wb-share-revoke-form', '1');
                revokeForm.method = 'post';
                revokeForm.action = 'router.php?view=whiteboards&modo=lista&action=share_revoke';
                revokeForm.setAttribute('hx-post', 'router.php?view=whiteboards&modo=lista&action=share_revoke');
                revokeForm.setAttribute('hx-target', '#main-content');
                revokeForm.setAttribute('hx-swap', 'innerHTML');
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'id';
                hidden.value = boardId;
                const button = document.createElement('button');
                button.type = 'submit';
                button.className = 'wb-icon-btn';
                button.setAttribute('title', 'Revocar enlace público');
                button.setAttribute('aria-label', 'Revocar enlace público');
                button.innerHTML = whiteboardActionIcons.revoke;
                revokeForm.appendChild(hidden);
                revokeForm.appendChild(button);
                actionsWrap.insertBefore(revokeForm, row.querySelector('[data-wb-delete-form="1"]'));
            }
        } else {
            const revoke = row.querySelector('[data-wb-share-revoke-form="1"]');
            if (revoke) revoke.remove();
        }
    };

    const previousWhiteboardDeleteSubmitHandler = window.__crmWhiteboardDeleteSubmitHandler;
    if (typeof previousWhiteboardDeleteSubmitHandler === 'function') {
        document.removeEventListener('submit', previousWhiteboardDeleteSubmitHandler, true);
    }
    const whiteboardDeleteSubmitHandler = async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!form.matches('[data-wb-delete-form="1"]')) return;
        event.preventDefault();
        const row = form.closest('[data-wb-row="1"]');
        const ok = window.confirm('¿Eliminar este tablero?');
        if (!ok) return;
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = true;
            try {
            await postWbAction(form);
            if (row instanceof HTMLElement) {
                row.remove();
            } else if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent('router.php?view=whiteboards', 'admin.php?view=whiteboards');
            } else if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=whiteboards', { target: '#main-content', swap: 'innerHTML' });
            }
        } catch (_) {
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent('router.php?view=whiteboards', 'admin.php?view=whiteboards');
            } else if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=whiteboards', { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.reload();
            }
        } finally {
            if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = false;
        }
    };
    window.__crmWhiteboardDeleteSubmitHandler = whiteboardDeleteSubmitHandler;
    document.addEventListener('submit', whiteboardDeleteSubmitHandler, true);

    const previousWhiteboardShareSubmitHandler = window.__crmWhiteboardShareSubmitHandler;
    if (typeof previousWhiteboardShareSubmitHandler === 'function') {
        document.removeEventListener('submit', previousWhiteboardShareSubmitHandler, true);
    }
    const whiteboardShareSubmitHandler = async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const isCreate = form.matches('[data-wb-share-create-form="1"]');
        const isRevoke = form.matches('[data-wb-share-revoke-form="1"]');
        if (!isCreate && !isRevoke) return;
        event.preventDefault();
        if (isRevoke && !window.confirm('¿Revocar enlace público?')) return;
        const row = form.closest('[data-wb-row="1"]');
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = true;
        try {
            const data = await postWbAction(form);
            if (row instanceof HTMLElement) {
                updateShareUi(row, isCreate ? String(data.share_url || '') : '');
            } else if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent('router.php?view=whiteboards', 'admin.php?view=whiteboards');
            } else if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=whiteboards', { target: '#main-content', swap: 'innerHTML' });
            }
        } catch (err) {
            const msg = err && err.message ? err.message : 'No se pudo actualizar el enlace público.';
            alert(msg);
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent('router.php?view=whiteboards', 'admin.php?view=whiteboards');
            } else if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=whiteboards', { target: '#main-content', swap: 'innerHTML' });
            }
        } finally {
            if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = false;
        }
    };
    window.__crmWhiteboardShareSubmitHandler = whiteboardShareSubmitHandler;
    document.addEventListener('submit', whiteboardShareSubmitHandler, true);

    if (!editorShell) return;
    document.body.classList.add('crm-overlay-active');
    const excalRoot = document.getElementById('wb-excal-root');
    let currentBoardId = <?php echo (int) ($editing['id'] ?? 0); ?>;
    const initialTitle = <?php echo json_encode((string) ($editing['title'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const initialRaw = <?php echo json_encode((string) ($editing['scene_json'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    let initialScene = null;
    try {
        const parsed = JSON.parse(String(initialRaw || '').trim() || 'null');
        if (parsed && typeof parsed === 'object' && Array.isArray(parsed.elements)) {
            initialScene = parsed;
        }
    } catch (_) {}
    const goList = () => {
        document.body.classList.remove('crm-overlay-active');
        if (typeof window.crmReloadMainContent === 'function') {
            window.crmReloadMainContent('router.php?view=whiteboards', 'admin.php?view=whiteboards');
        } else if (window.htmx) {
            window.htmx.ajax('GET', 'router.php?view=whiteboards', '#main-content');
        } else {
            window.location.href = 'admin.php?view=whiteboards';
        }
    };
    const loadScriptOnce = (src) => new Promise((resolve, reject) => {
        const exists = document.querySelector('script[data-wb-src="' + src + '"]');
        if (exists) {
            if (exists.dataset.loaded === '1') return resolve();
            exists.addEventListener('load', () => resolve(), { once: true });
            exists.addEventListener('error', () => reject(new Error('Asset no disponible')), { once: true });
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.dataset.wbSrc = src;
        s.addEventListener('load', () => { s.dataset.loaded = '1'; resolve(); }, { once: true });
        s.addEventListener('error', () => reject(new Error('Asset no disponible')), { once: true });
        document.head.appendChild(s);
    });
    (async () => {
        window.EXCALIDRAW_ASSET_PATH = [
            '<?php echo s(app_path('assets/js/')); ?>',
            '<?php echo s(app_path('assets/vendor/excalidraw/dist/prod/')); ?>'
        ];
        try {
            const libsRsp = await fetch('router.php?view=whiteboards&action=libraries&ajax=1', {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const libsData = await libsRsp.json().catch(() => ({ ok: false }));
            window.__WB_LIBRARIES__ = (libsRsp.ok && libsData && libsData.ok && Array.isArray(libsData.libraries))
                ? libsData.libraries
                : [];
        } catch (_) {
            window.__WB_LIBRARIES__ = [];
        }
        try {
            await loadScriptOnce('<?php echo s(app_path('assets/js/whiteboards-excalidraw.bundle.js?v=8')); ?>');
        } catch (_) {
            window.alert('No se pudo cargar Excalidraw local.');
            goList();
            return;
        }
        if (!window.WhiteboardsExcalidraw || typeof window.WhiteboardsExcalidraw.mount !== 'function') {
            window.alert('Bundle Excalidraw no disponible.');
            goList();
            return;
        }
        window.WhiteboardsExcalidraw.mount(excalRoot, {
            initialScene,
            initialTitle,
            initialBoardId: currentBoardId,
            onExit: goList,
            onSave: async ({ id, title, scene }, opts = {}) => {
                const payload = new URLSearchParams();
                payload.set('id', String(id || currentBoardId || 0));
                payload.set('title', String(title || '').trim());
                payload.set('scene_json', JSON.stringify(scene || {}));
                const rsp = await fetch('router.php?view=whiteboards&action=save&ajax=1', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                    body: payload.toString()
                });
                const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
                if (!rsp.ok || !data.ok) {
                    window.alert(data.error || 'No se pudo guardar');
                    throw new Error(data.error || 'No se pudo guardar');
                    return;
                }
                const nextId = Number(data && data.id ? data.id : 0);
                if (nextId > 0) currentBoardId = nextId;
                if (!opts || opts.silent !== true) {
                    goList();
                }
                return data;
            }
        });
    })();
})();
</script>
