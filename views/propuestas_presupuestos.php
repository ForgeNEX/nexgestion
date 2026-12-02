<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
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

$groupId = isset($current_group_id) ? (int) $current_group_id : 0;
$canView = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.ver', $current_group_id);
$canCreate = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id);
$canEdit = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id);
$canDelete = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.eliminar', $current_group_id);
$openCreateParamRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreateProposal = $openCreateParamRaw === 'proposal' && ($canCreate || $canEdit);
$openCreateBudget = $openCreateParamRaw === 'budget' && ($canCreate || $canEdit);
if (!function_exists('pp_view_column_exists')) {
    function pp_view_column_exists(PDO $pdo, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) return $cache[$key];
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $pdo->query('PRAGMA table_info(' . preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ')');
                $cache[$key] = false;
                foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                    if ((string) ($row['name'] ?? '') === $column) {
                        $cache[$key] = true;
                        break;
                    }
                }
            } else {
                $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
                $cache[$key] = $stmt && $stmt->fetch(PDO::FETCH_ASSOC) ? true : false;
            }
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        return $cache[$key];
    }
}

if (!function_exists('pp_view_table_exists')) {
    function pp_view_table_exists(PDO $pdo, string $table): bool
    {
        static $cache = [];
        if (array_key_exists($table, $cache)) return $cache[$table];
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                $cache[$table] = (bool) $stmt->fetchColumn();
            } else {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $stmt->execute([':name' => $table]);
                $cache[$table] = ((int) $stmt->fetchColumn()) > 0;
            }
        } catch (Throwable $e) {
            $cache[$table] = false;
        }
        return $cache[$table];
    }
}

if (!$canView): ?>
    <div class="bg-red-500/10 border border-red-500/20 text-red-600 rounded-xl p-6 font-semibold">No tienes permisos para ver Propuestas y presupuestos.</div>
<?php return; endif;

$renderGestionTabs = static function (string $active): void {
    $entries = [
        'resumen' => 'Propuestas y presupuestos',
        'facturacion' => 'Facturación',
        'gastos' => 'Gastos',
    ];
    ?>
    <div class="mb-6 rounded-[1.5rem] border border-secondary/10 bg-surface/90 p-3 shadow-[0_20px_50px_-35px_rgba(15,23,42,0.28)]">
        <?php
        /*
         * LA PISTA LA PINTA EL CONTENEDOR. La tarjeta de arriba es `bg-surface/90`
         * -blanca-, y `segment` marca lo seleccionado pintandolo de blanco: medido,
         * activa y pista quedaban en el MISMO color y solo las separaba una sombra
         * de 1px. La fila de pestanas pasa a ser una pista hundida de verdad. El
         * criterio esta en `assets/css/src/app.css`, junto a `.ui-selectable--tab`.
         */
        ?>
        <div class="ui-selectable-track flex min-w-max items-center gap-1 overflow-x-auto rounded-full p-1">
            <?php foreach ($entries as $sectionKey => $label): ?>
                <?php $isActive = $active === $sectionKey; ?>
                <button
                    type="button"
                    hx-get="router.php?view=gestion&section=<?php echo urlencode($sectionKey); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="admin.php?view=gestion&section=<?php echo urlencode($sectionKey); ?>"
                    <?php echo ui_selected_attribute($isActive, 'current'); ?>
                    class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs font-semibold tracking-[0.18em] uppercase transition-all"
                >
                    <?php echo s($label); ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
};

$clients = [];
$prospects = [];
$proposals = [];
$budgets = [];
$proposalItemsById = [];
$budgetItemsById = [];
$budgetThreadCountsById = [];
$hasUserAvatarStyle = pp_view_column_exists($pdo, 'users', 'avatar_style');
$hasUserAvatarSeed = pp_view_column_exists($pdo, 'users', 'avatar_seed');
$hasProposalTerms = pp_view_column_exists($pdo, 'core_proposals', 'footer_terms');
$hasBudgetTerms = pp_view_column_exists($pdo, 'core_budgets', 'footer_terms');
$budgetStatusFilterOptions = [
    '' => 'Todos los estados',
    'draft' => 'Borrador',
    'sent' => 'Enviado',
    'accepted' => 'Aprobado',
    'rejected' => 'Rechazado',
    'cancelled' => 'Anulado',
];
$budgetSearch = trim((string) ($_GET['search'] ?? ''));
$budgetStatusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!array_key_exists($budgetStatusFilter, $budgetStatusFilterOptions)) {
    $budgetStatusFilter = '';
}
$budgetSort = strtolower(trim((string) ($_GET['sort'] ?? 'id_desc')));
$budgetSortOptions = [
    'id_desc' => 'Recientes',
    'id_asc' => 'Antiguos',
    'total_desc' => 'Mayor importe',
    'total_asc' => 'Menor importe',
    'date_desc' => 'Fecha descendente',
    'date_asc' => 'Fecha ascendente',
];
if (!array_key_exists($budgetSort, $budgetSortOptions)) {
    $budgetSort = 'id_desc';
}
$budgetPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($budgetPerPage, [10, 25, 50, 100], true)) {
    $budgetPerPage = 25;
}
$budgetPage = max(1, (int) ($_GET['page'] ?? 1));
$budgetTotal = 0;
$defaultDocumentTerms = 'Este presupuesto, al ser aceptado, requiere el abono del 50% antes de comenzar los trabajos y el 50% restante a la finalización. El pago se realizará mediante transferencia bancaria al IBAN indicado por la empresa. La validez de este documento queda sujeta a la fecha indicada y a la disponibilidad de recursos.';
$defaultValidUntil = (new DateTimeImmutable('today'))->modify('+15 days')->format('Y-m-d');
$lineColumnLabels = [
    'concept' => 'Concepto',
    'qty' => 'Cant.',
    'price' => 'Precio',
    'discount' => 'Dto. %',
    'tax' => 'IVA',
    'subtotal' => 'Subtotal',
    'total' => 'Total',
];
$business = [
    'name' => '',
    'legal_name' => '',
    'tax_id' => '',
    'email' => '',
    'phone' => '',
    'website' => '',
    'address' => '',
    'logo_path' => '',
];
try {
    $clientsStmt = null;
    try {
        $clientsStmt = $pdo->prepare('SELECT id, name FROM clients WHERE group_id = :gid ORDER BY name ASC LIMIT 500');
        $clientsStmt->execute([':gid' => $groupId]);
    } catch (Throwable $eClients) {
        $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500');
    }
    $clients = $clientsStmt ? ($clientsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $prospectsStmt = null;
    try {
        $prospectsStmt = $pdo->prepare('SELECT id, name FROM prospects WHERE group_id = :gid ORDER BY name ASC LIMIT 500');
        $prospectsStmt->execute([':gid' => $groupId]);
    } catch (Throwable $eProspects) {
        $prospectsStmt = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 500');
    }
    $prospects = $prospectsStmt ? ($prospectsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $proposalsStmt = $pdo->prepare("
        SELECT p.*,
               c.name AS client_name,
               pr.name AS prospect_name,
               u.name AS owner_name,
               " . ($hasUserAvatarStyle ? "u.avatar_style" : "NULL") . " AS owner_avatar_style,
               " . ($hasUserAvatarSeed ? "u.avatar_seed" : "NULL") . " AS owner_avatar_seed
        FROM core_proposals p
        LEFT JOIN clients c ON c.id = p.client_id
        LEFT JOIN prospects pr ON pr.id = p.prospect_id
        LEFT JOIN users u ON u.id = p.created_by_user_id
        WHERE p.group_id = :gid
        ORDER BY p.id DESC
        LIMIT 200
    ");
    $proposalsStmt->execute([':gid' => $groupId]);
    $proposals = $proposalsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($proposals !== []) {
        $ids = array_values(array_filter(array_map(static fn($r): int => (int) ($r['id'] ?? 0), $proposals)));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $itemsStmt = $pdo->prepare("SELECT * FROM core_proposal_items WHERE proposal_id IN ($ph) ORDER BY proposal_id ASC, sort_order ASC, id ASC");
        $itemsStmt->execute($ids);
        foreach (($itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $item) {
            $pid = (int) ($item['proposal_id'] ?? 0);
            if (!isset($proposalItemsById[$pid])) $proposalItemsById[$pid] = [];
            $proposalItemsById[$pid][] = $item;
        }
    }

    $budgetWhere = ['b.group_id = :gid'];
    $budgetParams = [':gid' => $groupId];
    if ($budgetSearch !== '') {
        $budgetWhere[] = "(
            LOWER(COALESCE(b.title, '')) LIKE :search_title
            OR LOWER(COALESCE(c.name, '')) LIKE :search_client
            OR LOWER(COALESCE(pr.name, '')) LIKE :search_prospect
        )";
        $budgetSearchLike = '%' . mb_strtolower($budgetSearch, 'UTF-8') . '%';
        $budgetParams[':search_title'] = $budgetSearchLike;
        $budgetParams[':search_client'] = $budgetSearchLike;
        $budgetParams[':search_prospect'] = $budgetSearchLike;
    }
    if ($budgetStatusFilter !== '') {
        $budgetWhere[] = 'b.status = :status';
        $budgetParams[':status'] = $budgetStatusFilter;
    }
    $budgetWhereSql = implode(' AND ', $budgetWhere);
    $budgetCountStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM core_budgets b
        LEFT JOIN clients c ON c.id = b.client_id
        LEFT JOIN prospects pr ON pr.id = b.prospect_id
        WHERE $budgetWhereSql
    ");
    $budgetCountStmt->execute($budgetParams);
    $budgetTotal = (int) $budgetCountStmt->fetchColumn();
    $budgetTotalPages = max(1, (int) ceil($budgetTotal / $budgetPerPage));
    if ($budgetPage > $budgetTotalPages) {
        $budgetPage = $budgetTotalPages;
    }
    $budgetOrderSql = [
        'id_desc' => 'b.id DESC',
        'id_asc' => 'b.id ASC',
        'total_desc' => 'b.total DESC, b.id DESC',
        'total_asc' => 'b.total ASC, b.id ASC',
        'date_desc' => "COALESCE(NULLIF(b.created_at, ''), b.valid_until) DESC, b.id DESC",
        'date_asc' => "COALESCE(NULLIF(b.created_at, ''), b.valid_until) ASC, b.id ASC",
    ][$budgetSort];
    $budgetOffset = ($budgetPage - 1) * $budgetPerPage;
    $budgetsStmt = $pdo->prepare("
        SELECT b.*,
               c.name AS client_name,
               pr.name AS prospect_name,
               u.name AS owner_name,
               " . ($hasUserAvatarStyle ? "u.avatar_style" : "NULL") . " AS owner_avatar_style,
               " . ($hasUserAvatarSeed ? "u.avatar_seed" : "NULL") . " AS owner_avatar_seed
        FROM core_budgets b
        LEFT JOIN clients c ON c.id = b.client_id
        LEFT JOIN prospects pr ON pr.id = b.prospect_id
        LEFT JOIN users u ON u.id = b.created_by_user_id
        WHERE $budgetWhereSql
        ORDER BY $budgetOrderSql
        LIMIT $budgetPerPage OFFSET $budgetOffset
    ");
    $budgetsStmt->execute($budgetParams);
    $budgets = $budgetsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($budgets !== []) {
        $ids = array_values(array_filter(array_map(static fn($r): int => (int) ($r['id'] ?? 0), $budgets)));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $itemsStmt = $pdo->prepare("SELECT * FROM core_budget_items WHERE budget_id IN ($ph) ORDER BY budget_id ASC, sort_order ASC, id ASC");
        $itemsStmt->execute($ids);
        foreach (($itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $item) {
            $bid = (int) ($item['budget_id'] ?? 0);
            if (!isset($budgetItemsById[$bid])) $budgetItemsById[$bid] = [];
            $budgetItemsById[$bid][] = $item;
        }
        if (pp_view_table_exists($pdo, 'core_budget_thread_messages')) {
            $threadStmt = $pdo->prepare("SELECT budget_id, COUNT(*) AS total FROM core_budget_thread_messages WHERE budget_id IN ($ph) GROUP BY budget_id");
            $threadStmt->execute($ids);
            foreach (($threadStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $threadRow) {
                $budgetThreadCountsById[(int) ($threadRow['budget_id'] ?? 0)] = (int) ($threadRow['total'] ?? 0);
            }
        }
    }

    $settingKey = 'pp_line_columns_v1_group_' . $groupId;
    $settingStmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :k LIMIT 1');
    $settingStmt->execute([':k' => $settingKey]);
    $rawSetting = (string) ($settingStmt->fetchColumn() ?: '');
    if ($rawSetting !== '') {
        $decodedLabels = json_decode($rawSetting, true);
        if (is_array($decodedLabels)) {
            foreach ($lineColumnLabels as $k => $v) {
                $candidate = trim((string) ($decodedLabels[$k] ?? ''));
                if ($candidate !== '') {
                    $lineColumnLabels[$k] = $candidate;
                }
            }
        }
    }

    $businessKeys = [
        'business_name',
        'business_legal_name',
        'business_tax_id',
        'business_email',
        'business_phone',
        'business_website',
        'business_address',
        'business_logo_path',
    ];
    $quoted = implode(', ', array_map([$pdo, 'quote'], $businessKeys));
    $bsStmt = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ($quoted)");
    foreach (($bsStmt ? $bsStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $k = (string) ($row['key'] ?? '');
        $v = trim((string) ($row['value'] ?? ''));
        if ($k === 'business_name') $business['name'] = $v;
        if ($k === 'business_legal_name') $business['legal_name'] = $v;
        if ($k === 'business_tax_id') $business['tax_id'] = $v;
        if ($k === 'business_email') $business['email'] = $v;
        if ($k === 'business_phone') $business['phone'] = $v;
        if ($k === 'business_website') $business['website'] = $v;
        if ($k === 'business_address') $business['address'] = $v;
        if ($k === 'business_logo_path') $business['logo_path'] = $v;
    }
    $termsKey = 'pp_default_footer_terms_group_' . $groupId;
    $termsStmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :k LIMIT 1');
    $termsStmt->execute([':k' => $termsKey]);
    $storedTerms = trim((string) ($termsStmt->fetchColumn() ?: ''));
    if ($storedTerms !== '') {
        $defaultDocumentTerms = $storedTerms;
    }
} catch (Throwable $e) {
    echo '<div class="bg-red-500/10 border border-red-500/20 text-red-600 rounded-xl p-6 font-semibold">Error DB: ' . s($e->getMessage()) . '</div>';
    return;
}

// ---------------------------------------------------------------------------
// MD4-400: mini dashboard de área. Estos agregados sustituyen al cálculo que
// hacía `views/gestion.php` para su dashboard GridStack retirado
// (`gestion_dashboard` v4): se movieron aquí, a la vista operativa real, en
// vez de duplicarse en los dos ficheros. El dominio conserva cálculo, formato
// y destino; el partial compartido sólo compone slots, editor y persistencia.
// ---------------------------------------------------------------------------
$gestionMiniNormalizeStatus = static function (string $raw): string {
    $status = strtolower(trim($raw));
    if (in_array($status, ['sent', 'enviado', 'enviada'], true)) return 'sent';
    if (in_array($status, ['accepted', 'aprobado', 'aprobada', 'aceptado', 'aceptada'], true)) return 'accepted';
    if (in_array($status, ['rejected', 'rechazado', 'rechazada'], true)) return 'rejected';
    if (in_array($status, ['cancelled', 'anulado', 'anulada', 'cancelado', 'cancelada'], true)) return 'cancelled';
    return 'draft';
};
$proposalStatusCountMap = ['draft' => 0, 'sent' => 0, 'accepted' => 0, 'rejected' => 0, 'cancelled' => 0];
$budgetStatusCountMap = ['draft' => 0, 'sent' => 0, 'accepted' => 0, 'rejected' => 0, 'cancelled' => 0];
$budgetDueSoonCount = 0;
try {
    $proposalStatusStmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM core_proposals WHERE group_id = :gid GROUP BY status');
    $proposalStatusStmt->execute([':gid' => $groupId]);
    foreach (($proposalStatusStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
        $proposalStatusCountMap[$gestionMiniNormalizeStatus((string) ($row['status'] ?? 'draft'))] += (int) ($row['total'] ?? 0);
    }

    $budgetStatusStmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM core_budgets WHERE group_id = :gid GROUP BY status');
    $budgetStatusStmt->execute([':gid' => $groupId]);
    foreach (($budgetStatusStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
        $budgetStatusCountMap[$gestionMiniNormalizeStatus((string) ($row['status'] ?? 'draft'))] += (int) ($row['total'] ?? 0);
    }

    // «Vencimientos compactos»: presupuestos vivos (borrador o enviado) cuya
    // validez vence dentro de los próximos 7 días. `valid_until` se guarda en
    // formato `Y-m-d` (mismo formato que el datepicker del formulario), por lo
    // que la comparación de cadenas ISO es portable entre MySQL y SQLite.
    $budgetDueSoonFrom = (new DateTimeImmutable('today'))->format('Y-m-d');
    $budgetDueSoonTo = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
    $budgetDueSoonStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM core_budgets
        WHERE group_id = :gid
          AND status IN ('draft', 'sent')
          AND COALESCE(valid_until, '') <> ''
          AND valid_until BETWEEN :date_from AND :date_to
    ");
    $budgetDueSoonStmt->execute([':gid' => $groupId, ':date_from' => $budgetDueSoonFrom, ':date_to' => $budgetDueSoonTo]);
    $budgetDueSoonCount = (int) ($budgetDueSoonStmt->fetchColumn() ?: 0);
} catch (Throwable $e) {
    // Esta lectura del mini dashboard no debe impedir el uso operativo de la lista.
}
$proposalCount = array_sum($proposalStatusCountMap);
$budgetCount = array_sum($budgetStatusCountMap);
$proposalSentCount = (int) $proposalStatusCountMap['sent'];
$budgetSentCount = (int) $budgetStatusCountMap['sent'];
$budgetAcceptedCount = (int) $budgetStatusCountMap['accepted'];
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante. Las propuestas no tienen listado propio en
// esta vista (sólo se cuentan) y los presupuestos totales son la página base
// sin filtro, así que esos tres bloques enlazan sin filtro; sólo «Presupuestos
// enviados» y «Presupuestos aceptados» usan el filtro `status` real que ya
// soporta el listado de presupuestos.
$gestionMiniCard = static function (string $id, string $label, int $value, string $tone, array $ownFilter): array {
    $query = http_build_query(array_merge(['view' => 'propuestas_presupuestos'], $ownFilter));

    return [
        'id' => $id,
        'label' => $label,
        'value' => number_format($value, 0, ',', '.'),
        'tone' => $tone,
        'href' => 'admin.php?' . $query,
        'hx' => [
            'get' => 'router.php?' . $query,
            'target' => '#main-content',
            'pushUrl' => 'admin.php?' . $query,
        ],
    ];
};
$gestionMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    // Se conserva "Vencimientos 7 dias": un presupuesto que caduca sin respuesta es
    // una perdida por inaccion, no una categoria. Solo toma tono si hay alguno.
    'propuestas' => ['label' => 'Propuestas', 'card' => $gestionMiniCard('propuestas', 'Propuestas', $proposalCount, 'neutral', [])],
    'presupuestos' => ['label' => 'Presupuestos', 'card' => $gestionMiniCard('presupuestos', 'Presupuestos', $budgetCount, 'neutral', [])],
    'propuestas_enviadas' => ['label' => 'Propuestas enviadas', 'card' => $gestionMiniCard('propuestas_enviadas', 'Propuestas enviadas', $proposalSentCount, 'neutral', [])],
    'presupuestos_enviados' => ['label' => 'Presupuestos enviados', 'card' => $gestionMiniCard('presupuestos_enviados', 'Presupuestos enviados', $budgetSentCount, 'neutral', ['status' => 'sent'])],
    'presupuestos_aceptados' => ['label' => 'Presupuestos aceptados', 'card' => $gestionMiniCard('presupuestos_aceptados', 'Presupuestos aceptados', $budgetAcceptedCount, 'neutral', ['status' => 'accepted'])],
    'vencimientos' => ['label' => 'Vencimientos 7 días', 'card' => $gestionMiniCard('vencimientos', 'Vencimientos 7 días', $budgetDueSoonCount, $budgetDueSoonCount > 0 ? 'attention' : 'neutral', [])],
];
// Cuatro slots iniciales según el inventario del plan: Propuestas, Presupuestos,
// Propuestas enviadas y Presupuestos enviados. Aceptados y Vencimientos 7 días
// quedan como alternativas seleccionables dentro del mismo catálogo de seis.
$gestionMiniDefaults = ['propuestas', 'presupuestos', 'propuestas_enviadas', 'presupuestos_enviados'];

$budgetClientLookupById = [];
$budgetClientLookupByLabel = [];
foreach ($clients as $clientRow) {
    $clientId = (int) ($clientRow['id'] ?? 0);
    $clientName = trim((string) ($clientRow['name'] ?? ''));
    if ($clientId <= 0 || $clientName === '') {
        continue;
    }
    $clientLabel = '#' . $clientId . ' · ' . $clientName;
    $budgetClientLookupById[(string) $clientId] = $clientLabel;
    $budgetClientLookupByLabel[mb_strtolower($clientLabel, 'UTF-8')] = $clientId;
    $budgetClientLookupByLabel[mb_strtolower($clientName, 'UTF-8')] = $clientId;
}

$budgetProspectLookupById = [];
$budgetProspectLookupByLabel = [];
foreach ($prospects as $prospectRow) {
    $prospectId = (int) ($prospectRow['id'] ?? 0);
    $prospectName = trim((string) ($prospectRow['name'] ?? ''));
    if ($prospectId <= 0 || $prospectName === '') {
        continue;
    }
    $prospectLabel = '#' . $prospectId . ' · ' . $prospectName;
    $budgetProspectLookupById[(string) $prospectId] = $prospectLabel;
    $budgetProspectLookupByLabel[mb_strtolower($prospectLabel, 'UTF-8')] = $prospectId;
    $budgetProspectLookupByLabel[mb_strtolower($prospectName, 'UTF-8')] = $prospectId;
}

$coreListDefinition = new ListDefinition(
    'propuestas-presupuestos',
    'Presupuestos',
    [
        new ListColumn('id', 'ID', static fn(array $row): string => '', headerClass: 'w-16', sortValues: ['asc' => 'id_asc', 'desc' => 'id_desc']),
        new ListColumn('title', 'Título', static fn(array $row): string => '', headerClass: 'min-w-[190px]'),
        new ListColumn('creator', 'Creador', static fn(array $row): string => '', visibleByDefault: false),
        new ListColumn('document', 'Documento', static fn(array $row): string => '', visibleByDefault: false),
        new ListColumn('entity', 'Cliente / Prospecto', static fn(array $row): string => '', headerClass: 'min-w-[180px]'),
        new ListColumn('chat', 'Chat', static fn(array $row): string => '', visibleByDefault: false),
        // CRMUI-040: status/date/actions reducidos tras compactar el chip de estado y la
        // celda de fecha (fecha+hora en dos líneas).
        new ListColumn('status', 'Estado', static fn(array $row): string => '', headerClass: 'w-[140px]'),
        new ListColumn('total', 'Total', static fn(array $row): string => '', align: 'right', headerClass: 'w-[120px]', sortValues: ['asc' => 'total_asc', 'desc' => 'total_desc']),
        new ListColumn('date', 'Fecha', static fn(array $row): string => '', headerClass: 'w-[90px]', sortValues: ['asc' => 'date_asc', 'desc' => 'date_desc']),
        new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right', headerClass: 'w-[130px]'),
    ],
    [new ListFilter('status', 'Estado', 'select', $budgetStatusFilterOptions)],
    search: ListSearch::server('search', 'Buscar título, cliente o prospecto...', ['budget.title', 'client.name', 'prospect.name'], 350),
    sort: new ListSort($budgetSortOptions, 'id_desc'),
    pagination: ListPagination::paged([10, 25, 50, 100], 25),
    navigation: new ListNavigation('router.php?view=propuestas_presupuestos', 'admin.php?view=propuestas_presupuestos'),
    surface: new ListSurface('propuestas-presupuestos', 'propuestas-presupuestos-grid-v2', contractVersion: 'v2')
);
$coreListState = new ListState(
    search: $budgetSearch,
    filters: ['status' => $budgetStatusFilter],
    sort: $budgetSort,
    page: $budgetPage,
    perPage: $budgetPerPage
);
$coreListResult = new ListResult($budgets, $budgetTotal, 'No hay presupuestos para los filtros actuales.');
?>

<?php
$ppJsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$documentLabelOptions = ['Presupuesto', 'Propuesta económica', 'Valoración comercial'];
$normalizeDocumentLabel = static function (?string $value) use ($documentLabelOptions): string {
    $candidate = trim((string) $value);
    return in_array($candidate, $documentLabelOptions, true) ? $candidate : 'Presupuesto';
};
$defaultDocumentTermsJson = json_encode($defaultDocumentTerms, $ppJsonFlags);
if (!is_string($defaultDocumentTermsJson)) {
    $defaultDocumentTermsJson = '""';
}
$ownerInitials = static function (?string $name): string {
    $n = trim((string) $name);
    if ($n === '') return '?';
    $parts = preg_split('/\s+/', $n) ?: [];
    $a = mb_substr((string) ($parts[0] ?? ''), 0, 1);
    $b = mb_substr((string) ($parts[1] ?? ''), 0, 1);
    return strtoupper($a . ($b !== '' ? $b : ''));
};
$ownerAvatarUrl = static function (array $row) use ($ownerInitials): string {
    $name = (string) ($row['owner_name'] ?? '');
    if (function_exists('user_avatar_choice') && function_exists('user_avatar_url')) {
        $choice = user_avatar_choice(
            (string) ($row['owner_avatar_style'] ?? ''),
            (string) ($row['owner_avatar_seed'] ?? ''),
            $name !== '' ? $name : 'usuario'
        );
        return (string) user_avatar_url((string) ($choice['style'] ?? ''), (string) ($choice['seed'] ?? ''), 36);
    }
    return '';
};
$currentTaskUserName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? 'Equipo'));
$currentTaskUserEmail = trim((string) ($current_user['email'] ?? $_SESSION['user_email'] ?? ''));
$currentTaskAvatarChoice = function_exists('user_avatar_choice')
    ? user_avatar_choice(
        (string) ($current_user['avatar_style'] ?? ''),
        (string) ($current_user['avatar_seed'] ?? ''),
        $currentTaskUserEmail !== '' ? $currentTaskUserEmail : $currentTaskUserName
    )
    : ['style' => 'initials', 'seed' => ($currentTaskUserEmail !== '' ? $currentTaskUserEmail : $currentTaskUserName)];
$currentBudgetThreadUserAvatarUrl = function_exists('user_avatar_url')
    ? user_avatar_url((string) ($currentTaskAvatarChoice['style'] ?? 'initials'), (string) ($currentTaskAvatarChoice['seed'] ?? ($currentTaskUserEmail !== '' ? $currentTaskUserEmail : $currentTaskUserName)), 40)
    : '';
$budgetThreadMessagesUrl = 'router.php?view=propuestas_presupuestos&action=thread_messages';
$budgetThreadPostUrl = 'router.php?view=propuestas_presupuestos&action=thread_post';
?>
<section class="space-y-6" hx-history="false" x-data="{ createOpen: false, colCfgOpen: false, activeTab: 'budgets', previewOpen: false, preview: null, sendOpen: false, sendEmail: '', sendSubject: '', sendMessage: '' }">
    <style>
        .pp-date-popover-shadow { box-shadow: 0 24px 60px rgba(15, 23, 42, 0.16); }
        .pp-budget-context-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(180px,.58fr); gap:.75rem; }
        .pp-budget-context-grid > label { min-width:0; }
        @media (max-width: 760px) { .pp-budget-context-grid { grid-template-columns:1fr; } }
    </style>
    <?php $renderGestionTabs('resumen'); ?>
    <?php ob_start(); ?>
        <?php if ($canCreate || $canEdit): ?>
            <button type="button" hx-get="router.php?view=gestion&section=resumen&open_create=budget" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=resumen&open_create=budget" class="<?php echo ui_button_classes('primary', 'md'); ?>">+ Nuevo presupuesto</button>
        <?php endif; ?>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = 'Presupuestos';
        $moduleHeroDescription = 'Documento comercial con título visible adaptable al tipo de cliente.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php
        // MD4-400: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="propuestas-presupuestos"]`,
        // porque el compositor CoreList gobierna su propio interior. Scope
        // nuevo (`management_mini`) en vez de reutilizar `gestion_dashboard`
        // (el scope GridStack del dashboard retirado en `views/gestion.php`):
        // esas filas describían la geometría de seis widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'gestion-mini-dashboard',
            'scope' => 'management_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Gestión',
            'catalog' => $gestionMiniCatalog,
            'default_ids' => $gestionMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0)),
            'group_id' => $groupId,
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>
    <?php
        if (!isset($propuestas_action_result) || !is_array($propuestas_action_result)) {
            $propuestas_action_result = [];
            if (isset($_GET['pp_ok'])) {
                $propuestas_action_result['ok'] = ((int) $_GET['pp_ok']) === 1;
            }
            if (isset($_GET['pp_error'])) {
                $propuestas_action_result['error'] = (string) $_GET['pp_error'];
            }
        }
    ?>
    <?php if ($canCreate || $canEdit): ?>
    <div x-show="colCfgOpen" x-transition class="bg-surface border border-secondary/15 rounded-xl p-5">
        <h3 class="headline-md text-primary mb-3">Columnas del editor de líneas</h3>
        <form method="post" action="router.php?view=propuestas_presupuestos&action=save_grid_config"
              hx-post="router.php?view=propuestas_presupuestos&action=save_grid_config"
              hx-target="#main-content"
              hx-swap="innerHTML"
              x-data='{
                labels: {
                  concept: <?php echo json_encode((string) $lineColumnLabels['concept'], $ppJsonFlags); ?>,
                  qty: <?php echo json_encode((string) $lineColumnLabels['qty'], $ppJsonFlags); ?>,
                  price: <?php echo json_encode((string) $lineColumnLabels['price'], $ppJsonFlags); ?>,
                  discount: <?php echo json_encode((string) $lineColumnLabels['discount'], $ppJsonFlags); ?>,
                  tax: <?php echo json_encode((string) $lineColumnLabels['tax'], $ppJsonFlags); ?>,
                  subtotal: <?php echo json_encode((string) $lineColumnLabels['subtotal'], $ppJsonFlags); ?>,
                  total: <?php echo json_encode((string) $lineColumnLabels['total'], $ppJsonFlags); ?>
                },
                toJson(){ return JSON.stringify(this.labels); }
              }'
              @submit="$refs.columnsJson.value = toJson()"
              class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.concept" placeholder="Concepto">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.qty" placeholder="Cantidad">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.price" placeholder="Precio">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.discount" placeholder="Descuento">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.tax" placeholder="Impuesto">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.subtotal" placeholder="Subtotal">
                <input class="<?php echo ui_field_classes('text'); ?>" x-model="labels.total" placeholder="Total">
            </div>
            <input type="hidden" name="columns_json" x-ref="columnsJson">
            <div class="flex gap-2 justify-end">
                <button type="button" class="btn" @click="colCfgOpen=false">Cerrar</button>
                <button type="submit" class="btn btn-primary">Guardar columnas</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
    <?php if (($canCreate || $canEdit) && $openCreateBudget): ?>
        <section data-core-decision-surface="composer" class="min-w-0 space-y-5 rounded-xl border border-secondary/15 bg-surface p-4 md:p-5"
        x-init="$nextTick(() => { window.CoreSelect?.mount($el); window.CoreDatepicker?.mount($el); })"
        x-data='{
            rows:[{concept:"",qty:1,price:0,discount:0,tax:21}],
            optionsOpen:false,
            business: <?php echo json_encode($business, $ppJsonFlags); ?>,
            budgetPreviewClients: <?php echo json_encode(array_column($clients, 'name', 'id'), $ppJsonFlags); ?>,
            budgetPreviewProspects: <?php echo json_encode(array_column($prospects, 'name', 'id'), $ppJsonFlags); ?>,
            budgetTargetType:"none",
            budgetRecipientName:"",
            budgetClientSearch:"",
            budgetProspectSearch:"",
            datePickerOpen:false,
            datePickerValue: <?php echo json_encode($defaultValidUntil, $ppJsonFlags); ?>,
            datePickerMonth: <?php echo json_encode(substr($defaultValidUntil, 0, 7), $ppJsonFlags); ?>,
            dateWeekdays:["L","M","X","J","V","S","D"],
            addRow(){this.rows.push({concept:"",qty:1,price:0,discount:0,tax:21});},
            removeRow(i){if(this.rows.length>1)this.rows.splice(i,1);},
            clearBudgetTarget(which){
                const hidden = which === "client" ? this.$refs.budgetClientId : this.$refs.budgetProspectId;
                if (hidden) hidden.value = "0";
                if (which === "client") this.budgetClientSearch = "";
                if (which === "prospect") this.budgetProspectSearch = "";
            },
            setBudgetTargetType(nextType){
                this.budgetTargetType = ["none","client","prospect"].includes(String(nextType || "")) ? String(nextType) : "none";
                if (this.budgetTargetType !== "client") this.clearBudgetTarget("client");
                if (this.budgetTargetType !== "prospect") this.clearBudgetTarget("prospect");
                this.$nextTick(() => {
                    if (typeof window.ppMountProposalSelects === "function") window.ppMountProposalSelects(this.$root);
                });
            },
            syncBudgetLookup(which, rawValue){
                const value = String(rawValue || "").trim();
                const hidden = which === "client" ? this.$refs.budgetClientId : this.$refs.budgetProspectId;
                const resolved = typeof window.ppResolveBudgetLookupId === "function" ? window.ppResolveBudgetLookupId(which, value) : 0;
                if (hidden) hidden.value = resolved > 0 ? String(resolved) : "0";
            },
            validateBudgetTarget(){
                const clientId = Number(this.$refs.budgetClientId?.value || 0);
                const prospectId = Number(this.$refs.budgetProspectId?.value || 0);
                if (clientId > 0 && prospectId > 0) {
                    alert("Un presupuesto solo puede asociarse a un cliente o a un prospecto, no a ambos.");
                    return false;
                }
                if (this.budgetTargetType === "client" && clientId <= 0) {
                    alert("Selecciona un cliente antes de guardar el presupuesto.");
                    return false;
                }
                if (this.budgetTargetType === "prospect" && prospectId <= 0) {
                    alert("Selecciona un prospecto antes de guardar el presupuesto.");
                    return false;
                }
                return true;
            },
            appendRows(items){
                const next = Array.isArray(items) ? items.filter((it) => it && String(it.concept || "").trim() !== "") : [];
                if (next.length === 0) return;
                const first = this.rows[0] || null;
                const replaceFirst = this.rows.length === 1 && first && String(first.concept || "").trim() === "" && Number(first.qty || 1) === 1 && Number(first.price || 0) === 0 && Number(first.discount || 0) === 0;
                if (replaceFirst) this.rows = next;
                else this.rows.push(...next);
            },
            calcBase(r){return Math.max(0,Number(r.qty||0))*Math.max(0,Number(r.price||0));},
            calcDiscount(r){const st=this.calcBase(r);const pct=Math.min(100,Math.max(0,Number(r.discount||0)));return st*(pct/100);},
            calcSubtotal(r){return Math.max(0,this.calcBase(r)-this.calcDiscount(r));},
            calcTotal(r){const st=this.calcSubtotal(r);return st+(st*Math.max(0,Number(r.tax||0))/100);},
            fmt(v){return Number(v||0).toLocaleString("es-ES",{minimumFractionDigits:2,maximumFractionDigits:2});},
            previewBase(){return this.rows.reduce((sum,row)=>sum+this.calcBase(row),0);},
            previewLineDiscount(){return this.rows.reduce((sum,row)=>sum+this.calcDiscount(row),0);},
            previewGlobalDiscount(){const taxable=this.rows.reduce((sum,row)=>sum+this.calcSubtotal(row),0), type=String(this.$refs.discountType?.value||"none"), value=Math.max(0,Number(this.$refs.discountValue?.value||0)); return type==="percent" ? Math.min(taxable,taxable*Math.min(100,value)/100) : (type==="fixed" ? Math.min(taxable,value) : 0);},
            previewTaxable(){return Math.max(0,this.rows.reduce((sum,row)=>sum+this.calcSubtotal(row),0)-this.previewGlobalDiscount());},
            previewTax(){const before=this.rows.reduce((sum,row)=>sum+this.calcSubtotal(row),0), tax=this.rows.reduce((sum,row)=>sum+(this.calcSubtotal(row)*Math.max(0,Number(row.tax||0))/100),0); return before>0 ? Math.max(0,tax*(this.previewTaxable()/before)) : 0;},
            monthLabel(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month - 1), 1);
                return dt.toLocaleDateString("es-ES", { month: "long", year: "numeric" });
            },
            formattedDate(){
                if (!this.datePickerValue) return "Seleccionar fecha";
                const dt = new Date(String(this.datePickerValue) + "T12:00:00");
                return dt.toLocaleDateString("es-ES", { day: "2-digit", month: "short", year: "numeric" });
            },
            setQuickDate(offset){
                const dt = new Date();
                dt.setHours(12,0,0,0);
                dt.setDate(dt.getDate() + Number(offset || 0));
                const y = dt.getFullYear();
                const m = String(dt.getMonth() + 1).padStart(2, "0");
                const d = String(dt.getDate()).padStart(2, "0");
                this.selectDate(`${y}-${m}-${d}`);
            },
            prevMonth(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month - 2), 1);
                this.datePickerMonth = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}`;
            },
            nextMonth(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month), 1);
                this.datePickerMonth = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}`;
            },
            selectDate(value){
                this.datePickerValue = String(value || "");
                this.datePickerMonth = this.datePickerValue ? String(this.datePickerValue).slice(0, 7) : this.datePickerMonth;
                this.datePickerOpen = false;
            },
            isToday(value){
                const now = new Date();
                const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
                return value === today;
            },
            calendarDays(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const firstDay = new Date(year, Math.max(0, month - 1), 1);
                const firstWeekday = (firstDay.getDay() + 6) % 7;
                const daysInMonth = new Date(year, month, 0).getDate();
                const prevMonthDays = new Date(year, Math.max(0, month - 1), 0).getDate();
                const cells = [];
                for (let i = firstWeekday - 1; i >= 0; i -= 1) {
                    const day = prevMonthDays - i;
                    const dt = new Date(year, Math.max(0, month - 2), day);
                    const value = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
                    cells.push({ key: `p-${value}`, day, value, inMonth: false });
                }
                for (let day = 1; day <= daysInMonth; day += 1) {
                    const value = `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
                    cells.push({ key: `c-${value}`, day, value, inMonth: true });
                }
                while (cells.length < 42) {
                    const day = cells.length - (firstWeekday + daysInMonth) + 1;
                    const dt = new Date(year, month, day);
                    const value = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
                    cells.push({ key: `n-${value}`, day, value, inMonth: false });
                }
                return cells;
            },
            serialize(){
                return this.rows
                    .map((r)=> String(String(r.concept||"").trim()) + "|" + Number(r.qty||0) + "|" + Number(r.price||0) + "|" + Number(r.tax||0) + "|" + Number(r.discount||0))
                    .filter((line)=>line.split("|")[0] !== "")
                    .join("\n");
            },
            prepareBudget(){
                const title = String(this.$refs.budgetTitle?.value || "").trim();
                if (!title && this.$refs.budgetTitle) {
                    const firstConcept = this.rows.find((row) => String(row.concept || "").trim() !== "");
                    this.$refs.budgetTitle.value = firstConcept ? String(firstConcept.concept).trim() : "Nuevo presupuesto";
                }
            }
        }'>
        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
            <div>
                <h3 class="headline-md text-primary">Nuevo presupuesto</h3>
                <p class="text-sm text-secondary">Empieza por los conceptos. El destinatario y los detalles son opcionales hasta el cierre.</p>
            </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" @click="optionsOpen=!optionsOpen">Opciones</button>
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" @click="window.ppOpenBudgetQuickPreview($root)">Vista previa</button>
                    <button type="button" hx-get="router.php?view=gestion&section=resumen" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=resumen" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver al listado</button>
            </div>
        </div>
        <form method="post" action="router.php?view=propuestas_presupuestos&action=save_budget" hx-post="router.php?view=propuestas_presupuestos&action=save_budget" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4" @submit="prepareBudget(); $refs.itemsRaw.value = serialize(); if(!$refs.itemsRaw.value){ alert('Añade al menos una línea.'); return false; } if(!validateBudgetTarget()){ return false; }">
            <input type="hidden" name="client_id" x-ref="budgetClientId" value="0">
            <input type="hidden" name="prospect_id" x-ref="budgetProspectId" value="0">
            <div class="pp-budget-context-grid rounded-xl border border-secondary/10 bg-neutral/35 p-4">
                <label class="block"><span class="label-mono text-[10px] text-secondary">Cliente</span><select x-ref="budgetClientSelect" data-budget-counterparty="client" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar cliente (opcional)" @change="window.ppSyncBudgetCounterparty($root, 'client', $event.target)" class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Sin cliente</option><?php foreach ($clients as $clientRow): ?><option value="<?php echo (int) ($clientRow['id'] ?? 0); ?>"><?php echo s((string) ($clientRow['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
                <label class="block"><span class="label-mono text-[10px] text-secondary">Prospecto</span><select x-ref="budgetProspectSelect" data-budget-counterparty="prospect" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar prospecto (opcional)" @change="window.ppSyncBudgetCounterparty($root, 'prospect', $event.target)" class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Sin prospecto</option><?php foreach ($prospects as $prospectRow): ?><option value="<?php echo (int) ($prospectRow['id'] ?? 0); ?>"><?php echo s((string) ($prospectRow['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
                <label class="block"><span class="label-mono text-[10px] text-secondary">Validez</span><input name="valid_until" type="text" value="<?php echo s($defaultValidUntil); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 <?php echo ui_field_classes('text'); ?>"></label>
            </div>
            <div x-cloak x-show="optionsOpen" x-transition class="rounded-xl border border-secondary/10 bg-neutral/35 p-4 space-y-3">
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <label class="block xl:col-span-2"><span class="label-mono text-[10px] text-secondary">Referencia interna</span><input x-ref="budgetTitle" name="title" class="mt-1 <?php echo ui_field_classes('text'); ?>" placeholder="Se completa con el primer concepto si lo dejas vacío"></label>
                    <label class="block"><span class="label-mono text-[10px] text-secondary">Tipo de documento</span><select name="document_label" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>"><?php foreach ($documentLabelOptions as $documentLabelOption): ?><option value="<?php echo s($documentLabelOption); ?>" <?php echo $documentLabelOption === 'Presupuesto' ? 'selected' : ''; ?>><?php echo s($documentLabelOption); ?></option><?php endforeach; ?></select></label>
                    <label class="block">
                        <span class="label-mono text-[10px] text-secondary">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                            <option value="draft">Borrador</option><option value="sent">Enviado</option><option value="accepted">Aprobado</option><option value="rejected">Rechazado</option><option value="cancelled">Anulado</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="label-mono text-[10px] text-secondary">Moneda</span>
                        <input name="currency" value="EUR" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label class="block xl:col-span-2">
                        <span class="label-mono text-[10px] text-secondary">Descuento global</span>
                        <div class="mt-1 grid grid-cols-[minmax(0,1fr)_120px] gap-2">
                            <select x-ref="discountType" name="discount_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Descuento global" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="none">Sin descuento global</option>
                                <option value="percent">Dto. global (%)</option>
                                <option value="fixed">Dto. global (€)</option>
                            </select>
                            <input x-ref="discountValue" type="number" step="0.01" min="0" name="discount_value" value="0" class="<?php echo ui_field_classes('text'); ?>" placeholder="0">
                        </div>
                    </label>
                </div>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2"><label class="block"><span class="label-mono text-[10px] text-secondary">Descripción / alcance</span><textarea id="pp-budget-description" name="description" rows="3" class="mt-1 <?php echo ui_field_classes('textarea'); ?>" placeholder="Opcional"></textarea></label><label class="block"><span class="label-mono text-[10px] text-secondary">Condiciones</span><textarea name="footer_terms" rows="3" class="mt-1 <?php echo ui_field_classes('textarea'); ?>"><?php echo s($defaultDocumentTerms); ?></textarea></label></div>
            </div>
            <div class="rounded-xl border border-secondary/10 bg-surface overflow-hidden">
                <div class="flex flex-col gap-2 border-b border-secondary/10 bg-neutral/30 px-4 py-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Lineas del presupuesto</p>
                        <p class="text-sm text-secondary">Añade conceptos, cantidades, impuestos y descuentos por línea.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" @click="addRow()">+ Línea</button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-sm">
                    <thead class="bg-neutral/50"><tr><th class="px-3 py-3 text-left"><?php echo s((string) $lineColumnLabels['concept']); ?></th><th class="px-3 py-3 text-left"><?php echo s((string) $lineColumnLabels['qty']); ?></th><th class="px-3 py-3 text-left"><?php echo s((string) $lineColumnLabels['price']); ?></th><th class="px-3 py-3 text-left"><?php echo s((string) $lineColumnLabels['discount']); ?></th><th class="px-3 py-3 text-left"><?php echo s((string) $lineColumnLabels['tax']); ?></th><th class="px-3 py-3 text-right"><?php echo s((string) $lineColumnLabels['subtotal']); ?></th><th class="px-3 py-3 text-right"><?php echo s((string) $lineColumnLabels['total']); ?></th><th class="px-3 py-3"></th></tr></thead>
                    <tbody>
                        <template x-for="(row, idx) in rows" :key="idx">
                            <tr class="border-t border-secondary/10">
                                <td class="px-3 py-3"><input type="text" class="<?php echo ui_field_classes('text'); ?>" x-model="row.concept" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-3 py-3"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text'); ?>" x-model.number="row.qty" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-3 py-3"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text'); ?>" x-model.number="row.price" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-3 py-3"><input type="number" step="0.01" min="0" max="100" class="<?php echo ui_field_classes('text'); ?>" x-model.number="row.discount" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-3 py-3"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text'); ?>" x-model.number="row.tax" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-3 py-3 text-right font-semibold" x-text="fmt(calcSubtotal(row))"></td>
                                <td class="px-3 py-3 text-right font-semibold" x-text="fmt(calcTotal(row))"></td>
                                <td class="px-3 py-3 text-right"><button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" @click="removeRow(idx)" :disabled="rows.length<=1">Quitar</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                </div>
            </div>
            <input type="hidden" name="items_raw" x-ref="itemsRaw">
            <div class="flex flex-col gap-3 border-t border-secondary/10 pt-4 md:flex-row md:items-center md:justify-between">
                <p class="text-sm text-secondary">Revisa el documento antes de guardarlo. Podrás editarlo y exportarlo después desde el listado.</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" hx-get="router.php?view=gestion&section=resumen" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=resumen" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar presupuesto</button>
                </div>
            </div>
        </form>
        <?php
        $coreDocumentPreviewId = 'budget-quick-preview';
        $coreDocumentPreviewTitleHtml = '<p class="core-pines-modal__eyebrow">Vista previa</p><h3 id="budget-quick-preview-title" class="core-pines-modal__title" x-text="$refs.budgetTitle?.value || rows.find(row => String(row.concept||\'\').trim())?.concept || \'Nuevo presupuesto\'"></h3>';
        ob_start();
        ?>
        <div class="grid gap-3 md:grid-cols-2"><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">EMISOR</p><p class="mt-1 font-semibold" x-text="business.legal_name || business.name || 'Empresa sin configurar'"></p><p class="text-sm text-secondary" x-text="business.tax_id || 'NIF/CIF pendiente'"></p><p class="text-sm text-secondary" x-text="business.address || 'Dirección fiscal pendiente'"></p></section><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">DESTINATARIO</p><p data-budget-preview-recipient class="mt-1 font-semibold">Sin destinatario</p><p data-budget-preview-relation class="text-sm text-secondary">Sin ficha vinculada</p></section></div>
        <div class="mt-5 overflow-x-auto"><table class="w-full min-w-[560px] text-sm"><thead class="border-b border-secondary/15 text-left label-mono text-[10px] uppercase text-secondary"><tr><th class="pb-3">Concepto</th><th class="pb-3 text-right">Cant.</th><th class="pb-3 text-right">Precio</th><th class="pb-3 text-right">Total</th></tr></thead><tbody><template x-for="(row, idx) in rows.filter(row => String(row.concept||'').trim())" :key="idx"><tr class="border-b border-secondary/10"><td class="py-3" x-text="row.concept"></td><td class="py-3 text-right" x-text="row.qty"></td><td class="py-3 text-right" x-text="fmt(row.price)+' €'"></td><td class="py-3 text-right font-semibold" x-text="fmt(calcTotal(row))+' €'"></td></tr></template></tbody></table></div>
        <dl class="ml-auto mt-5 max-w-sm space-y-2 text-sm"><div class="flex justify-between gap-5"><dt>Base</dt><dd x-text="fmt(previewBase())+' €'"></dd></div><div class="flex justify-between gap-5"><dt>Descuentos</dt><dd x-text="'-'+fmt(previewLineDiscount()+previewGlobalDiscount())+' €'"></dd></div><div class="flex justify-between gap-5"><dt>IVA</dt><dd x-text="fmt(previewTax())+' €'"></dd></div><div class="flex justify-between gap-5 border-t border-secondary/15 pt-2 text-base font-bold"><dt>Total estimado</dt><dd class="text-tertiary" x-text="fmt(previewTaxable()+previewTax())+' €'"></dd></div></dl>
        <?php
        $coreDocumentPreviewContentHtml = trim((string) ob_get_clean());
        include __DIR__ . '/partials/core_document_quick_preview.php';
        ?>
        <script>
        (function () {
            window.ppSyncBudgetCounterparty = function (root, kind, source) {
                if (!(root instanceof HTMLElement) || !(source instanceof HTMLSelectElement)) return;
                var otherKind = kind === 'client' ? 'prospect' : 'client';
                var other = root.querySelector('[data-budget-counterparty="' + otherKind + '"]');
                var clientId = root.querySelector('[x-ref="budgetClientId"]');
                var prospectId = root.querySelector('[x-ref="budgetProspectId"]');
                if (kind === 'client' && clientId) clientId.value = source.value || '0';
                if (kind === 'prospect' && prospectId) prospectId.value = source.value || '0';
                if (source.value && other instanceof HTMLSelectElement) {
                    if (otherKind === 'client' && clientId) clientId.value = '0';
                    if (otherKind === 'prospect' && prospectId) prospectId.value = '0';
                    window.CoreSelect?.setValue(other, '');
                }
                var recipient = root.querySelector('[data-budget-preview-recipient]');
                var relation = root.querySelector('[data-budget-preview-relation]');
                var option = source.selectedOptions && source.selectedOptions[0];
                if (recipient) recipient.textContent = source.value && option ? option.textContent.trim() : 'Sin destinatario';
                if (relation) relation.textContent = source.value ? (kind === 'client' ? 'Cliente de origen' : 'Prospecto de origen') : 'Sin ficha vinculada';
            };
            window.ppOpenBudgetQuickPreview = function (root) {
                if (!(root instanceof HTMLElement)) return;
                var client = root.querySelector('[data-budget-counterparty="client"]');
                var prospect = root.querySelector('[data-budget-counterparty="prospect"]');
                if (client instanceof HTMLSelectElement && client.value) window.ppSyncBudgetCounterparty(root, 'client', client);
                else if (prospect instanceof HTMLSelectElement && prospect.value) window.ppSyncBudgetCounterparty(root, 'prospect', prospect);
                window.CorePines?.openModal(document.getElementById('budget-quick-preview'));
            };
        }());
        </script>
        </section>
    <?php endif; ?>
    <?php if ($canCreate || $canEdit): ?>
    <div x-show="createOpen" x-transition class="bg-surface border border-secondary/15 rounded-xl p-5"
        x-data='{
            rows:[{concept:"",qty:1,price:0,discount:0,tax:21}],
            datePickerOpen:false,
            datePickerValue: <?php echo json_encode($defaultValidUntil, $ppJsonFlags); ?>,
            datePickerMonth: <?php echo json_encode(substr($defaultValidUntil, 0, 7), $ppJsonFlags); ?>,
            dateWeekdays:["L","M","X","J","V","S","D"],
            addRow(){this.rows.push({concept:"",qty:1,price:0,discount:0,tax:21});},
            removeRow(i){if(this.rows.length>1)this.rows.splice(i,1);},
            appendRows(items){
                const next = Array.isArray(items) ? items.filter((it) => it && String(it.concept || "").trim() !== "") : [];
                if (next.length === 0) return;
                const first = this.rows[0] || null;
                const replaceFirst = this.rows.length === 1 && first && String(first.concept || "").trim() === "" && Number(first.qty || 1) === 1 && Number(first.price || 0) === 0 && Number(first.discount || 0) === 0;
                if (replaceFirst) this.rows = next;
                else this.rows.push(...next);
            },
            calcBase(r){return Math.max(0,Number(r.qty||0))*Math.max(0,Number(r.price||0));},
            calcDiscount(r){const st=this.calcBase(r);const pct=Math.min(100,Math.max(0,Number(r.discount||0)));return st*(pct/100);},
            calcSubtotal(r){return Math.max(0,this.calcBase(r)-this.calcDiscount(r));},
            calcTotal(r){const st=this.calcSubtotal(r);return st+(st*Math.max(0,Number(r.tax||0))/100);},
            fmt(v){return Number(v||0).toLocaleString("es-ES",{minimumFractionDigits:2,maximumFractionDigits:2});},
            monthLabel(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month - 1), 1);
                return dt.toLocaleDateString("es-ES", { month: "long", year: "numeric" });
            },
            formattedDate(){
                if (!this.datePickerValue) return "Seleccionar fecha";
                const dt = new Date(String(this.datePickerValue) + "T12:00:00");
                return dt.toLocaleDateString("es-ES", { day: "2-digit", month: "short", year: "numeric" });
            },
            setQuickDate(offset){
                const dt = new Date();
                dt.setHours(12,0,0,0);
                dt.setDate(dt.getDate() + Number(offset || 0));
                const y = dt.getFullYear();
                const m = String(dt.getMonth() + 1).padStart(2, "0");
                const d = String(dt.getDate()).padStart(2, "0");
                this.selectDate(`${y}-${m}-${d}`);
            },
            prevMonth(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month - 2), 1);
                this.datePickerMonth = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}`;
            },
            nextMonth(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const dt = new Date(year, Math.max(0, month), 1);
                this.datePickerMonth = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}`;
            },
            selectDate(value){
                this.datePickerValue = String(value || "");
                this.datePickerMonth = this.datePickerValue ? String(this.datePickerValue).slice(0, 7) : this.datePickerMonth;
                this.datePickerOpen = false;
            },
            isToday(value){
                const now = new Date();
                const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
                return value === today;
            },
            calendarDays(){
                const [year, month] = String(this.datePickerMonth || "").split("-").map((value) => Number(value || 0));
                const firstDay = new Date(year, Math.max(0, month - 1), 1);
                const firstWeekday = (firstDay.getDay() + 6) % 7;
                const daysInMonth = new Date(year, month, 0).getDate();
                const prevMonthDays = new Date(year, Math.max(0, month - 1), 0).getDate();
                const cells = [];
                for (let i = firstWeekday - 1; i >= 0; i -= 1) {
                    const day = prevMonthDays - i;
                    const dt = new Date(year, Math.max(0, month - 2), day);
                    const value = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
                    cells.push({ key: `p-${value}`, day, value, inMonth: false });
                }
                for (let day = 1; day <= daysInMonth; day += 1) {
                    const value = `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
                    cells.push({ key: `c-${value}`, day, value, inMonth: true });
                }
                while (cells.length < 42) {
                    const day = cells.length - (firstWeekday + daysInMonth) + 1;
                    const dt = new Date(year, month, day);
                    const value = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
                    cells.push({ key: `n-${value}`, day, value, inMonth: false });
                }
                return cells;
            },
            serialize(){
                return this.rows
                    .map((r)=> String(String(r.concept||"").trim()) + "|" + Number(r.qty||0) + "|" + Number(r.price||0) + "|" + Number(r.tax||0) + "|" + Number(r.discount||0))
                    .filter((line)=>line.split("|")[0] !== "")
                    .join("\n");
            }
        }'>
        <h3 class="headline-md text-primary mb-4">Nueva propuesta</h3>
        <form method="post" action="router.php?view=propuestas_presupuestos&action=save_proposal" hx-post="router.php?view=propuestas_presupuestos&action=save_proposal" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4" @submit="$refs.itemsRaw.value = serialize(); if(!$refs.itemsRaw.value){ alert('Añade al menos una línea.'); return false; }">
            <input type="hidden" name="client_id" x-ref="clientId" value="0">
            <input type="hidden" name="prospect_id" x-ref="prospectId" value="0">
            <div class="rounded-2xl border border-secondary/15 bg-neutral/35 p-4 md:p-5 space-y-4">
                <div class="space-y-1">
                    <span class="label-mono text-[10px] text-secondary">Datos principales</span>
                    <input name="title" required class="<?php echo ui_field_classes('text'); ?>" placeholder="Título de la propuesta">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-3">
                    <label class="block md:col-span-1 xl:col-span-4">
                        <span class="label-mono text-[10px] text-secondary">Cliente</span>
                        <input type="text" x-ref="clientTagify" class="mt-1 <?php echo ui_field_classes('text'); ?>" placeholder="Cliente...">
                    </label>
                    <label class="block md:col-span-1 xl:col-span-4">
                        <span class="label-mono text-[10px] text-secondary">Prospecto</span>
                        <input type="text" x-ref="prospectTagify" class="mt-1 <?php echo ui_field_classes('text'); ?>" placeholder="Prospecto...">
                    </label>
                    <label class="block md:col-span-2 xl:col-span-4">
                        <span class="label-mono text-[10px] text-secondary">Fecha de validez</span>
                        <input type="hidden" name="valid_until" x-model="datePickerValue">
                        <div class="relative mt-1">
                            <button type="button" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2.5 text-left flex items-center justify-between gap-3" @click="datePickerOpen = !datePickerOpen">
                                <span class="font-medium text-primary" x-text="formattedDate()"></span>
                                <span class="label-mono text-[10px] text-secondary">+15d por defecto</span>
                            </button>
                            <div x-show="datePickerOpen" x-transition @click.away="datePickerOpen=false" class="absolute left-0 top-[calc(100%+8px)] z-20 w-full min-w-[320px] rounded-2xl border border-secondary/15 bg-surface p-4 pp-date-popover-shadow">
                                <div class="flex items-center justify-between gap-2">
                                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md', true); ?>" @click="prevMonth()">&#8249;</button>
                                    <div class="font-semibold text-primary capitalize" x-text="monthLabel()"></div>
                                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md', true); ?>" @click="nextMonth()">&#8250;</button>
                                </div>
                                <div class="mt-3 grid grid-cols-7 gap-1 text-center">
                                    <template x-for="weekday in dateWeekdays" :key="weekday">
                                        <div class="label-mono text-[9px] text-secondary py-1" x-text="weekday"></div>
                                    </template>
                                    <template x-for="day in calendarDays()" :key="day.key">
                                        <button type="button" class="<?php echo ui_selectable_classes('chip'); ?> h-10 rounded-xl text-sm transition-colors" :class="day.inMonth ? '' : 'opacity-45'" :aria-pressed="day.value === datePickerValue" @click="selectDate(day.value)">
                                            <span :class="isToday(day.value) && day.value !== datePickerValue ? 'inline-flex h-7 w-7 items-center justify-center rounded-full border border-tertiary/30 text-tertiary' : ''" x-text="day.day"></span>
                                        </button>
                                    </template>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-xs" @click="setQuickDate(7)">+7 días</button>
                                    <button type="button" class="btn btn-xs" @click="setQuickDate(15)">+15 días</button>
                                    <button type="button" class="btn btn-xs" @click="setQuickDate(30)">+30 días</button>
                                </div>
                            </div>
                        </div>
                    </label>
                </div>
                <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_minmax(300px,0.52fr)] gap-4">
                    <div class="space-y-2">
                        <div class="flex crm-mobile-row items-center justify-between gap-3">
                            <span class="label-mono text-[10px] text-secondary">Descripción / alcance</span>
                        </div>
                        <textarea id="pp-proposal-description" name="description" rows="4" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Resume la propuesta, alcance y puntos clave"></textarea>
                    </div>
                    <label class="block">
                        <span class="label-mono text-[10px] text-secondary">Condiciones de la propuesta</span>
                        <textarea name="footer_terms" rows="4" class="mt-1 <?php echo ui_field_classes('textarea'); ?>" placeholder="<?php echo s($defaultDocumentTerms); ?>"><?php echo s($defaultDocumentTerms); ?></textarea>
                    </label>
                </div>
            </div>
            <div class="rounded-2xl border border-secondary/15 bg-surface p-4 md:p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <span class="label-mono text-[10px] text-secondary">Ajustes secundarios</span>
                        <p class="text-sm text-secondary">Estado, moneda y descuento global.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    <label class="block">
                        <span class="label-mono text-[10px] text-secondary">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                                <option value="draft">Borrador</option><option value="sent">Enviada</option><option value="accepted">Aceptada</option><option value="rejected">Rechazada</option><option value="cancelled">Cancelada</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="label-mono text-[10px] text-secondary">Moneda</span>
                        <input name="currency" value="EUR" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label class="block xl:col-span-2">
                        <span class="label-mono text-[10px] text-secondary">Descuento global</span>
                        <div class="mt-1 grid grid-cols-[minmax(0,1fr)_120px] gap-2">
                            <select name="discount_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Descuento global" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="none">Sin descuento global</option>
                                    <option value="percent">Dto. global (%)</option>
                                    <option value="fixed">Dto. global (€)</option>
                            </select>
                            <input type="number" step="0.01" min="0" name="discount_value" value="0" class="<?php echo ui_field_classes('text'); ?>" placeholder="0">
                        </div>
                    </label>
                </div>
            </div>
            <div class="border border-secondary/20 rounded-lg overflow-x-auto">
                <table class="w-full min-w-[860px] text-sm">
                    <thead class="bg-neutral/70"><tr><th class="px-2 py-2 text-left"><?php echo s((string) $lineColumnLabels['concept']); ?></th><th class="px-2 py-2 text-left"><?php echo s((string) $lineColumnLabels['qty']); ?></th><th class="px-2 py-2 text-left"><?php echo s((string) $lineColumnLabels['price']); ?></th><th class="px-2 py-2 text-left"><?php echo s((string) $lineColumnLabels['discount']); ?></th><th class="px-2 py-2 text-left"><?php echo s((string) $lineColumnLabels['tax']); ?></th><th class="px-2 py-2 text-right"><?php echo s((string) $lineColumnLabels['subtotal']); ?></th><th class="px-2 py-2 text-right"><?php echo s((string) $lineColumnLabels['total']); ?></th><th></th></tr></thead>
                    <tbody>
                        <template x-for="(row, idx) in rows" :key="idx">
                            <tr class="border-t border-secondary/10">
                                <td class="px-2 py-2"><input type="text" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model="row.concept" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.qty" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.price" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-2 py-2"><input type="number" step="0.01" min="0" max="100" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.discount" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.tax" @keydown.enter.prevent="addRow()"></td>
                                <td class="px-2 py-2 text-right font-semibold" x-text="fmt(calcSubtotal(row))"></td>
                                <td class="px-2 py-2 text-right font-semibold" x-text="fmt(calcTotal(row))"></td>
                                <td class="px-2 py-2"><button type="button" class="btn btn-xs" @click="removeRow(idx)" :disabled="rows.length<=1">x</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <input type="hidden" name="items_raw" x-ref="itemsRaw">
            <div class="flex justify-between items-center">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-xs" @click="addRow()">+ Línea</button>
                </div>
                <div class="flex gap-2">
                    <button type="button" class="btn" @click="createOpen=false">Cerrar</button>
                    <button type="submit" class="btn btn-primary">Guardar propuesta</button>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="space-y-3">
        <?php ob_start(); ?>
        <?php foreach ($budgets as $b): $bid = (int) ($b['id'] ?? 0); $budgetItemsJson = json_encode($budgetItemsById[$bid] ?? [], $ppJsonFlags); $bStatusValue = (string) ($b['status'] ?? 'draft'); $budgetClient = (string) ((($b['client_name'] ?? '') !== '' ? $b['client_name'] : (($b['prospect_name'] ?? '') !== '' ? $b['prospect_name'] : 'Sin vincular'))); $budgetClientId = (int) ($b['client_id'] ?? 0); $budgetProspectId = (int) ($b['prospect_id'] ?? 0); $budgetEntityUrl = $budgetClientId > 0 ? ('router.php?view=clientes&modo=detalle&id=' . $budgetClientId) : ($budgetProspectId > 0 ? ('router.php?view=prospectos&modo=detalle&id=' . $budgetProspectId) : ''); $budgetDocumentLabel = $normalizeDocumentLabel((string) ($b['document_label'] ?? '')); $budgetThreadCount = (int) ($budgetThreadCountsById[$bid] ?? 0); $budgetPreviewPayload = ['id' => $bid, 'docType' => 'budget', 'documentLabel' => $budgetDocumentLabel, 'title' => (string) ($b['title'] ?? ''), 'status' => (string) ($b['status'] ?? ''), 'total' => number_format((float) ($b['total'] ?? 0), 2, ',', '.'), 'currency' => (string) ($b['currency'] ?? 'EUR'), 'client' => $budgetClient, 'validUntil' => (string) ($b['valid_until'] ?? ''), 'discountType' => (string) ($b['discount_type'] ?? 'none'), 'discountValue' => (float) ($b['discount_value'] ?? 0), 'discountTotal' => (float) ($b['discount_total'] ?? 0), 'threadCount' => $budgetThreadCount, 'description' => (string) ($b['description'] ?? ''), 'footerTerms' => trim((string)($b['footer_terms'] ?? '')) !== '' ? (string)$b['footer_terms'] : $defaultDocumentTerms, 'items' => array_map(static function ($it): array { return ['concept' => (string) ($it['concept'] ?? ''), 'qty' => (float) ($it['qty'] ?? 0), 'unit_price' => (float) ($it['unit_price'] ?? 0), 'tax_percent' => (float) ($it['tax_percent'] ?? 0), 'line_discount_pct' => (float) ($it['line_discount_pct'] ?? 0), 'line_discount_amount' => (float) ($it['line_discount_amount'] ?? 0), 'line_total' => (float) ($it['line_total'] ?? 0)]; }, $budgetItemsById[$bid] ?? [])]; $budgetPreviewJson = json_encode($budgetPreviewPayload, $ppJsonFlags); ?>
                        <tr class="group border-b border-secondary/10 hover:bg-neutral/20 transition-colors"
                            data-core-list-row="<?php echo $bid; ?>"
                            data-budget-row="1"
                            data-budget-id="<?php echo $bid; ?>"
                            data-total="<?php echo (float) ($b['total'] ?? 0); ?>"
                            data-date="<?php echo s((string) (($b['created_at'] ?? '') !== '' ? (string) $b['created_at'] : (string) ($b['valid_until'] ?? ''))); ?>"
                            data-status="<?php echo s($bStatusValue); ?>"
                            data-title="<?php echo s(mb_strtolower((string)($b['title'] ?? ''), 'UTF-8')); ?>"
                            data-client="<?php echo s(mb_strtolower((string)($b['client_name'] ?? ''), 'UTF-8')); ?>"
                            data-prospect="<?php echo s(mb_strtolower((string)($b['prospect_name'] ?? ''), 'UTF-8')); ?>">
                            <td data-pp-col="id" data-core-list-column="id" class="px-4 py-3"><span data-core-list-cell="identifier">#<?php echo (int) $b['id']; ?></span></td>
                            <td data-pp-col="title" data-core-list-column="title" class="px-4 py-3">
                                <button type="button" class="font-semibold text-primary hover:underline text-left" data-core-document-export-preview="1" data-core-document-export-preview-modal="budget-list-quick-preview" data-core-document-export-preview-type="budget" data-core-document-export-preview-id="<?php echo $bid; ?>">
                                    <?php echo s((string) ($b['title'] ?? '')); ?>
                                </button>
                                <div class="mt-1">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($budgetDocumentLabel); ?></span>
                                </div>
                            </td>
                            <td data-pp-col="creator" data-core-list-column="creator" hidden class="px-4 py-3">
                                <?php $bOwner = (string) ($b['owner_name'] ?? ''); ?>
                                <?php $bAvatar = $ownerAvatarUrl($b); ?>
                                <?php if ($bAvatar !== ''): ?>
                                    <img src="<?php echo s($bAvatar); ?>" alt="<?php echo s($bOwner !== '' ? $bOwner : 'Sin creador'); ?>" title="<?php echo s($bOwner !== '' ? $bOwner : 'Sin creador'); ?>" class="w-9 h-9 rounded-full border border-secondary/20 object-cover bg-surface">
                                <?php else: ?>
                                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 text-primary font-semibold" title="<?php echo s($bOwner !== '' ? $bOwner : 'Sin creador'); ?>"><?php echo s($ownerInitials($bOwner)); ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-pp-col="document" data-core-list-column="document" hidden class="px-4 py-3 text-secondary"><?php echo s($budgetDocumentLabel); ?></td>
                            <td data-pp-col="entity" data-core-list-column="entity" class="px-4 py-3 text-secondary">
                                <?php $budgetEntityType = $budgetClientId > 0 ? 'Cliente' : ($budgetProspectId > 0 ? 'Lead' : 'Sin ficha'); ?>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($budgetEntityType); ?></span>
                                    <?php if ($budgetEntityUrl !== ''): ?>
                                        <button type="button" hx-get="<?php echo s($budgetEntityUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $budgetEntityUrl)); ?>" class="inline-flex items-center gap-1 text-left text-primary hover:underline" title="Abrir ficha relacionada" data-core-hover-card="1" data-hover-entity-type="<?php echo $budgetClientId > 0 ? 'client' : 'prospect'; ?>" data-hover-entity-id="<?php echo $budgetClientId > 0 ? $budgetClientId : $budgetProspectId; ?>">
                                            <span><?php echo s($budgetClient); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 opacity-70" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h8v8"/></svg>
                                        </button>
                                    <?php else: ?>
                                        <span><?php echo s($budgetClient); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-pp-col="chat" data-core-list-column="chat" hidden class="px-4 py-3">
                                <div class="inline-flex items-center gap-2 rounded-full border border-secondary/15 bg-neutral px-3 py-1 text-xs text-secondary">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 10h10M7 14h6"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 6.75A2.75 2.75 0 0 1 6.75 4h10.5A2.75 2.75 0 0 1 20 6.75v6.5A2.75 2.75 0 0 1 17.25 16H10l-4.25 3v-3H6.75A2.75 2.75 0 0 1 4 13.25v-6.5Z"/></svg>
                                    <span data-budget-thread-count="<?php echo $bid; ?>"><?php echo $budgetThreadCount; ?></span>
                                </div>
                            </td>
                            <td data-pp-col="status" data-core-list-column="status" class="px-4 py-3">
                                <?php
                                $statusMap = [
                                    'draft' => 'fuchsia',
                                    'sent' => 'amber',
                                    'accepted' => 'emerald',
                                    'rejected' => 'red',
                                    'cancelled' => 'slate',
                                ];
                                $statusColor = $statusMap[$bStatusValue] ?? 'slate';
                                ?>
                                <select
                                    class="outline-hidden cursor-pointer appearance-none min-w-[170px] <?php echo ui_badge_classes($statusColor, 'soft', 'lg', true); ?>"
                                    data-status-select="1"
                                    data-budget-id="<?php echo $bid; ?>">
                                    <option value="draft" <?php echo $bStatusValue==='draft'?'selected':''; ?>>Borrador</option>
                                    <option value="sent" <?php echo $bStatusValue==='sent'?'selected':''; ?>>Enviado</option>
                                    <option value="accepted" <?php echo $bStatusValue==='accepted'?'selected':''; ?>>Aprobado</option>
                                    <option value="rejected" <?php echo $bStatusValue==='rejected'?'selected':''; ?>>Rechazado</option>
                                    <option value="cancelled" <?php echo $bStatusValue==='cancelled'?'selected':''; ?>>Anulado</option>
                                </select>
                            </td>
                            <td data-pp-col="total" data-core-list-column="total" class="px-4 py-3 font-semibold whitespace-nowrap"><?php echo number_format((float) ($b['total'] ?? 0), 2, ',', '.'); ?> <?php echo s((string) ($b['currency'] ?? 'EUR')); ?></td>
                            <td data-pp-col="date" data-core-list-column="date" class="px-4 py-3"><?php $budgetCreatedAt = trim((string) ($b['created_at'] ?? '')); $budgetCreatedAtTs = $budgetCreatedAt !== '' ? strtotime($budgetCreatedAt) : false; ?><?php if ($budgetCreatedAtTs !== false): ?><div data-core-list-cell="meta" data-core-list-cell-variant="datetime"><p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $budgetCreatedAtTs)); ?></p><p data-core-list-cell="secondary"><?php echo s(date('H:i', $budgetCreatedAtTs)); ?></p></div><?php else: ?><span data-core-list-cell="identifier"><?php echo s($budgetCreatedAt !== '' ? $budgetCreatedAt : '—'); ?></span><?php endif; ?></td>
                            <td data-pp-col="actions" data-core-list-column="actions" class="px-4 py-3 text-right">
                                <div class="flex items-center gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                    <button type="button" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Ver" data-core-document-export-preview="1" data-core-document-export-preview-modal="budget-list-quick-preview" data-core-document-export-preview-type="budget" data-core-document-export-preview-id="<?php echo $bid; ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12S5.25 5.25 12 5.25 21.75 12 21.75 12 18.75 18.75 12 18.75 2.25 12 2.25 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                    <button type="button" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Exportar PDF" data-preview="<?php echo s((string) $budgetPreviewJson); ?>" @click="window.ppExportPreviewFromBtn($el)">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.75v11.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m7.5 10.75 4.5 4.5 4.5-4.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5h15"/></svg>
                                    </button>
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Editar" @click="window.dispatchEvent(new CustomEvent('pp-inline-edit-budget-toggle', { detail: { id: <?php echo $bid; ?> } }))">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 3.487 3.651 3.651M18.75 13.5V21H3v-15h7.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 15.75 20.513 1.237a1.5 1.5 0 0 1 2.12 2.121L8.122 17.87 6 18l.128-2.122Z"/></svg>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" action="router.php?view=propuestas_presupuestos&action=delete_budget" hx-post="router.php?view=propuestas_presupuestos&action=delete_budget" hx-target="#main-content" hx-swap="innerHTML" onsubmit="return confirm('¿Eliminar presupuesto?');" class="inline-flex">
                                            <input type="hidden" name="id" value="<?php echo $bid; ?>">
                                            <button class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar" type="submit">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h15"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 7.5v-3h4.5v3"/><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5 7.5 20.25h9l.75-12.75"/></svg>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php if ($canEdit): ?>
                        <tr
                            x-cloak
                            data-edit-budget-for="<?php echo $bid; ?>"
                            x-data='{
                                open:false,
                                targetType: <?php echo json_encode(((int) ($b["client_id"] ?? 0)) > 0 ? "client" : ((((int) ($b["prospect_id"] ?? 0)) > 0) ? "prospect" : "none"), $ppJsonFlags); ?>,
                                clientId: <?php echo (int) ($b['client_id'] ?? 0); ?>,
                                prospectId: <?php echo (int) ($b['prospect_id'] ?? 0); ?>,
                                clientSearch: <?php echo json_encode((string) ($budgetClientLookupById[(string) ((int) ($b['client_id'] ?? 0))] ?? ''), $ppJsonFlags); ?>,
                                prospectSearch: <?php echo json_encode((string) ($budgetProspectLookupById[(string) ((int) ($b['prospect_id'] ?? 0))] ?? ''), $ppJsonFlags); ?>,
                                rows: <?php echo $budgetItemsJson ?: '[]'; ?>.map((it) => ({ concept: String(it.concept || ""), qty: Number(it.qty || 1), price: Number(it.unit_price || 0), discount: Number(it.line_discount_pct || 0), tax: Number(it.tax_percent || 21) })),
                                ensureRows(){ if (!Array.isArray(this.rows) || this.rows.length===0) this.rows=[{concept:"",qty:1,price:0,discount:0,tax:21}]; },
                                addRow(){ this.rows.push({concept:"",qty:1,price:0,discount:0,tax:21}); },
                                removeRow(i){ if (this.rows.length>1) this.rows.splice(i,1); },
                                setTargetType(nextType){
                                    this.targetType = ["none","client","prospect"].includes(String(nextType || "")) ? String(nextType) : "none";
                                    if (this.targetType !== "client") { this.clientId = 0; this.clientSearch = ""; }
                                    if (this.targetType !== "prospect") { this.prospectId = 0; this.prospectSearch = ""; }
                                    this.$nextTick(() => {
                                        if (typeof window.ppMountProposalSelects === "function") window.ppMountProposalSelects(this.$root);
                                    });
                                },
                                syncLookup(which, rawValue){
                                    const value = String(rawValue || "").trim();
                                    const resolved = typeof window.ppResolveBudgetLookupId === "function" ? window.ppResolveBudgetLookupId(which, value) : 0;
                                    if (which === "client") this.clientId = resolved > 0 ? resolved : 0;
                                    if (which === "prospect") this.prospectId = resolved > 0 ? resolved : 0;
                                },
                                validateTarget(){
                                    if (Number(this.clientId || 0) > 0 && Number(this.prospectId || 0) > 0) {
                                        alert("Un presupuesto solo puede asociarse a un cliente o a un prospecto, no a ambos.");
                                        return false;
                                    }
                                    if (this.targetType === "client" && Number(this.clientId || 0) <= 0) {
                                        alert("Selecciona un cliente antes de guardar el presupuesto.");
                                        return false;
                                    }
                                    if (this.targetType === "prospect" && Number(this.prospectId || 0) <= 0) {
                                        alert("Selecciona un prospecto antes de guardar el presupuesto.");
                                        return false;
                                    }
                                    return true;
                                },
                                calcBase(r){ return Math.max(0, Number(r.qty||0))*Math.max(0, Number(r.price||0)); },
                                calcDiscount(r){ const st=this.calcBase(r); const pct=Math.min(100,Math.max(0,Number(r.discount||0))); return st*(pct/100); },
                                calcSubtotal(r){ return Math.max(0, this.calcBase(r)-this.calcDiscount(r)); },
                                calcTotal(r){ const st=this.calcSubtotal(r); return st + (st*Math.max(0, Number(r.tax||0))/100); },
                                fmt(v){ return Number(v||0).toLocaleString("es-ES",{minimumFractionDigits:2,maximumFractionDigits:2}); },
                                serialize(){
                                    return this.rows
                                        .map((r)=> String(String(r.concept||"").trim()) + "|" + Number(r.qty||0) + "|" + Number(r.price||0) + "|" + Number(r.tax||0) + "|" + Number(r.discount||0))
                                        .filter((line)=>line.split("|")[0] !== "")
                                        .join("\n");
                                }
                            }'
                            x-init='ensureRows(); window.addEventListener("pp-inline-edit-budget-toggle", (e)=>{ if (Number(e.detail?.id||0) === <?php echo $bid; ?>) open = !open; });'
                            x-show="open"
                            x-transition
                            class="bg-neutral/40"
                        >
                            <td colspan="10" class="p-4">
                                <form method="post" action="router.php?view=propuestas_presupuestos&action=save_budget" hx-post="router.php?view=propuestas_presupuestos&action=save_budget" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3" @submit="$refs.itemsRaw.value = serialize(); if(!$refs.itemsRaw.value){ alert('Añade al menos una línea.'); return false; } if(!validateTarget()){ return false; }">
                                    <input type="hidden" name="id" value="<?php echo $bid; ?>">
                                    <input type="hidden" name="client_id" :value="clientId > 0 ? clientId : 0">
                                    <input type="hidden" name="prospect_id" :value="prospectId > 0 ? prospectId : 0">
                                    <div class="grid grid-cols-1 lg:grid-cols-4 gap-3">
                                        <input name="title" class="<?php echo ui_field_classes('text'); ?>" value="<?php echo s((string) ($b['title'] ?? '')); ?>" required>
                                        <select name="document_label" data-core-select data-core-select-search="false" data-core-select-placeholder="Documento" class="<?php echo ui_field_classes('select'); ?>">
                                            <?php foreach ($documentLabelOptions as $documentLabelOption): ?>
                                                <option value="<?php echo s($documentLabelOption); ?>" <?php echo $budgetDocumentLabel === $documentLabelOption ? 'selected' : ''; ?>><?php echo s($documentLabelOption); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                                            <?php $bstv=(string)($b['status']??'draft'); ?>
                                            <option value="draft" <?php echo $bstv==='draft'?'selected':''; ?>>Borrador</option>
                                            <option value="sent" <?php echo $bstv==='sent'?'selected':''; ?>>Enviado</option>
                                            <option value="accepted" <?php echo $bstv==='accepted'?'selected':''; ?>>Aprobado</option>
                                            <option value="rejected" <?php echo $bstv==='rejected'?'selected':''; ?>>Rechazado</option>
                                            <option value="cancelled" <?php echo $bstv==='cancelled'?'selected':''; ?>>Anulado</option>
                                        </select>
                                        <input name="currency" class="<?php echo ui_field_classes('text'); ?>" value="<?php echo s((string)($b['currency']??'EUR')); ?>">
                                        <input type="text" name="valid_until" data-core-datepicker data-core-datepicker-placeholder="Validez" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>" value="<?php echo s((string)($b['valid_until']??'')); ?>">
                                        <div class="grid grid-cols-[minmax(0,1fr)_120px] gap-2">
                                        <select name="discount_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Descuento global" class="<?php echo ui_field_classes('select'); ?>">
                                            <?php $bDiscType=(string)($b['discount_type']??'none'); ?>
                                            <option value="none" <?php echo $bDiscType==='none'?'selected':''; ?>>Sin descuento global</option>
                                            <option value="percent" <?php echo $bDiscType==='percent'?'selected':''; ?>>Dto. global (%)</option>
                                            <option value="fixed" <?php echo $bDiscType==='fixed'?'selected':''; ?>>Dto. global (€)</option>
                                        </select>
                                        <input type="number" step="0.01" min="0" name="discount_value" class="<?php echo ui_field_classes('text'); ?>" value="<?php echo s((string)($b['discount_value']??'0')); ?>">
                                        </div>
                                        <select x-model="targetType" @change="setTargetType($event.target.value)" class="<?php echo ui_field_classes('select'); ?>">
                                            <option value="none">Sin asociar</option>
                                            <option value="client">Cliente</option>
                                            <option value="prospect">Prospecto</option>
                                        </select>
                                        <div>
                                            <template x-if="targetType === 'client'">
                                                <input type="text" x-model="clientSearch" @input="syncLookup('client', $event.target.value)" @change="syncLookup('client', $event.target.value)" @blur="syncLookup('client', $event.target.value)" list="pp-budget-client-suggestions" autocomplete="off" class="<?php echo ui_field_classes('text'); ?>" placeholder="Buscar cliente...">
                                            </template>
                                            <template x-if="targetType === 'prospect'">
                                                <input type="text" x-model="prospectSearch" @input="syncLookup('prospect', $event.target.value)" @change="syncLookup('prospect', $event.target.value)" @blur="syncLookup('prospect', $event.target.value)" list="pp-budget-prospect-suggestions" autocomplete="off" class="<?php echo ui_field_classes('text'); ?>" placeholder="Buscar prospecto...">
                                            </template>
                                            <template x-if="targetType === 'none'">
                                                <div class="rounded-md border border-dashed border-secondary/20 bg-surface/70 px-3 py-2 text-sm text-secondary">
                                                    El presupuesto queda sin vincular.
                                                </div>
                                            </template>
                                        </div>
                                        <textarea name="description" rows="2" class="lg:col-span-2 <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string)($b['description']??'')); ?></textarea>
                                        <textarea name="footer_terms" rows="3" class="lg:col-span-2 <?php echo ui_field_classes('textarea'); ?>" placeholder="<?php echo s($defaultDocumentTerms); ?>"><?php echo s(trim((string)($b['footer_terms'] ?? '')) !== '' ? (string)$b['footer_terms'] : $defaultDocumentTerms); ?></textarea>
                                    </div>
                                    <div class="space-y-2 rounded-lg border border-secondary/20 p-3">
                                        <template x-for="(row, idx) in rows" :key="idx">
                                            <div class="grid gap-2 rounded-md border border-secondary/10 bg-surface p-2 md:grid-cols-[minmax(180px,2fr)_repeat(4,minmax(82px,1fr))_minmax(90px,1fr)_minmax(90px,1fr)_auto]">
                                                <label class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['concept']); ?></span><input type="text" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model="row.concept" @keydown.enter.prevent="addRow()"></label>
                                                <label class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['qty']); ?></span><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.qty" @keydown.enter.prevent="addRow()"></label>
                                                <label class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['price']); ?></span><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.price" @keydown.enter.prevent="addRow()"></label>
                                                <label class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['discount']); ?></span><input type="number" step="0.01" min="0" max="100" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.discount" @keydown.enter.prevent="addRow()"></label>
                                                <label class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['tax']); ?></span><input type="number" step="0.01" min="0" class="<?php echo ui_field_classes('text', 'sm'); ?>" x-model.number="row.tax" @keydown.enter.prevent="addRow()"></label>
                                                <div class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['subtotal']); ?></span><p class="py-1 text-right font-semibold" x-text="fmt(calcSubtotal(row))"></p></div>
                                                <div class="space-y-1"><span class="label-mono text-[9px] text-secondary"><?php echo s((string) $lineColumnLabels['total']); ?></span><p class="py-1 text-right font-semibold" x-text="fmt(calcTotal(row))"></p></div>
                                                <button type="button" class="btn btn-xs self-end" @click="removeRow(idx)" :disabled="rows.length<=1" aria-label="Eliminar línea">×</button>
                                            </div>
                                        </template>
                                    </div>
                                    <input type="hidden" name="items_raw" x-ref="itemsRaw">
                                    <div class="flex justify-between items-center">
                                        <button type="button" class="btn btn-xs" @click="addRow()">+ Línea</button>
                                        <div class="flex gap-2">
                                            <button type="button" class="btn" @click="open=false">Cerrar</button>
                                            <button type="submit" class="btn btn-primary">Guardar cambios</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        <?php endif; ?>
        <?php endforeach; ?>
        <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
        <?php ob_start(); ?>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Estado</span>
                <select name="status" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($budgetStatusFilterOptions as $statusValue => $statusLabel): ?>
                        <option value="<?php echo s($statusValue); ?>" <?php echo $budgetStatusFilter === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
        <?php ob_start(); ?>
            <?php if ($canCreate || $canEdit): ?>
                <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" @click="colCfgOpen = !colCfgOpen">Editor líneas</button>
            <?php endif; ?>
        <?php $coreListUtilityActionsHtml = trim((string) ob_get_clean()); ?>
        <?php
            // CRMUI-040: sin min-w de tabla; el ancho mínimo real ya lo fijan las columnas (ver
            // ListColumn), que suman ~880px tras compactar estado/fecha/acciones.
            $coreListTableClass = 'w-full text-left border-collapse';
            $coreListTableBodyClass = 'divide-y divide-secondary/10 bg-surface';
            include __DIR__ . '/partials/core_list_complete.php';
        ?>
    </div>
    <?php $coreDocumentExportQuickPreviewId = 'budget-list-quick-preview'; include __DIR__ . '/partials/core_document_export_quick_preview.php'; ?>
    <template x-teleport="body">
    <div x-show="previewOpen" x-transition x-cloak class="fixed inset-0 z-[120] bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
        <article class="w-full max-w-5xl rounded-xl bg-surface border border-secondary/15 shadow-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/15 flex items-center justify-between">
                <div>
                    <h3 class="headline-md text-primary" x-text="preview?.documentLabel || 'Presupuesto'"></h3>
                    <p class="text-sm text-secondary mt-1" x-text="preview?.title || 'Documento'"></p>
                    <p class="text-xs text-secondary mt-1">Referencia #<span x-text="preview?.id || '-'"></span></p>
                </div>
                <button type="button" class="btn btn-xs" @click="previewOpen=false">Cerrar</button>
            </div>
            <div class="p-6 space-y-4 max-h-[70vh] overflow-auto">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                    <div class="rounded-lg border border-secondary/15 p-3"><div class="text-secondary text-xs">Cliente</div><div class="font-semibold" x-text="preview?.client || '-'"></div></div>
                    <div class="rounded-lg border border-secondary/15 p-3"><div class="text-secondary text-xs">Estado</div><div class="font-semibold" x-text="preview?.status || '-'"></div></div>
                    <div class="rounded-lg border border-secondary/15 p-3"><div class="text-secondary text-xs">Importe</div><div class="font-semibold"><span x-text="preview?.total || '0,00'"></span> <span x-text="preview?.currency || 'EUR'"></span></div></div>
                    <div class="rounded-lg border border-secondary/15 p-3"><div class="text-secondary text-xs">Válida hasta</div><div class="font-semibold" x-text="preview?.validUntil || '-'"></div></div>
                </div>
                <div class="rounded-xl border border-secondary/15 bg-neutral/30 p-5 min-h-[300px]">
                    <div class="mb-5 flex items-center gap-3 border-b border-secondary/15 pb-4">
                        <?php if (trim((string) ($business['logo_path'] ?? '')) !== ''): ?>
                            <img src="<?php echo s((string) $business['logo_path']); ?>" alt="Logo negocio" class="h-10 max-w-32 object-contain rounded bg-white p-1 border border-secondary/10">
                        <?php endif; ?>
                        <div>
                            <p class="label-mono text-[9px] text-secondary">Documento comercial</p>
                            <h4 class="font-semibold text-primary">Vista previa del documento</h4>
                        </div>
                    </div>
                    <p class="text-secondary whitespace-pre-wrap" x-text="preview?.description || 'Sin descripción.'"></p>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-secondary border-b border-secondary/15">
                                    <th class="py-2 pr-2"><?php echo s((string) $lineColumnLabels['concept']); ?></th>
                                    <th class="py-2 pr-2"><?php echo s((string) $lineColumnLabels['qty']); ?></th>
                                    <th class="py-2 pr-2"><?php echo s((string) $lineColumnLabels['price']); ?></th>
                                    <th class="py-2 pr-2"><?php echo s((string) $lineColumnLabels['discount']); ?></th>
                                    <th class="py-2 pr-2"><?php echo s((string) $lineColumnLabels['tax']); ?></th>
                                    <th class="py-2 pr-2 text-right"><?php echo s((string) $lineColumnLabels['total']); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(it,idx) in (preview?.items || [])" :key="idx">
                                    <tr class="border-b border-secondary/10">
                                        <td class="py-2 pr-2" x-text="it.concept"></td>
                                        <td class="py-2 pr-2" x-text="it.qty"></td>
                                        <td class="py-2 pr-2" x-text="Number(it.unit_price||0).toLocaleString('es-ES',{minimumFractionDigits:2,maximumFractionDigits:2})"></td>
                                        <td class="py-2 pr-2" x-text="Number(it.line_discount_pct||0).toLocaleString('es-ES',{minimumFractionDigits:2,maximumFractionDigits:2}) + '%'"></td>
                                        <td class="py-2 pr-2" x-text="Number(it.tax_percent||0).toLocaleString('es-ES',{minimumFractionDigits:2,maximumFractionDigits:2}) + '%'"></td>
                                        <td class="py-2 pr-2 text-right font-semibold" x-text="Number(it.line_total||0).toLocaleString('es-ES',{minimumFractionDigits:2,maximumFractionDigits:2})"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 text-sm text-secondary">
                        <span>Descuento total: </span>
                        <strong class="text-primary" x-text="Number(preview?.discountTotal||0).toLocaleString('es-ES',{minimumFractionDigits:2,maximumFractionDigits:2})"></strong>
                        <span x-text="' ' + (preview?.currency || 'EUR')"></span>
                    </div>
                    <div class="mt-5 rounded-lg border border-secondary/15 bg-surface p-4">
                        <h5 class="font-semibold text-primary mb-2">Condiciones</h5>
                        <p class="text-sm text-secondary whitespace-pre-wrap" x-text="preview?.footerTerms || <?php echo s($defaultDocumentTermsJson); ?>"></p>
                    </div>
                </div>
                <div x-show="preview?.docType === 'budget'" x-cloak class="rounded-xl border border-secondary/15 bg-neutral/20 p-5 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h4 class="font-semibold text-primary">Conversación interna</h4>
                            <p class="text-xs text-secondary">Comentarios del equipo sobre cambios, ideas y contexto del presupuesto.</p>
                        </div>
                        <div class="inline-flex items-center gap-2 rounded-full border border-secondary/15 bg-surface px-3 py-1 text-xs text-secondary">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 10h10M7 14h6"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 6.75A2.75 2.75 0 0 1 6.75 4h10.5A2.75 2.75 0 0 1 20 6.75v6.5A2.75 2.75 0 0 1 17.25 16H10l-4.25 3v-3H6.75A2.75 2.75 0 0 1 4 13.25v-6.5Z"/></svg>
                            <span id="pp-budget-thread-count-modal" x-text="preview?.threadCount ?? 0"></span>
                        </div>
                    </div>
                    <div id="pp-budget-thread-list" class="max-h-[240px] overflow-y-auto space-y-2 pr-1 rounded-lg border border-secondary/10 bg-surface/70 p-3"></div>
                    <?php if ($canView): ?>
                    <form id="pp-budget-thread-form" class="grid grid-cols-[40px_1fr] sm:grid-cols-[40px_1fr_auto] gap-2 items-end">
                        <img src="<?php echo s($currentBudgetThreadUserAvatarUrl); ?>" alt="<?php echo s($currentTaskUserName); ?>" class="w-10 h-10 rounded-xs border border-secondary/20 object-cover bg-surface">
                        <textarea id="pp-budget-thread-message" rows="2" maxlength="1200" placeholder="Escribe una nota interna para el equipo..." class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                        <div class="col-span-2 sm:col-span-1 flex justify-end">
                            <button type="submit" id="pp-budget-thread-send" class="<?php echo ui_button_classes('primary', 'md'); ?> crm-mobile-fill">Enviar</button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-secondary/15 flex justify-end gap-2">
                <button type="button" class="btn" @click="window.ppExportProposalPdf(preview)">Exportar PDF</button>
                <button type="button" class="btn" @click="sendOpen = !sendOpen; if (sendOpen) { window.ppPrimeSendDialog($data); }">Enviar</button>
            </div>
            <div class="px-6 pb-5" x-show="sendOpen" x-transition>
                <form method="post" action="router.php?view=propuestas_presupuestos&action=send_document_email" hx-post="router.php?view=propuestas_presupuestos&action=send_document_email" hx-target="#main-content" hx-swap="innerHTML" class="rounded-xl border border-secondary/15 bg-neutral/20 p-4 grid grid-cols-1 md:grid-cols-4 gap-3">
                    <input type="hidden" name="doc_type" :value="preview?.docType || 'proposal'">
                    <input type="hidden" name="id" :value="preview?.id || 0">
                    <div class="md:col-span-2 space-y-1">
                        <label class="label-mono text-[10px] uppercase tracking-tight text-secondary">Destinatario</label>
                        <input name="to_email" x-model="sendEmail" type="email" required placeholder="destinatario@empresa.com" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-2 space-y-1">
                        <label class="label-mono text-[10px] uppercase tracking-tight text-secondary">Asunto</label>
                        <input name="subject" x-model="sendSubject" type="text" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-4 space-y-1">
                        <label class="label-mono text-[10px] uppercase tracking-tight text-secondary">Mensaje</label>
                        <textarea name="message" x-model="sendMessage" rows="7" required class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </div>
                    <div class="md:col-span-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                        Se adjuntará el PDF del documento y, si estaba en borrador, pasará automáticamente a estado <strong>enviado</strong>.
                    </div>
                    <div class="md:col-span-4 flex justify-end">
                        <button type="submit" class="btn btn-primary">Confirmar envío</button>
                    </div>
                </form>
            </div>
        </article>
    </div>
    </template>

</section>
<datalist id="pp-budget-client-suggestions">
    <?php foreach ($budgetClientLookupById as $clientLabel): ?>
        <option value="<?php echo s((string) $clientLabel); ?>"></option>
    <?php endforeach; ?>
</datalist>
<datalist id="pp-budget-prospect-suggestions">
    <?php foreach ($budgetProspectLookupById as $prospectLabel): ?>
        <option value="<?php echo s((string) $prospectLabel); ?>"></option>
    <?php endforeach; ?>
</datalist>
<script>
(function(){
    const ppFlashToast = <?php echo json_encode([
        'ok' => !empty($propuestas_action_result['ok']),
        'error' => (string) ($propuestas_action_result['error'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const mountProposalSelects = (scope) => {
        if (!window.CoreSelect || typeof window.CoreSelect.mount !== "function") return;
        const root = scope instanceof Element ? scope : document;
        window.CoreSelect.mount(root);
    };
    window.ppMountProposalSelects = mountProposalSelects;
    const budgetLookup = {
        client_by_id: <?php echo json_encode($budgetClientLookupById, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        client_by_label: <?php echo json_encode($budgetClientLookupByLabel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        prospect_by_id: <?php echo json_encode($budgetProspectLookupById, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        prospect_by_label: <?php echo json_encode($budgetProspectLookupByLabel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
    };
    const normalizeBudgetLookupKey = (value) => String(value || "").trim().toLocaleLowerCase("es-ES");
    const resolveBudgetLookupId = (entityType, rawValue) => {
        const value = String(rawValue || "").trim();
        if (value === "") return 0;
        const byLabel = entityType === "prospect" ? budgetLookup.prospect_by_label : budgetLookup.client_by_label;
        const exact = Number(byLabel[normalizeBudgetLookupKey(value)] || 0);
        if (exact > 0) return exact;
        const byHash = value.match(/^#?\s*(\d+)\b/u);
        if (byHash && byHash[1]) return Number(byHash[1] || 0);
        const needle = normalizeBudgetLookupKey(value);
        for (const [label, id] of Object.entries(byLabel || {})) {
            if (String(label || "").includes(needle)) return Number(id || 0);
        }
        return 0;
    };
    window.ppResolveBudgetLookupId = resolveBudgetLookupId;
    const budgetThreadMessagesUrl = <?php echo json_encode($budgetThreadMessagesUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const budgetThreadPostUrl = <?php echo json_encode($budgetThreadPostUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const budgetThreadList = document.getElementById('pp-budget-thread-list');
    const budgetThreadForm = document.getElementById('pp-budget-thread-form');
    const budgetThreadMessage = document.getElementById('pp-budget-thread-message');
    const budgetThreadSend = document.getElementById('pp-budget-thread-send');
    let currentBudgetThreadId = 0;
    const resolveAlpineData = (startEl) => {
        let node = startEl instanceof Element ? startEl : null;
        while (node) {
            if (node.__x && node.__x.$data) return node.__x.$data;
            if (Array.isArray(node._x_dataStack) && node._x_dataStack.length > 0) return node._x_dataStack[0];
            node = node.parentElement;
        }
        return null;
    };
    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    const emitProposalBudgetToast = () => {
        if (!ppFlashToast || (!ppFlashToast.ok && !ppFlashToast.error)) return;
        const message = String(ppFlashToast.error || '').trim() || 'Operación realizada correctamente.';
        const type = ppFlashToast.error ? 'error' : 'success';
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type, message });
        }
        const cleanUrl = new URL(window.location.href);
        cleanUrl.searchParams.delete('pp_ok');
        cleanUrl.searchParams.delete('pp_error');
        window.history.replaceState({}, document.title, cleanUrl.toString());
    };
    const ppFormatMoney = (value, currency) => `${Number(value || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency || 'EUR'}`;
    const ppFormatHumanDate = (value) => {
        if (!value) return '';
        const date = new Date(String(value).includes('T') ? String(value) : `${String(value)}T12:00:00`);
        if (Number.isNaN(date.getTime())) return String(value || '');
        return date.toLocaleDateString('es-ES', { day: '2-digit', month: '2-digit', year: 'numeric' });
    };
    const ppBuildSendSubject = (preview) => {
        if (!preview) return 'Documento comercial';
        const label = preview.documentLabel || (preview.docType === 'budget' ? 'Presupuesto' : 'Propuesta');
        const title = String(preview.title || '').trim();
        return `${label} #${preview.id || ''}${title ? ` - ${title}` : ''}`;
    };
    const ppBuildSendMessage = (preview) => {
        if (!preview) return '';
        const label = (preview.documentLabel || (preview.docType === 'budget' ? 'Presupuesto' : 'Propuesta')).toLowerCase();
        const recipient = String(preview.clientName || preview.prospectName || '').trim();
        const validUntil = ppFormatHumanDate(preview.validUntil || '');
        const lines = [
            recipient ? `Hola ${recipient},` : 'Hola,',
            '',
            `Te enviamos adjunto el ${label} #${preview.id || ''}${preview.title ? ` correspondiente a "${preview.title}"` : ''}.`,
            `El importe total es de ${ppFormatMoney(preview.total || 0, preview.currency || 'EUR')}.`,
        ];
        if (validUntil) {
            lines.push(`La validez indicada del documento es hasta el ${validUntil}.`);
        }
        lines.push('Quedamos pendientes de tu revisión.');
        lines.push('');
        lines.push('Gracias.');
        return lines.join('\n');
    };
    window.ppPrimeSendDialog = (alpineData) => {
        if (!alpineData || !alpineData.preview) return;
        const preview = alpineData.preview;
        alpineData.sendEmail = String(alpineData.sendEmail || preview.clientEmail || preview.prospectEmail || '').trim();
        alpineData.sendSubject = String(alpineData.sendSubject || '').trim() || ppBuildSendSubject(preview);
        alpineData.sendMessage = String(alpineData.sendMessage || '').trim() || ppBuildSendMessage(preview);
    };
    const syncBudgetThreadCount = (budgetId, count) => {
        const safeCount = Math.max(0, Number(count || 0));
        document.querySelectorAll(`[data-budget-thread-count="${budgetId}"]`).forEach((node) => {
            node.textContent = String(safeCount);
        });
        const modalCount = document.getElementById('pp-budget-thread-count-modal');
        if (modalCount && currentBudgetThreadId === budgetId) {
            modalCount.textContent = String(safeCount);
        }
    };
    const renderBudgetThreadMessages = (messages) => {
        if (!budgetThreadList) return;
        if (!Array.isArray(messages) || messages.length === 0) {
            budgetThreadList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Sin mensajes todavía. Sé el primero en comentar.</p>';
            return;
        }
        budgetThreadList.innerHTML = messages.map((message) => {
            const mine = Boolean(message.is_me);
            const alignClass = mine ? 'justify-end' : 'justify-start';
            const bubbleClass = mine
                ? 'bg-tertiary text-white border-tertiary/50'
                : 'bg-surface text-primary border-secondary/20';
            const nameLabel = mine ? 'Tú' : escapeHtml(message.user_name || 'Usuario');
            return `
                <div class="flex ${alignClass}">
                    <div class="max-w-[92%] flex items-start gap-2 ${mine ? 'flex-row-reverse' : ''}">
                        <img src="${escapeHtml(message.avatar_url || '')}" alt="${escapeHtml(message.user_name || 'Usuario')}" class="w-7 h-7 rounded-xs border border-secondary/20 object-cover bg-surface">
                        <div class="rounded-md border px-3 py-2 ${bubbleClass}">
                            <p class="label-mono text-[9px] ${mine ? 'text-white/80' : 'text-secondary'}">${nameLabel} · ${escapeHtml(message.created_label || '')}</p>
                            <p class="text-xs mt-1 whitespace-pre-wrap break-words">${escapeHtml(message.message || '')}</p>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
        budgetThreadList.scrollTop = budgetThreadList.scrollHeight;
    };
    const loadBudgetThreadMessages = async (budgetId) => {
        currentBudgetThreadId = Number(budgetId || 0);
        if (!currentBudgetThreadId || !budgetThreadList) return;
        budgetThreadList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Cargando conversación...</p>';
        try {
            const response = await fetch(`${budgetThreadMessagesUrl}&budget_id=${encodeURIComponent(String(currentBudgetThreadId))}`, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();
            if (!payload || payload.ok !== true) {
                throw new Error(payload && payload.error ? payload.error : 'No se pudo cargar la conversación.');
            }
            renderBudgetThreadMessages(Array.isArray(payload.messages) ? payload.messages : []);
            syncBudgetThreadCount(currentBudgetThreadId, Number(payload.thread_count || 0));
        } catch (error) {
            budgetThreadList.innerHTML = `<p class="label-mono text-[9px] text-red-700">${escapeHtml(error.message || 'No se pudo cargar la conversación.')}</p>`;
        }
    };
    window.ppOpenPreviewFromBtn = (el) => {
        try {
            if (!el) return;
            const raw = el.getAttribute("data-preview");
            if (!raw) return;
            const payload = JSON.parse(raw);
            const alpineData = resolveAlpineData(el);
            if (!alpineData) return;
            alpineData.preview = payload;
            alpineData.previewOpen = true;
            alpineData.sendOpen = false;
            alpineData.sendEmail = "";
            alpineData.sendSubject = "";
            alpineData.sendMessage = "";
            if (payload && payload.docType === 'budget' && Number(payload.id || 0) > 0) {
                void loadBudgetThreadMessages(Number(payload.id || 0));
            } else {
                currentBudgetThreadId = 0;
                if (budgetThreadList) {
                    budgetThreadList.innerHTML = '';
                }
            }
        } catch (err) {
            console.error("No se pudo abrir la previsualización:", err);
        }
    };
    window.ppExportPreviewFromBtn = (el) => {
        try {
            if (!el) return;
            const raw = el.getAttribute("data-preview");
            if (!raw) return;
            const payload = JSON.parse(raw);
            window.ppExportProposalPdf(payload);
        } catch (err) {
            console.error("No se pudo exportar el PDF:", err);
            alert("No se pudo exportar el PDF.");
        }
    };
    budgetThreadForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!budgetThreadMessage || !budgetThreadSend || !currentBudgetThreadId) return;
        const message = String(budgetThreadMessage.value || '').trim();
        if (!message) {
            budgetThreadMessage.focus();
            return;
        }
        budgetThreadSend.disabled = true;
        try {
            const payload = new URLSearchParams();
            payload.set('budget_id', String(currentBudgetThreadId));
            payload.set('message', message);
            const response = await fetch(budgetThreadPostUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload.toString(),
            });
            const result = await response.json();
            if (!result || result.ok !== true) {
                throw new Error(result && result.error ? result.error : 'No se pudo enviar el mensaje.');
            }
            budgetThreadMessage.value = '';
            renderBudgetThreadMessages(Array.isArray(result.messages) ? result.messages : []);
            syncBudgetThreadCount(currentBudgetThreadId, Number(result.thread_count || 0));
            const alpineData = resolveAlpineData(budgetThreadForm);
            if (alpineData && alpineData.preview && Number(alpineData.preview.id || 0) === currentBudgetThreadId) {
                alpineData.preview.threadCount = Number(result.thread_count || 0);
            }
        } catch (error) {
            if (window.CorePines) {
                window.CorePines.toast({ type: 'error', message: error.message || 'No se pudo enviar el mensaje.' });
            } else {
                alert(error.message || 'No se pudo enviar el mensaje.');
            }
        } finally {
            budgetThreadSend.disabled = false;
        }
    });

    const statusLabelProposal = {
        draft: "Borrador",
        sent: "Enviada",
        accepted: "Aceptada",
        rejected: "Rechazada",
        cancelled: "Cancelada"
    };
    const statusLabelBudget = {
        draft: "Borrador",
        sent: "Enviado",
        accepted: "Aprobado",
        rejected: "Rechazado",
        cancelled: "Anulado"
    };
    const statusClass = {
        draft: "<?php echo ui_badge_classes('fuchsia', 'soft', 'lg', true); ?>",
        sent: "<?php echo ui_badge_classes('amber', 'soft', 'lg', true); ?>",
        accepted: "<?php echo ui_badge_classes('emerald', 'soft', 'lg', true); ?>",
        rejected: "<?php echo ui_badge_classes('red', 'soft', 'lg', true); ?>",
        cancelled: "<?php echo ui_badge_classes('slate', 'soft', 'lg', true); ?>"
    };
    emitProposalBudgetToast();
    const statusBaseClasses = [
        ...statusClass.draft.split(' '),
        ...statusClass.sent.split(' '),
        ...statusClass.accepted.split(' '),
        ...statusClass.rejected.split(' '),
        ...statusClass.cancelled.split(' ')
    ];
    const loadScriptOnce = (id, src) => new Promise((resolve, reject) => {
        const existing = document.getElementById(id);
        if (existing) {
            if (existing.dataset.loaded === "1") return resolve();
            existing.addEventListener("load", () => resolve(), { once: true });
            existing.addEventListener("error", () => reject(new Error("No se pudo cargar " + src)), { once: true });
            return;
        }
        const s = document.createElement("script");
        s.id = id;
        s.src = src;
        s.async = true;
        s.addEventListener("load", () => { s.dataset.loaded = "1"; resolve(); }, { once: true });
        s.addEventListener("error", () => reject(new Error("No se pudo cargar " + src)), { once: true });
        document.head.appendChild(s);
    });

    const ensurePdfDeps = async () => {
        if (window.jspdf && typeof window.jspdf.jsPDF === "function") return true;
        await loadScriptOnce("pp-jspdf-lib", "assets/vendor/jspdf/jspdf.umd.min.js?v=1");
        await loadScriptOnce("pp-jspdf-autotable-lib", "assets/vendor/jspdf/jspdf.plugin.autotable.min.js?v=1");
        return !!(window.jspdf && typeof window.jspdf.jsPDF === "function");
    };

    window.ppExportProposalPdf = (proposal) => {
        (async () => {
        try {
            if (!proposal) return;
            if (String(proposal.docType || '').toLowerCase() === 'budget' && Number(proposal.id || 0) > 0) {
                if (!window.DocumentTemplateEngine) throw new Error('No se pudo cargar el motor de documentos.');
                await window.DocumentTemplateEngine.open('budget', Number(proposal.id));
                return;
            }
            const business = <?php echo json_encode($business, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
            const loaded = await ensurePdfDeps();
            if (!loaded) {
                alert("No se pudo cargar el motor PDF.");
                return;
            }
            const api = window.jspdf;
            const doc = new api.jsPDF({ unit: "mm", format: "a4" });
            const margin = 14;
            const pageW = doc.internal.pageSize.getWidth();
            const pageH = doc.internal.pageSize.getHeight();
            const contentW = pageW - (margin * 2);
            const brand = [32, 47, 55];
            const accent = [215, 223, 235];
            const soft = [247, 249, 252];
            const textMuted = [96, 109, 128];
            let y = 16;
            doc.setFillColor(248, 250, 253);
            doc.rect(0, 0, pageW, 42, "F");
            doc.setFillColor(brand[0], brand[1], brand[2]);
            doc.rect(margin, 10, 3, 16, "F");
            const bizName = String(business.name || business.legal_name || "Mi negocio");
            const logoPath = String(business.logo_path || "").trim();
            let logoRendered = false;
            if (logoPath !== "") {
                try {
                    const img = new Image();
                    img.crossOrigin = "anonymous";
                    const logoLoaded = await new Promise((resolve) => {
                        img.onload = () => resolve(true);
                        img.onerror = () => resolve(false);
                        img.src = logoPath;
                    });
                    if (logoLoaded) {
                        const canvas = document.createElement("canvas");
                        canvas.width = img.naturalWidth;
                        canvas.height = img.naturalHeight;
                        const ctx = canvas.getContext("2d");
                        if (ctx) {
                            ctx.drawImage(img, 0, 0);
                            const data = canvas.toDataURL("image/png");
                            doc.addImage(data, "PNG", margin + 7, 9, 18, 18);
                            logoRendered = true;
                        }
                    }
                } catch (_) {}
            }
            doc.setFont("helvetica", "bold");
            doc.setTextColor(brand[0], brand[1], brand[2]);
            doc.setFontSize(18);
            doc.text(bizName, margin + (logoRendered ? 29 : 8), 19);
            doc.setFont("helvetica", "normal");
            doc.setFontSize(9);
            const rightTop = [];
            if (business.tax_id) rightTop.push("NIF/CIF: " + String(business.tax_id));
            if (business.phone) rightTop.push("Tel: " + String(business.phone));
            if (business.email) rightTop.push(String(business.email));
            if (business.website) rightTop.push(String(business.website));
            if (rightTop.length > 0) {
                doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
                doc.text(rightTop.join("  |  "), pageW - margin, 18, { align: "right" });
            }
            doc.setDrawColor(accent[0], accent[1], accent[2]);
            doc.line(margin, 33, pageW - margin, 33);
            y = 46;
            doc.setFont("helvetica", "bold");
            doc.setTextColor(brand[0], brand[1], brand[2]);
            doc.setFontSize(23);
            doc.text(String(proposal.documentLabel || "Presupuesto"), margin, y);
            y += 5;
            doc.setFont("helvetica", "normal");
            doc.setFontSize(10);
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            doc.text(String(proposal.title || "Documento comercial"), margin, y + 3);
            y += 10;
            doc.setFillColor(soft[0], soft[1], soft[2]);
            doc.roundedRect(margin, y, contentW, 24, 4, 4, "F");
            doc.setDrawColor(accent[0], accent[1], accent[2]);
            doc.roundedRect(margin, y, contentW, 24, 4, 4, "S");
            doc.setFont("helvetica", "bold");
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            doc.setFontSize(8);
            doc.text("REFERENCIA", margin + 5, y + 7);
            doc.text("CLIENTE", margin + 62, y + 7);
            doc.text("VÁLIDA HASTA", pageW - margin - 44, y + 7);
            doc.setFont("helvetica", "normal");
            doc.setFontSize(10);
            doc.setTextColor(brand[0], brand[1], brand[2]);
            doc.text("#" + String(proposal.id || "-"), margin + 5, y + 15);
            doc.text(String(proposal.client || "Sin vincular"), margin + 62, y + 15);
            doc.text(String(proposal.validUntil || "-"), pageW - margin - 44, y + 15);
            y += 32;
            const desc = String(proposal.description || "").trim();
            if (desc !== "") {
                doc.setFillColor(252, 252, 253);
                const split = doc.splitTextToSize(desc, contentW - 12);
                const descHeight = Math.max(16, split.length * 4.5 + 10);
                doc.roundedRect(margin, y, contentW, descHeight, 4, 4, "F");
                doc.setDrawColor(accent[0], accent[1], accent[2]);
                doc.roundedRect(margin, y, contentW, descHeight, 4, 4, "S");
                doc.setFont("helvetica", "bold");
                doc.setFontSize(8);
                doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
                doc.text("DESCRIPCIÓN / ALCANCE", margin + 6, y + 7);
                doc.setFont("helvetica", "normal");
                doc.setFontSize(10);
                doc.setTextColor(brand[0], brand[1], brand[2]);
                doc.text(split, margin + 6, y + 14);
                y += descHeight + 8;
            }
            const body = Array.isArray(proposal.items) ? proposal.items.map((it) => [
                String(it.concept || ""),
                String(it.qty ?? ""),
                Number(it.unit_price || 0).toLocaleString("es-ES", { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                Number(it.line_discount_pct || 0).toLocaleString("es-ES", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + "%",
                Number(it.tax_percent || 0).toLocaleString("es-ES", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + "%",
                Number(it.line_total || 0).toLocaleString("es-ES", { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
            ]) : [];
            if (typeof doc.autoTable === "function") {
                doc.autoTable({
                    startY: y,
                    head: [[
                        <?php echo json_encode((string) $lineColumnLabels['concept'], JSON_UNESCAPED_UNICODE); ?>,
                        <?php echo json_encode((string) $lineColumnLabels['qty'], JSON_UNESCAPED_UNICODE); ?>,
                        <?php echo json_encode((string) $lineColumnLabels['price'], JSON_UNESCAPED_UNICODE); ?>,
                        <?php echo json_encode((string) $lineColumnLabels['discount'], JSON_UNESCAPED_UNICODE); ?>,
                        <?php echo json_encode((string) $lineColumnLabels['tax'], JSON_UNESCAPED_UNICODE); ?>,
                        <?php echo json_encode((string) $lineColumnLabels['total'], JSON_UNESCAPED_UNICODE); ?>
                    ]],
                    body: body,
                    styles: { font: "helvetica", fontSize: 9, cellPadding: { top: 3, right: 3, bottom: 3, left: 3 }, textColor: brand, lineColor: [230, 235, 242], lineWidth: 0.2 },
                    headStyles: { fillColor: brand, textColor: 255, fontStyle: "bold" },
                    alternateRowStyles: { fillColor: [249, 251, 253] },
                    columnStyles: { 1: { halign: "center", cellWidth: 18 }, 2: { halign: "right", cellWidth: 26 }, 3: { halign: "right", cellWidth: 24 }, 4: { halign: "right", cellWidth: 24 }, 5: { halign: "right", cellWidth: 24 } },
                    margin: { left: margin, right: margin }
                });
                y = (doc.lastAutoTable && doc.lastAutoTable.finalY) ? doc.lastAutoTable.finalY + 8 : y + 8;
            }
            doc.setFillColor(brand[0], brand[1], brand[2]);
            doc.roundedRect(pageW - margin - 62, y, 62, 18, 4, 4, "F");
            doc.setFont("helvetica", "bold");
            doc.setFontSize(8);
            doc.setTextColor(220, 227, 236);
            doc.text("TOTAL", pageW - margin - 56, y + 6);
            doc.setFontSize(16);
            doc.setTextColor(255, 255, 255);
            doc.text(String(proposal.total || "0,00") + " " + String(proposal.currency || "EUR"), pageW - margin - 6, y + 13, { align: "right" });
            y += 26;
            const terms = String(proposal.footerTerms || <?php echo $defaultDocumentTermsJson; ?> || "").trim();
            if (terms !== "") {
                if (y > 235) {
                    doc.addPage();
                    y = 18;
                }
                doc.setFillColor(252, 252, 253);
                const termsLines = doc.splitTextToSize(terms, contentW - 12);
                const termsHeight = Math.max(20, termsLines.length * 4.2 + 12);
                doc.roundedRect(margin, y, contentW, termsHeight, 4, 4, "F");
                doc.setDrawColor(accent[0], accent[1], accent[2]);
                doc.roundedRect(margin, y, contentW, termsHeight, 4, 4, "S");
                doc.setFont("helvetica", "bold");
                doc.setTextColor(brand[0], brand[1], brand[2]);
                doc.setFontSize(13);
                doc.text("Condiciones", margin + 6, y + 8);
                doc.setFont("helvetica", "normal");
                doc.setFontSize(9);
                doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
                doc.text(termsLines, margin + 6, y + 15);
            }
            doc.setDrawColor(230, 234, 241);
            doc.line(margin, pageH - 20, pageW - margin, pageH - 20);
            doc.setFont("helvetica", "normal");
            doc.setFontSize(9);
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            const footerLeft = [];
            if (business.legal_name) footerLeft.push(String(business.legal_name));
            if (business.address) footerLeft.push(String(business.address));
            if (business.tax_id) footerLeft.push("NIF/CIF " + String(business.tax_id));
            if (footerLeft.length > 0) {
                doc.text(footerLeft.join(" · "), margin, pageH - 14);
            }
            doc.text(String(proposal.documentLabel || "Documento comercial"), pageW - margin, pageH - 14, { align: "right" });
            const fileName = "presupuesto-" + String(proposal.id || "sin-id") + ".pdf";
            doc.save(fileName);
        } catch (e) {
            console.error(e);
            alert("No se pudo generar el PDF.");
        }
        })();
    };

    const bindInlineStatus = () => {
        const root = document.querySelector('section[x-data]');
        if (!root || root.dataset.ppStatusBound === "1") return;
        root.dataset.ppStatusBound = "1";
        root.addEventListener("change", async (ev) => {
            const el = ev.target;
            if (!(el instanceof HTMLSelectElement)) return;
            if (!el.matches("select[data-status-select='1']")) return;
            const proposalId = Number(el.getAttribute("data-proposal-id") || 0);
            const budgetId = Number(el.getAttribute("data-budget-id") || 0);
            const status = String(el.value || "");
            const isBudget = budgetId > 0;
            const entityId = isBudget ? budgetId : proposalId;
            if (entityId <= 0 || status === "") return;
            const oldText = el.options[el.selectedIndex] ? el.options[el.selectedIndex].text : "";
            el.disabled = true;
            try {
                const form = new URLSearchParams();
                form.set("id", String(entityId));
                form.set("status", status);
                const res = await fetch(`router.php?view=propuestas_presupuestos&action=${isBudget ? "update_budget_status" : "update_proposal_status"}`, {
                    method: "POST",
                    headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
                    body: form.toString(),
                    credentials: "same-origin"
                });
                const json = await res.json();
                if (!json || !json.ok) throw new Error((json && json.error) ? String(json.error) : "No se pudo actualizar");
                const tr = el.closest(isBudget ? "tr[data-budget-row='1']" : "tr[data-proposal-row='1']");
                if (tr) tr.setAttribute("data-status", status);
                statusBaseClasses.forEach((c) => el.classList.remove(c));
                String(statusClass[status] || "").split(" ").forEach((c) => { if (c) el.classList.add(c); });
                const currentOpt = Array.from(el.options).find((o) => o.value === status);
                if (currentOpt) currentOpt.text = (isBudget ? statusLabelBudget[status] : statusLabelProposal[status]) || oldText;
            } catch (e) {
                alert(e && e.message ? e.message : "No se pudo cambiar el estado");
            } finally {
                el.disabled = false;
            }
        });
    };
    const initCreateTagify = () => {
        if (!window.CoreTagify || typeof window.Tagify !== "function") return;
        const root = document.querySelector("section[x-data]");
        if (!root) return;
        const clientInput = root.querySelector('input[x-ref="clientTagify"]');
        const prospectInput = root.querySelector('input[x-ref="prospectTagify"]');
        const clientHidden = root.querySelector('input[x-ref="clientId"]');
        const prospectHidden = root.querySelector('input[x-ref="prospectId"]');
        if (clientInput && !clientInput._ppTagifyInit) {
            const wl = <?php echo json_encode(array_map(static fn($c) => ['value' => (string)($c['name'] ?? ''), 'id' => (int)($c['id'] ?? 0)], $clients), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const t = window.CoreTagify.initInput(clientInput, { whitelist: wl, maxTags: 1, tagTextProp: "value", dropdownEnabled: 0 });
            if (t) {
                clientInput._ppTagifyInit = true;
                clientInput._ppTagify = t;
                t.on("add", (e) => { const id = Number((e.detail?.data?.id ?? 0)); if (clientHidden) clientHidden.value = id > 0 ? String(id) : "0"; });
                t.on("remove", () => { if (clientHidden) clientHidden.value = "0"; });
            }
        }
        if (prospectInput && !prospectInput._ppTagifyInit) {
            const wl = <?php echo json_encode(array_map(static fn($p) => ['value' => (string)($p['name'] ?? ''), 'id' => (int)($p['id'] ?? 0)], $prospects), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const t = window.CoreTagify.initInput(prospectInput, { whitelist: wl, maxTags: 1, tagTextProp: "value", dropdownEnabled: 0 });
            if (t) {
                prospectInput._ppTagifyInit = true;
                prospectInput._ppTagify = t;
                t.on("add", (e) => { const id = Number((e.detail?.data?.id ?? 0)); if (prospectHidden) prospectHidden.value = id > 0 ? String(id) : "0"; });
                t.on("remove", () => { if (prospectHidden) prospectHidden.value = "0"; });
            }
        }
        const budgetClientInput = root.querySelector('input[x-ref="budgetClientTagify"]');
        const budgetProspectInput = root.querySelector('input[x-ref="budgetProspectTagify"]');
        const budgetClientHidden = root.querySelector('input[x-ref="budgetClientId"]');
        const budgetProspectHidden = root.querySelector('input[x-ref="budgetProspectId"]');
        if (budgetClientInput && !budgetClientInput._ppTagifyInit) {
            const wl = <?php echo json_encode(array_map(static fn($c) => ['value' => (string)($c['name'] ?? ''), 'id' => (int)($c['id'] ?? 0)], $clients), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const t = window.CoreTagify.initInput(budgetClientInput, { whitelist: wl, maxTags: 1, tagTextProp: "value", dropdownEnabled: 0 });
            if (t) {
                budgetClientInput._ppTagifyInit = true;
                budgetClientInput._ppTagify = t;
                t.on("add", (e) => { const id = Number((e.detail?.data?.id ?? 0)); if (budgetClientHidden) budgetClientHidden.value = id > 0 ? String(id) : "0"; });
                t.on("remove", () => { if (budgetClientHidden) budgetClientHidden.value = "0"; });
            }
        }
        if (budgetProspectInput && !budgetProspectInput._ppTagifyInit) {
            const wl = <?php echo json_encode(array_map(static fn($p) => ['value' => (string)($p['name'] ?? ''), 'id' => (int)($p['id'] ?? 0)], $prospects), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const t = window.CoreTagify.initInput(budgetProspectInput, { whitelist: wl, maxTags: 1, tagTextProp: "value", dropdownEnabled: 0 });
            if (t) {
                budgetProspectInput._ppTagifyInit = true;
                budgetProspectInput._ppTagify = t;
                t.on("add", (e) => { const id = Number((e.detail?.data?.id ?? 0)); if (budgetProspectHidden) budgetProspectHidden.value = id > 0 ? String(id) : "0"; });
                t.on("remove", () => { if (budgetProspectHidden) budgetProspectHidden.value = "0"; });
            }
        }
    };
    window.ppInitBudgetTagify = initCreateTagify;
    mountProposalSelects(document);
    bindInlineStatus();
    initCreateTagify();
    document.body.addEventListener("htmx:afterSwap", (ev) => mountProposalSelects(ev.target instanceof Element ? ev.target : document));
    document.body.addEventListener("htmx:afterSwap", bindInlineStatus);
    document.body.addEventListener("htmx:afterSwap", initCreateTagify);
})();
</script>
