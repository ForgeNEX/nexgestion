<?php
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

require_once __DIR__ . '/../src/Tickets/ticket_reads.php';

$actionOk = null;
$actionError = null;
if (isset($ticket_action_result) && is_array($ticket_action_result)) {
    $actionOk = $ticket_action_result['ok'] ?? false;
    $actionError = $ticket_action_result['error'] ?? null;
}

$tickets = [];
$ticketTags = [];
$ticketTagAssignments = [];
$ticketContactMap = [];

$currentTicketUserId = (int) ($_SESSION['user_id'] ?? 0);
$ticketSearch = trim((string) ($_GET['q'] ?? ''));
$ticketStatusFilter = strtolower(trim((string) ($_GET['status_filter'] ?? '')));
if (!in_array($ticketStatusFilter, ['', 'open', 'answered_customer', 'answered_staff', 'closed'], true)) {
    $ticketStatusFilter = '';
}
$ticketDateFromRaw = trim((string) ($_GET['date_from'] ?? ''));
$ticketDateToRaw = trim((string) ($_GET['date_to'] ?? ''));
$ticketDateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ticketDateFromRaw) === 1 ? $ticketDateFromRaw : '';
$ticketDateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ticketDateToRaw) === 1 ? $ticketDateToRaw : '';
$ticketUnreadOnly = (string) ($_GET['unread_only'] ?? '') === '1';
$ticketProspectFilter = max(0, (int) ($_GET['prospect_id'] ?? 0));
$ticketClientFilter = max(0, (int) ($_GET['client_id'] ?? 0));
// CRMUI-100 / MD4-100: Tickets deja de tener una vista de dashboard dedicada.
// Su vista operativa es la lista y `modo` resuelve siempre a `lista`, de modo
// que `modo=dashboard`, un `modo` vacío o cualquier otro valor son aliases
// compatibles que aterrizan aquí sin perder el resto de la URL (`q`,
// `status_filter`, `date_from`, `date_to`, `unread_only`, `prospect_id`,
// `client_id`, `tag_ids`, `sort`, `page` y `per_page` se siguen leyendo arriba).
$ticketMode = 'lista';
$ticketPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($ticketPerPage, [10, 25, 50, 100], true)) {
    $ticketPerPage = 25;
}
$ticketPage = max(1, (int) ($_GET['page'] ?? 1));
$ticketTotal = 0;
$ticketPages = 1;
$ticketFilterParams = [];
$ticketFilterWhere = [];
$ticketsProspectJoinAvailable = false;

$gridViewDefaults = [
    'sort' => 'created_desc',
    'columns' => ['seleccion'=>true,'id'=>true,'asunto'=>true,'remitente'=>true,'etiquetas'=>true,'estado'=>true,'fecha'=>true,'accion'=>true],
];
$gridView = $gridViewDefaults;
if ($currentTicketUserId > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => $currentTicketUserId,
            ':setting_key' => 'tickets_grid_view_v1',
        ]);
        $gridRaw = (string) ($gridStmt->fetchColumn() ?: '');
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $savedSort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($savedSort, ['created_desc', 'created_asc', 'status_asc', 'id_desc'], true)) {
                    $gridView['sort'] = $savedSort;
                }
                $savedColumns = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($gridViewDefaults['columns']) as $columnKey) {
                    if (array_key_exists($columnKey, $savedColumns)) {
                        $gridView['columns'][$columnKey] = (bool) $savedColumns[$columnKey];
                    }
                }
            }
        }
    } catch (Throwable) {
        $gridView = $gridViewDefaults;
    }
}

$ticketSort = strtolower(trim((string) ($_GET['sort'] ?? ($gridView['sort'] ?? 'created_desc'))));
$ticketSortOptions = [
    'created_desc' => 'Recientes',
    'created_asc' => 'Antiguos',
    'status_asc' => 'Estado',
    'id_desc' => 'ID desc',
];
if (!array_key_exists($ticketSort, $ticketSortOptions)) {
    $ticketSort = 'created_desc';
}

$ticketTags = [];
$ticketTagAssignments = [];
try {
    $tagStmt = $pdo->query('SELECT id, name, color FROM ticket_tags ORDER BY name ASC');
    $ticketTags = $tagStmt ? $tagStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable) {
    $ticketTags = [];
}
$ticketTagOptions = [];
foreach ($ticketTags as $ticketTag) {
    $tagId = (int) ($ticketTag['id'] ?? 0);
    if ($tagId > 0) {
        $ticketTagOptions[(string) $tagId] = (string) ($ticketTag['name'] ?? ('Etiqueta ' . $tagId));
    }
}
$requestedTicketTagIds = $_GET['tag_ids'] ?? [];
if (!is_array($requestedTicketTagIds)) {
    $requestedTicketTagIds = [$requestedTicketTagIds];
}
$ticketTagFilterIds = array_values(array_unique(array_filter(
    array_map(static fn(mixed $value): int => (int) $value, $requestedTicketTagIds),
    static fn(int $value): bool => $value > 0 && array_key_exists((string) $value, $ticketTagOptions)
)));

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $prospectColumnStmt = $pdo->query("PRAGMA table_info(mod_tickets)");
        $ticketColumns = $prospectColumnStmt ? ($prospectColumnStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $hasProspectColumn = false;
        foreach ($ticketColumns as $columnRow) {
            if (strtolower((string) ($columnRow['name'] ?? '')) === 'prospect_id') {
                $hasProspectColumn = true;
                break;
            }
        }
        $prospectsTableStmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
        $prospectsTableStmt->execute([':table' => 'prospects']);
        $hasProspectsTable = (bool) $prospectsTableStmt->fetchColumn();
        $ticketsProspectJoinAvailable = $hasProspectColumn && $hasProspectsTable;
    } else {
        $prospectColumnStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = 'mod_tickets'
              AND column_name = 'prospect_id'
        ");
        $prospectColumnStmt->execute();
        $hasProspectColumn = (int) ($prospectColumnStmt->fetchColumn() ?: 0) > 0;

        $prospectsTableStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = 'prospects'
        ");
        $prospectsTableStmt->execute();
        $hasProspectsTable = (int) ($prospectsTableStmt->fetchColumn() ?: 0) > 0;
        $ticketsProspectJoinAvailable = $hasProspectColumn && $hasProspectsTable;
    }
} catch (Throwable) {
    $ticketsProspectJoinAvailable = false;
}

try {
    $readsEnabled = tickets_reads_table_exists($pdo);
    if ($ticketSearch !== '') {
        $ticketFilterWhere[] = '(t.subject LIKE :q_subject OR t.guest_name LIKE :q_guest_name OR t.guest_email LIKE :q_guest_email OR t.guest_phone LIKE :q_guest_phone OR c.name LIKE :q_client_name OR c.email LIKE :q_client_email OR c.phone LIKE :q_client_phone)';
        $ticketSearchPattern = '%' . $ticketSearch . '%';
        $ticketFilterParams[':q_subject'] = $ticketSearchPattern;
        $ticketFilterParams[':q_guest_name'] = $ticketSearchPattern;
        $ticketFilterParams[':q_guest_email'] = $ticketSearchPattern;
        $ticketFilterParams[':q_guest_phone'] = $ticketSearchPattern;
        $ticketFilterParams[':q_client_name'] = $ticketSearchPattern;
        $ticketFilterParams[':q_client_email'] = $ticketSearchPattern;
        $ticketFilterParams[':q_client_phone'] = $ticketSearchPattern;
    }
    if (in_array($ticketStatusFilter, ['open', 'answered_customer', 'answered_staff', 'closed'], true)) {
        $ticketFilterWhere[] = 't.status = :status_filter';
        $ticketFilterParams[':status_filter'] = $ticketStatusFilter;
    }
    if ($ticketDateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ticketDateFrom)) {
        $ticketFilterWhere[] = 'DATE(t.created_at) >= :date_from';
        $ticketFilterParams[':date_from'] = $ticketDateFrom;
    }
    if ($ticketDateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ticketDateTo)) {
        $ticketFilterWhere[] = 'DATE(t.created_at) <= :date_to';
        $ticketFilterParams[':date_to'] = $ticketDateTo;
    }
    if ($ticketUnreadOnly && $readsEnabled) {
        $ticketFilterWhere[] = '(r.read_at IS NULL OR t.updated_at > r.read_at)';
    }
    if ($ticketProspectFilter > 0 && $ticketsProspectJoinAvailable && $ticketClientFilter > 0) {
        $ticketFilterWhere[] = '(t.prospect_id = :prospect_filter OR t.client_id = :client_filter)';
        $ticketFilterParams[':prospect_filter'] = $ticketProspectFilter;
        $ticketFilterParams[':client_filter'] = $ticketClientFilter;
    } elseif ($ticketProspectFilter > 0 && $ticketsProspectJoinAvailable) {
        $ticketFilterWhere[] = 't.prospect_id = :prospect_filter';
        $ticketFilterParams[':prospect_filter'] = $ticketProspectFilter;
    } elseif ($ticketClientFilter > 0) {
        $ticketFilterWhere[] = 't.client_id = :client_filter';
        $ticketFilterParams[':client_filter'] = $ticketClientFilter;
    }
    foreach ($ticketTagFilterIds as $tagFilterIndex => $tagFilterId) {
        $tagAlias = 'ticket_tag_filter_' . $tagFilterIndex;
        $tagParameter = ':tag_filter_' . $tagFilterIndex;
        $ticketFilterWhere[] = "EXISTS (SELECT 1 FROM ticket_tag_assignments {$tagAlias} WHERE {$tagAlias}.ticket_id = t.id AND {$tagAlias}.tag_id = {$tagParameter})";
        $ticketFilterParams[$tagParameter] = $tagFilterId;
    }

    $ticketWhereSql = $ticketFilterWhere ? ('WHERE ' . implode(' AND ', $ticketFilterWhere)) : '';
    $countSql = "
        SELECT COUNT(*)
        FROM mod_tickets t
        LEFT JOIN clients c ON t.client_id = c.id
    ";
    if ($readsEnabled) {
        $countSql .= "
        LEFT JOIN ticket_staff_reads r ON r.ticket_id = t.id AND r.user_id = :count_user_id
        ";
    }
    if ($ticketsProspectJoinAvailable) {
        $countSql .= "
        LEFT JOIN prospects p ON t.prospect_id = p.id
        ";
    }
    $countSql .= "
        {$ticketWhereSql}
    ";
    $countStmt = $pdo->prepare($countSql);
    if ($readsEnabled) {
        $countStmt->bindValue(':count_user_id', $currentTicketUserId, PDO::PARAM_INT);
    }
    foreach ($ticketFilterParams as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $ticketTotal = (int) ($countStmt->fetchColumn() ?: 0);
    $ticketPages = max(1, (int) ceil($ticketTotal / max(1, $ticketPerPage)));
    $ticketPage = min($ticketPage, $ticketPages);
    $ticketOffset = ($ticketPage - 1) * $ticketPerPage;

    $sql = "
        SELECT t.id, t.subject, t.status, t.created_at, t.updated_at, t.client_id, t.created_by_user_id,
               " . ($ticketsProspectJoinAvailable ? "t.prospect_id" : "NULL AS prospect_id") . ", t.owner_assignment_source, t.owner_assignment_note,
               t.guest_name, t.guest_email, t.guest_phone,
               c.name AS client_name, c.email AS client_email, c.phone AS client_phone," .
               ($ticketsProspectJoinAvailable
                   ? " p.name AS prospect_name, p.email AS prospect_email, p.phone AS prospect_phone,"
                   : " NULL AS prospect_name, NULL AS prospect_email, NULL AS prospect_phone,") . "
               u.name AS owner_name,
               COALESCE(tm.message_count, 0) AS message_count";
    if ($readsEnabled) {
        $sql .= ", r.read_at AS staff_read_at";
    } else {
        $sql .= ", NULL AS staff_read_at";
    }
    $sql .= "
        FROM mod_tickets t
        LEFT JOIN clients c ON t.client_id = c.id
    ";
    if ($ticketsProspectJoinAvailable) {
        $sql .= "
        LEFT JOIN prospects p ON t.prospect_id = p.id";
    }
    $sql .= "
        LEFT JOIN (
            SELECT ticket_id, COUNT(*) AS message_count
            FROM mod_ticket_messages
            GROUP BY ticket_id
        ) tm ON tm.ticket_id = t.id
        LEFT JOIN users u ON u.id = t.created_by_user_id";
    if ($readsEnabled) {
        $sql .= "
        LEFT JOIN ticket_staff_reads r ON r.ticket_id = t.id AND r.user_id = :user_id";
    }
    $ticketOrderBy = match ($ticketSort) {
        'created_asc' => 't.created_at ASC, t.id ASC',
        'status_asc' => 't.status ASC, t.created_at DESC, t.id DESC',
        'id_desc' => 't.id DESC',
        default => 't.created_at DESC, t.id DESC',
    };
    $sql .= "
        {$ticketWhereSql}
        ORDER BY {$ticketOrderBy}
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($ticketFilterParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    if ($readsEnabled) {
        $stmt->bindValue(':user_id', $currentTicketUserId, PDO::PARAM_INT);
    }
    $stmt->bindValue(':limit', $ticketPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $ticketOffset, PDO::PARAM_INT);
    $stmt->execute();
    $tickets = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

} catch (Throwable $e) {
    $actionError = 'Error al cargar los tickets.';
}

try {
    $asStmt = $pdo->query('SELECT a.ticket_id, a.tag_id, t.name, t.color FROM ticket_tag_assignments a INNER JOIN ticket_tags t ON t.id = a.tag_id');
    foreach (($asStmt ? $asStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $tid = (int) ($row['ticket_id'] ?? 0);
        if (!isset($ticketTagAssignments[$tid])) $ticketTagAssignments[$tid] = [];
        $ticketTagAssignments[$tid][] = ['id' => (int) $row['tag_id'], 'name' => (string) $row['name'], 'color' => (string) $row['color']];
    }
} catch (Throwable $e) {
    $ticketTagAssignments = [];
}

$emails = [];
$phones = [];
$ticketContextRows = [];
foreach ($tickets as $t) {
    $tid = (int) ($t['id'] ?? 0);
    if ($tid <= 0 || isset($ticketContextRows[$tid])) {
        continue;
    }
    $ticketContextRows[$tid] = $t;
}
foreach ($ticketContextRows as $t) {
    $email = strtolower(trim((string) ($t['client_email'] ?? $t['guest_email'] ?? '')));
    $phone = trim((string) ($t['client_phone'] ?? $t['guest_phone'] ?? ''));
    if ($email !== '') $emails[$email] = true;
    if ($phone !== '') $phones[$phone] = true;
}

$clientByEmail = [];
$clientByPhone = [];
$prospectByEmail = [];
$prospectByPhone = [];
try {
    if (!empty($emails)) {
        $keys = array_keys($emails);
        $pl = implode(',', array_fill(0, count($keys), '?'));
        $q = $pdo->prepare("SELECT id, name, email, phone FROM clients WHERE LOWER(email) IN ($pl)");
        $q->execute($keys);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $clientByEmail[strtolower(trim((string) $r['email']))] = $r;
        $q = $pdo->prepare("SELECT id, name, email, phone FROM prospects WHERE LOWER(email) IN ($pl)");
        $q->execute($keys);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $prospectByEmail[strtolower(trim((string) $r['email']))] = $r;
    }
    if (!empty($phones)) {
        $keys = array_keys($phones);
        $pl = implode(',', array_fill(0, count($keys), '?'));
        $q = $pdo->prepare("SELECT id, name, email, phone FROM clients WHERE phone IN ($pl)");
        $q->execute($keys);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $clientByPhone[trim((string) $r['phone'])] = $r;
        $q = $pdo->prepare("SELECT id, name, email, phone FROM prospects WHERE phone IN ($pl)");
        $q->execute($keys);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $prospectByPhone[trim((string) $r['phone'])] = $r;
    }
} catch (Throwable $e) {}

foreach ($ticketContextRows as $t) {
    $tid = (int) ($t['id'] ?? 0);
    $name = trim((string) ($t['prospect_name'] ?? $t['client_name'] ?? $t['guest_name'] ?? 'Desconocido'));
    $email = strtolower(trim((string) ($t['prospect_email'] ?? $t['client_email'] ?? $t['guest_email'] ?? '')));
    $phone = trim((string) ($t['prospect_phone'] ?? $t['client_phone'] ?? $t['guest_phone'] ?? ''));
    $match = null;
    if ((int) ($t['prospect_id'] ?? 0) > 0) $match = ['entity' => 'prospect', 'id' => (int) $t['prospect_id']];
    elseif ((int) ($t['client_id'] ?? 0) > 0) $match = ['entity' => 'client', 'id' => (int) $t['client_id']];
    elseif ($email !== '' && isset($clientByEmail[$email])) $match = ['entity' => 'client', 'id' => (int) $clientByEmail[$email]['id']];
    elseif ($phone !== '' && isset($clientByPhone[$phone])) $match = ['entity' => 'client', 'id' => (int) $clientByPhone[$phone]['id']];
    elseif ($email !== '' && isset($prospectByEmail[$email])) $match = ['entity' => 'prospect', 'id' => (int) $prospectByEmail[$email]['id']];
    elseif ($phone !== '' && isset($prospectByPhone[$phone])) $match = ['entity' => 'prospect', 'id' => (int) $prospectByPhone[$phone]['id']];
    $ticketContactMap[$tid] = ['name' => $name, 'email' => $email, 'phone' => $phone, 'match' => $match];
}

$kpiTotal = count($tickets);
$kpiOpen = 0;
$kpiAnsweredCustomer = 0;
$kpiAnsweredStaff = 0;
$kpiClosed = 0;
try {
    $aggSql = "
        SELECT
            SUM(CASE WHEN t.status = 'open' THEN 1 ELSE 0 END) AS open_count,
            SUM(CASE WHEN t.status = 'answered_customer' THEN 1 ELSE 0 END) AS answered_customer_count,
            SUM(CASE WHEN t.status = 'answered_staff' THEN 1 ELSE 0 END) AS answered_staff_count,
            SUM(CASE WHEN t.status = 'closed' THEN 1 ELSE 0 END) AS closed_count
        FROM mod_tickets t
        LEFT JOIN clients c ON t.client_id = c.id
    ";
    if ($readsEnabled) {
        $aggSql .= "
        LEFT JOIN ticket_staff_reads r ON r.ticket_id = t.id AND r.user_id = :agg_user_id
        ";
    }
    $aggSql .= " " . ($ticketFilterWhere ? ('WHERE ' . implode(' AND ', $ticketFilterWhere)) : '');
    $aggStmt = $pdo->prepare($aggSql);
    if ($readsEnabled) {
        $aggStmt->bindValue(':agg_user_id', $currentTicketUserId, PDO::PARAM_INT);
    }
    foreach ($ticketFilterParams as $key => $value) {
        $aggStmt->bindValue($key, $value);
    }
    $aggStmt->execute();
    $aggRow = $aggStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $kpiTotal = $ticketTotal;
    $kpiOpen = (int) ($aggRow['open_count'] ?? 0);
    $kpiAnsweredCustomer = (int) ($aggRow['answered_customer_count'] ?? 0);
    $kpiAnsweredStaff = (int) ($aggRow['answered_staff_count'] ?? 0);
    $kpiClosed = (int) ($aggRow['closed_count'] ?? 0);
} catch (Throwable $e) {
    $kpiTotal = count($tickets);
    foreach ($tickets as $ticketRow) {
        $kpiStatus = (string) ($ticketRow['status'] ?? 'closed');
        if ($kpiStatus === 'open') {
            $kpiOpen++;
        } elseif ($kpiStatus === 'answered_customer') {
            $kpiAnsweredCustomer++;
        } elseif ($kpiStatus === 'answered_staff') {
            $kpiAnsweredStaff++;
        } else {
            $kpiClosed++;
        }
    }
}
// ---------------------------------------------------------------------------
// MD4-100: mini dashboard de área. Los cinco KPI agregados arriba —calculados
// con los filtros activos— alimentan un catálogo de cinco bloques del que el
// área muestra cuatro. El dominio conserva cálculo, formato y destino; el
// partial compartido sólo compone slots, editor y persistencia.
// ---------------------------------------------------------------------------
// Contexto que un bloque conserva al filtrar por estado: cambiar de estado no
// puede perder la búsqueda, el rango de fechas, las etiquetas ni el ámbito de
// entidad que la lista ya tiene aplicados.
$ticketKpiContextParams = ['view' => 'tickets', 'modo' => 'lista'];
if ($ticketSearch !== '') {
    $ticketKpiContextParams['q'] = $ticketSearch;
}
if ($ticketDateFrom !== '') {
    $ticketKpiContextParams['date_from'] = $ticketDateFrom;
}
if ($ticketDateTo !== '') {
    $ticketKpiContextParams['date_to'] = $ticketDateTo;
}
if ($ticketUnreadOnly) {
    $ticketKpiContextParams['unread_only'] = '1';
}
if ($ticketProspectFilter > 0) {
    $ticketKpiContextParams['prospect_id'] = (string) $ticketProspectFilter;
}
if ($ticketClientFilter > 0) {
    $ticketKpiContextParams['client_id'] = (string) $ticketClientFilter;
}
if ($ticketTagFilterIds !== []) {
    $ticketKpiContextParams['tag_ids'] = array_map(static fn (int $tagId): string => (string) $tagId, $ticketTagFilterIds);
}
$ticketKpiContextQuery = http_build_query($ticketKpiContextParams);
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$ticketKpiCard = static function (string $id, string $label, int $value, string $tone, string $statusQuery) use ($ticketKpiContextQuery): array {
    $query = $ticketKpiContextQuery . ($statusQuery !== '' ? '&' . $statusQuery : '');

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
$ticketMiniDashboardCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'visibles' => ['label' => 'Visibles', 'card' => $ticketKpiCard('visibles', 'Visibles', $kpiTotal, 'neutral', '')],
    'nuevos' => ['label' => 'Nuevos', 'card' => $ticketKpiCard('nuevos', 'Nuevos', $kpiOpen, 'neutral', 'status_filter=open')],
    'pendientes_staff' => ['label' => 'Pendientes de staff', 'card' => $ticketKpiCard('pendientes_staff', 'Pendientes de staff', $kpiAnsweredCustomer, 'neutral', 'status_filter=answered_customer')],
    'respondidos' => ['label' => 'Respondidos', 'card' => $ticketKpiCard('respondidos', 'Respondidos', $kpiAnsweredStaff, 'neutral', 'status_filter=answered_staff')],
    'cerrados' => ['label' => 'Cerrados', 'card' => $ticketKpiCard('cerrados', 'Cerrados', $kpiClosed, 'neutral', 'status_filter=closed')],
];
// Cuatro slots iniciales según el inventario del plan; «Respondidos» queda como
// alternativa seleccionable dentro del mismo catálogo de cinco.
$ticketMiniDashboardDefaults = ['visibles', 'nuevos', 'pendientes_staff', 'cerrados'];
$ticketsListAdminUrl = 'admin.php?view=tickets&modo=lista';
$ticketsListRouterUrl = 'router.php?view=tickets&modo=lista';
$ticketsUnreadAdminUrl = 'admin.php?view=tickets&modo=lista&unread_only=1';
$ticketsUnreadRouterUrl = 'router.php?view=tickets&modo=lista&unread_only=1';
?>
<div class="space-y-4">
    <?php ob_start(); ?>
        <a href="<?php echo s($ticketUnreadOnly ? $ticketsListAdminUrl : $ticketsUnreadAdminUrl); ?>" hx-get="<?php echo s($ticketUnreadOnly ? $ticketsListRouterUrl : $ticketsUnreadRouterUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s($ticketUnreadOnly ? $ticketsListAdminUrl : $ticketsUnreadAdminUrl); ?>" class="crm-mobile-fill inline-flex items-center justify-center px-4 h-10 rounded-md border label-mono text-[10px] shadow-xs <?php echo $ticketUnreadOnly ? 'bg-amber-100 border-amber-300 text-amber-900' : 'bg-amber-50 border-amber-200/80 text-amber-800'; ?>"><?php echo $ticketUnreadOnly ? 'Ver todos' : 'Solo sin leer'; ?></a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'tickets';
        $moduleHeroTitle = 'Tickets y leads';
        $moduleHeroDescription = 'Bandeja operativa de tickets con filtros, orden, etiquetas y acciones masivas.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php
        // MD4-100: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="tickets"]`, porque el compositor
        // CoreList gobierna su propio interior y prohíbe estructura del dominio
        // dentro de él.
        //
        // `scope` estrena identidad (`tickets_mini`) en vez de reutilizar
        // `tickets_dashboard`: las filas que ese scope guarda en `core_layouts`
        // describen la geometría GridStack de seis widgets (`kpi_resumen`,
        // `estado_distribucion`, …) que aquí ya no existen. Un scope nuevo hace
        // que ninguna cuenta arrastre coordenadas ni ids muertos, sin depender
        // sólo del filtrado por catálogo de `LayoutEngine::resolveSelection()`,
        // y deja intactas las filas antiguas por si hubiera que auditarlas.
        $coreMiniDashboard = [
            'container_id' => 'tickets-mini-dashboard',
            'scope' => 'tickets_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Tickets',
            'catalog' => $ticketMiniDashboardCatalog,
            'default_ids' => $ticketMiniDashboardDefaults,
            'pdo' => $pdo,
            'user_id' => $currentTicketUserId,
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>
    <?php ob_start(); ?>
        <label class="inline-flex h-10 items-center gap-2 rounded-md border border-secondary/20 bg-surface px-3 label-mono text-[10px] text-primary">
            <input type="checkbox" id="tickets-bulk-select-all" data-core-list-bulk-select-all class="<?php echo ui_field_classes('choice'); ?>">
            Seleccionar página
        </label>
        <button type="button" id="tickets-bulk-select-filtered" data-core-list-bulk-select-filtered class="hidden <?php echo ui_button_classes('secondary', 'md'); ?>" <?php echo $ticketTotal > count($tickets) ? '' : 'disabled'; ?>>
            Seleccionar los <?php echo (int) $ticketTotal; ?> resultados
        </button>
        <button type="button" id="tickets-tags-manage-btn" title="Gestionar etiquetas" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
            Gestionar etiquetas
        </button>
        <div id="tickets-bulk-actions" data-core-list-bulk-bar class="hidden flex flex-wrap items-center gap-2">
            <span id="tickets-bulk-scope" data-core-list-bulk-scope class="label-mono text-[10px] text-secondary" aria-live="polite"></span>
            <button type="button" data-bulk-ticket-action="mark_read" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Marcar leído</button>
            <button type="button" data-bulk-ticket-action="mark_unread" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Marcar no leído</button>
            <button type="button" data-bulk-ticket-action="close" class="h-10 rounded-md border border-amber-300/50 bg-amber-50 px-3 label-mono text-[10px] text-amber-900">Cerrar</button>
            <button type="button" data-bulk-ticket-action="reopen" class="h-10 rounded-md border border-emerald-300/50 bg-emerald-50 px-3 label-mono text-[10px] text-emerald-900">Reabrir</button>
            <button type="button" id="tickets-bulk-delete-btn" class="<?php echo ui_button_classes('danger', 'md'); ?>">
                Borrar
                <span id="tickets-bulk-selection-count" data-core-list-bulk-count class="hidden min-w-5 rounded-full px-1.5 py-0.5 text-[9px] <?php echo ui_badge_skin_classes('danger', 'solid'); ?>">0</span>
            </button>
        </div>
    <?php
        $coreListModeNavHtml = trim((string) ob_get_clean());
        $coreListModeNavId = 'tickets-domain-actions';
        $coreListModeNavClass = 'rounded-lg border border-secondary/10 bg-surface p-3';
        $coreListModeNavAttributes = ['data-core-list-mode-nav-scope' => 'tickets'];
        ob_start();
        include __DIR__ . '/partials/core_list_mode_nav.php';
        $coreListModeNavHtml = trim((string) ob_get_clean());
    ?>
    <?php ob_start(); ?>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Estado</span>
                <select name="status_filter" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <option value="">Todos</option>
                    <option value="open" <?php echo $ticketStatusFilter === 'open' ? 'selected' : ''; ?>>Nuevo</option>
                    <option value="answered_customer" <?php echo $ticketStatusFilter === 'answered_customer' ? 'selected' : ''; ?>>Pendiente staff</option>
                    <option value="answered_staff" <?php echo $ticketStatusFilter === 'answered_staff' ? 'selected' : ''; ?>>Respondido</option>
                    <option value="closed" <?php echo $ticketStatusFilter === 'closed' ? 'selected' : ''; ?>>Cerrado</option>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Desde</span>
                <input type="text" name="date_from" value="<?php echo s($ticketDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Hasta</span>
                <input type="text" name="date_to" value="<?php echo s($ticketDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Etiquetas</span>
                <select name="tag_ids[]" multiple data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Todas las etiquetas" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($ticketTags as $ticketTag): ?>
                        <?php $ticketTagId = (int) ($ticketTag['id'] ?? 0); ?>
                        <option value="<?php echo $ticketTagId; ?>" <?php echo in_array($ticketTagId, $ticketTagFilterIds, true) ? 'selected' : ''; ?>><?php echo s((string) ($ticketTag['name'] ?? 'Etiqueta')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
                <?php foreach ($tickets as $t): $tid=(int)$t['id']; $contact=$ticketContactMap[$tid]??['name'=>'-','email'=>'','phone'=>'','match'=>null]; $assigned=$ticketTagAssignments[$tid]??[]; 
                    $status = (string) ($t['status'] ?? 'closed');
                    $staffReadAt = trim((string) ($t['staff_read_at'] ?? ''));
                    $updatedAt = trim((string) ($t['updated_at'] ?? $t['created_at'] ?? ''));
                    $isUnread = $staffReadAt === '' || ($updatedAt !== '' && strtotime($updatedAt) > strtotime($staffReadAt));
                    $ownerName = trim((string) ($t['owner_name'] ?? ''));
                    $ownerAssignmentSource = trim((string) ($t['owner_assignment_source'] ?? ''));
                    $ownerAssignmentNote = trim((string) ($t['owner_assignment_note'] ?? ''));
                    $ownerAssignmentLabel = match ($ownerAssignmentSource) {
                        'imap_rule' => 'Regla IMAP',
                        'client_history' => 'Histórico',
                        'default_fallback' => 'Fallback',
                        default => '',
                    };
                    $statusTextMap = ['open' => 'Nuevo', 'answered_customer' => 'Respondió cliente', 'answered_staff' => 'Respondido', 'closed' => 'Cerrado'];
                    $statusColorMap = ['open' => 'emerald', 'answered_customer' => 'amber', 'answered_staff' => 'indigo', 'closed' => 'slate'];
                    $statusText = $statusTextMap[$status] ?? 'Cerrado';
                    $statusClass = ui_badge_classes($statusColorMap[$status] ?? 'slate', 'soft', 'sm');
                ?>
                    <tr data-core-list-row="<?php echo $tid; ?>" data-sort-id="<?php echo $tid; ?>" data-ticket-unread="<?php echo $isUnread ? '1' : '0'; ?>" data-sort-status="<?php echo s($status); ?>" data-sort-created="<?php echo s((string)($t['created_at'] ?? '')); ?>" data-ticket-tag-ids="<?php echo s(implode(',', array_map(static fn(array $it): string => (string) ((int) ($it['id'] ?? 0)), $assigned))); ?>">
                        <td data-grid-col="seleccion" data-core-list-column="seleccion" class="px-3 py-3 align-top text-center"><input type="checkbox" data-core-list-bulk-select class="<?php echo ui_field_classes('choice'); ?>" value="<?php echo $tid; ?>" aria-label="Seleccionar ticket <?php echo $tid; ?>"></td>
                        <td data-grid-col="id" data-core-list-column="id" class="px-4 py-3"><span data-core-list-cell="identifier">#<?php echo $tid; ?></span></td>
                        <td data-grid-col="asunto" data-core-list-column="asunto" class="px-4 py-3 align-top">
                            <div class="flex min-w-0 items-start gap-2 cursor-pointer hover:text-accent transition-colors" data-ticket-view="<?php echo $tid; ?>" title="Ver ticket">
                                <span class="mt-1.5 inline-block w-2 h-2 shrink-0 rounded-full bg-tertiary <?php echo $isUnread ? '' : 'opacity-0'; ?>" title="No leído"></span>
                                <div class="min-w-0">
                                    <span class="block min-w-0 whitespace-normal break-words [overflow-wrap:anywhere] <?php echo $isUnread ? 'font-bold text-primary' : 'font-medium text-primary'; ?>"><?php echo s((string)$t['subject']); ?></span>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                            <i data-core-icon="messages-square" class="w-2.5 h-2.5"></i>
                                            <?php echo (int) ($t['message_count'] ?? 0); ?> mensajes
                                        </span>
                                    </div>
                                    <?php if ($ownerName !== '' || $ownerAssignmentLabel !== ''): ?>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <?php if ($ownerName !== ''): ?>
                                                <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                    <i data-core-icon="user-round" class="w-2.5 h-2.5"></i>
                                                    <?php echo s($ownerName); ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($ownerAssignmentLabel !== ''): ?>
                                                <span class="<?php echo ui_badge_classes('sky', 'soft', 'sm'); ?> gap-1" title="<?php echo s($ownerAssignmentNote !== '' ? $ownerAssignmentNote : $ownerAssignmentLabel); ?>">
                                                    <i data-core-icon="route" class="w-2.5 h-2.5"></i>
                                                    <?php echo s($ownerAssignmentLabel); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td data-grid-col="remitente" data-core-list-column="remitente" class="px-4 py-3 align-top">
                            <?php if (!empty($contact['match']['entity']) && (int) ($contact['match']['id'] ?? 0) > 0): ?>
                                <?php
                                $contactEntity = (string) ($contact['match']['entity'] ?? '');
                                $contactEntityId = (int) ($contact['match']['id'] ?? 0);
                                $contactRouterUrl = $contactEntity === 'client'
                                    ? 'router.php?view=clientes&modo=detalle&id=' . $contactEntityId
                                    : 'router.php?view=prospectos&modo=detalle&id=' . $contactEntityId;
                                $contactAdminUrl = $contactEntity === 'client'
                                    ? 'admin.php?view=clientes&modo=detalle&id=' . $contactEntityId
                                    : 'admin.php?view=prospectos&modo=detalle&id=' . $contactEntityId;
                                ?>
                                <a href="<?php echo s($contactAdminUrl); ?>" hx-get="<?php echo s($contactRouterUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s($contactAdminUrl); ?>" class="block max-w-full whitespace-normal break-words text-left underline decoration-dotted [overflow-wrap:anywhere]" data-core-hover-card="1" data-hover-entity-type="<?php echo s($contactEntity === 'client' ? 'client' : 'prospect'); ?>" data-hover-entity-id="<?php echo $contactEntityId; ?>"><?php echo s((string) $contact['name']); ?></a>
                            <?php else: ?>
                                <button type="button" class="block max-w-full whitespace-normal break-words text-left underline decoration-dotted [overflow-wrap:anywhere]" data-ticket-contact data-ticket-id="<?php echo $tid; ?>" data-contact-name="<?php echo s((string)$contact['name']); ?>" data-contact-email="<?php echo s((string)$contact['email']); ?>" data-contact-phone="<?php echo s((string)$contact['phone']); ?>" data-contact-entity="<?php echo s((string)($contact['match']['entity']??'')); ?>" data-contact-entity-id="<?php echo (int)($contact['match']['id']??0); ?>"><?php echo s((string)$contact['name']); ?></button>
                            <?php endif; ?>
                        </td>
                        <td data-grid-col="etiquetas" data-core-list-column="etiquetas" class="px-4 py-3">
                            <div class="flex flex-wrap gap-1 mb-1" data-auto-animate="1" data-ticket-tags-chips data-ticket-id="<?php echo $tid; ?>"></div>
                            <button type="button" data-ticket-tags-btn data-ticket-id="<?php echo $tid; ?>" data-ticket-assigned-tag-ids="<?php echo s(implode(',', array_map(static fn(array $it): string => (string) ((int) ($it['id'] ?? 0)), $assigned))); ?>" class="w-7 h-7 rounded-md border border-secondary/20 text-xs bg-neutral inline-flex items-center justify-center" title="Editar etiquetas">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
                            </button>
                        </td>
                        <td data-grid-col="estado" data-core-list-column="estado" class="px-4 py-3">
                            <span class="<?php echo $statusClass; ?>"><?php echo s($statusText); ?></span>
                        </td>
                        <td data-grid-col="fecha" data-core-list-column="fecha" class="px-4 py-3"><div data-core-list-cell="meta" data-core-list-cell-variant="datetime"><p data-core-list-cell="primary"><?php echo s(date('d/m/Y', strtotime((string)$t['created_at']))); ?></p><p data-core-list-cell="secondary"><?php echo s(date('H:i', strtotime((string)$t['created_at']))); ?></p></div></td>
                        <td data-grid-col="accion" data-core-list-column="accion" class="px-4 py-3 text-right">
                            <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-ticket-menu-btn data-ticket-id="<?php echo $tid; ?>">Acciones</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
    <?php
        $coreListRowsHtml = trim((string) ob_get_clean());
        $ticketColumns = [
            new ListColumn('seleccion', 'Selección', static fn(array $row): string => '', true, 'center', 'w-20', configurable: false),
            new ListColumn('id', 'ID', static fn(array $row): string => '', (bool) ($gridView['columns']['id'] ?? true), 'left', 'w-24', sortValues: ['desc' => 'id_desc']),
            new ListColumn('asunto', 'Asunto', static fn(array $row): string => '', (bool) ($gridView['columns']['asunto'] ?? true)),
            new ListColumn('remitente', 'Remitente', static fn(array $row): string => '', (bool) ($gridView['columns']['remitente'] ?? true)),
            new ListColumn('etiquetas', 'Etiquetas', static fn(array $row): string => '', (bool) ($gridView['columns']['etiquetas'] ?? true)),
            new ListColumn('estado', 'Estado', static fn(array $row): string => '', (bool) ($gridView['columns']['estado'] ?? true), sortValues: ['asc' => 'status_asc']),
            new ListColumn('fecha', 'Fecha', static fn(array $row): string => '', (bool) ($gridView['columns']['fecha'] ?? true), sortValues: ['asc' => 'created_asc', 'desc' => 'created_desc']),
            new ListColumn('accion', 'Acción', static fn(array $row): string => '', (bool) ($gridView['columns']['accion'] ?? true), 'right'),
        ];
        // `$ticketMode` es siempre `lista`: la navegación de la lista normaliza
        // el alias `modo=dashboard` en la URL que empuja al historial.
        $coreListBaseParams = ['view' => 'tickets', 'modo' => $ticketMode];
        if ($ticketUnreadOnly) {
            $coreListBaseParams['unread_only'] = '1';
        }
        if ($ticketProspectFilter > 0) {
            $coreListBaseParams['prospect_id'] = (string) $ticketProspectFilter;
        }
        if ($ticketClientFilter > 0) {
            $coreListBaseParams['client_id'] = (string) $ticketClientFilter;
        }
        $coreListDefinition = new ListDefinition(
            'tickets',
            'Bandeja de tickets',
            $ticketColumns,
            [
                new ListFilter('status_filter', 'Estado', 'select', [
                    'open' => 'Nuevo',
                    'answered_customer' => 'Pendiente staff',
                    'answered_staff' => 'Respondido',
                    'closed' => 'Cerrado',
                ]),
                new ListFilter('date_from', 'Desde', 'date'),
                new ListFilter('date_to', 'Hasta', 'date'),
                new ListFilter('tag_ids', 'Etiquetas', 'select', $ticketTagOptions, true),
            ],
            search: ListSearch::server('q', 'Asunto, remitente, email, teléfono...', ['subject', 'guest.name', 'guest.email', 'guest.phone', 'client.name', 'client.email', 'client.phone'], 400),
            sort: new ListSort($ticketSortOptions, 'created_desc'),
            pagination: ListPagination::paged([10, 25, 50, 100], 25),
            navigation: new ListNavigation(
                'router.php?' . http_build_query($coreListBaseParams),
                'admin.php?' . http_build_query($coreListBaseParams)
            ),
            surface: new ListSurface('tickets', 'tickets-grid-columns-v2', contractVersion: 'v2')
        );
        $coreListState = new ListState(
            search: $ticketSearch,
            filters: [
                'status_filter' => $ticketStatusFilter,
                'date_from' => $ticketDateFrom,
                'date_to' => $ticketDateTo,
                'tag_ids' => $ticketTagFilterIds,
            ],
            sort: $ticketSort,
            page: $ticketPage,
            perPage: $ticketPerPage
        );
        $coreListResult = new ListResult($tickets, $ticketTotal, 'No hay tickets con los filtros actuales.');
        // CRMUI-040: sin min-w fijo; columnas flexibles + celdas compuestas (id/fecha) caben en 1280px sin scroll forzado.
        $coreListTableClass = 'w-full text-left border-collapse';
        $coreListTableBodyAttributes = ['id' => 'tickets-grid-body', 'data-auto-animate' => '1'];
        $coreListSurfaceExtraAttributes = ['data-core-list-bulk-total' => (string) $ticketTotal];
        include __DIR__ . '/partials/core_list_complete.php';
    ?>
</div>
<div id="tickets-tags-modal" class="fixed inset-0 z-[80] hidden items-end sm:items-center justify-center bg-black/35 p-0 sm:p-4"><div class="w-full max-w-none sm:max-w-xl h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-white p-4 space-y-3 overflow-auto"><div class="flex items-center justify-between"><h3 class="font-bold">Etiquetas de tickets</h3><button type="button" data-close-tags-modal>Cerrar</button></div><form id="tickets-create-tag-form" class="grid grid-cols-1 sm:grid-cols-[1fr_120px_auto] gap-2"><input type="text" id="tickets-create-tag-input" name="name" required placeholder="Etiqueta (usa coma para varias)" class="<?php echo ui_field_classes('text'); ?>"><input type="color" name="color" value="#3B82F6" class="h-10 <?php echo ui_field_classes('color'); ?>"><button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Crear</button></form><div data-auto-animate="1" class="max-h-[calc(100dvh-180px)] sm:max-h-72 overflow-auto space-y-2"><?php foreach($ticketTags as $tg): ?><div class="flex flex-col sm:flex-row sm:items-center gap-2" data-tag-row="<?php echo (int)$tg['id']; ?>"><input type="text" value="<?php echo s((string)$tg['name']); ?>" data-tag-name class="flex-1 <?php echo ui_field_classes('text', 'md', 'auto'); ?>"><input type="color" value="<?php echo s((string)$tg['color']); ?>" data-tag-color class="w-full sm:w-16 <?php echo ui_field_classes('color', 'md', 'auto'); ?>"><div class="flex gap-2"><button type="button" data-save-tag="<?php echo (int)$tg['id']; ?>" class="flex-1 sm:flex-none px-2 h-9 rounded-md border text-xs">Guardar</button><button type="button" data-delete-tag="<?php echo (int)$tg['id']; ?>" class="<?php echo ui_button_classes('danger', 'md'); ?> flex-1 sm:flex-none">Eliminar</button></div></div><?php endforeach; ?></div></div></div>
<div id="ticket-contact-modal" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center bg-black/35 p-0 sm:p-4"><div class="w-full max-w-none sm:max-w-lg h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-white p-4 space-y-3 overflow-auto"><div class="flex items-center justify-between"><h3 class="font-bold">Perfil remitente</h3><button type="button" data-close-contact-modal>Cerrar</button></div><div class="text-sm space-y-1"><p><strong>Nombre:</strong> <span id="contact-name"></span></p><p><strong>Email:</strong> <span id="contact-email"></span></p><p><strong>Teléfono:</strong> <span id="contact-phone"></span></p><p><strong>Tipo:</strong> <span id="contact-type"></span></p></div><div class="flex flex-wrap gap-2" id="contact-actions"></div></div></div>
<div id="tickets-kpis-data-store" class="hidden">
   <span id="tickets-kpi-total"><?php echo (int) $kpiTotal; ?></span>
   <span id="tickets-kpi-open"><?php echo (int) $kpiOpen; ?></span>
   <span id="tickets-kpi-answered-customer"><?php echo (int) $kpiAnsweredCustomer; ?></span>
   <span id="tickets-kpi-answered-staff"><?php echo (int) $kpiAnsweredStaff; ?></span>
   <span id="tickets-kpi-closed"><?php echo (int) $kpiClosed; ?></span>
</div>
<div id="ticket-actions-popover" class="hidden fixed z-[70] min-w-[200px] bg-surface border border-secondary/20 rounded-lg shadow-xl text-left p-1">
    <button type="button" id="ticket-action-view" class="w-full text-left px-3 py-2 rounded-md text-xs hover:bg-neutral/50">Ver ticket</button>
    <button type="button" id="ticket-action-convert-lead" class="w-full text-left px-3 py-2 rounded-md text-xs hover:bg-neutral/50">Convertir a lead</button>
    <button type="button" id="ticket-action-link-email" class="w-full text-left px-3 py-2 rounded-md text-xs hover:bg-neutral/50">Asociar tickets por email</button>
    <button type="button" id="ticket-action-close" class="w-full text-left px-3 py-2 rounded-md text-xs hover:bg-neutral/50">Cerrar ticket</button>
    <button type="button" id="ticket-action-reopen" class="w-full text-left px-3 py-2 rounded-md text-xs hover:bg-neutral/50">Reabrir ticket</button>
    <button type="button" id="ticket-action-delete" class="w-full text-left px-3 py-2 rounded-md text-xs text-red-600 hover:bg-red-50">Eliminar ticket</button>
</div>
<script>
(function(){
if(window.CoreSelect && typeof window.CoreSelect.mount === 'function'){
  window.CoreSelect.mount(document);
}
const postAction=async(a,p)=>{const fd=new FormData();Object.keys(p||{}).forEach(k=>fd.append(k,String(p[k]??'')));const r=await fetch(`router.php?view=tickets&action=${encodeURIComponent(a)}&ajax=1`,{method:'POST',body:fd});const d=await r.json().catch(()=>({ok:false,error:'Respuesta inválida'}));if(!d.ok) throw new Error(d.error||'Operación fallida');return d;};
const refreshTicketsView=()=>{
  const params=new URLSearchParams(window.location.search);
  params.set('view','tickets');
  params.set('modo','lista');
  const query=params.toString();
  const routerUrl=`router.php?${query}`;
  const adminUrl=`admin.php?${query}`;
  if(typeof window.crmReloadMainContent==='function'){
    window.crmReloadMainContent(routerUrl,adminUrl);
  }else if(window.htmx){
    window.htmx.ajax('GET',routerUrl,{target:'#main-content',swap:'innerHTML'});
    window.history?.pushState?.({},'',adminUrl);
  }else{
    window.location.href=adminUrl;
  }
};
const toast=(type,message)=>{if(window.CorePines&&typeof window.CorePines.toast==='function'){window.CorePines.toast({type,message});return;}console[type==='error'?'error':'log'](message);};
const applyContactBinding=(button,entity,id)=>{if(!(button instanceof HTMLElement))return;button.dataset.contactEntity=String(entity||'');button.dataset.contactEntityId=String(Number(id||0));button.dataset.hoverEntityType=entity==='client'?'client':(entity==='prospect'?'prospect':'');button.dataset.hoverEntityId=String(Number(id||0));};
const applyContactBindingByEmail=(email,entity,id)=>{const normalized=String(email||'').trim().toLowerCase();if(normalized==='')return;document.querySelectorAll('[data-ticket-contact]').forEach((btn)=>{const rowEmail=String(btn.getAttribute('data-contact-email')||'').trim().toLowerCase();if(rowEmail===normalized)applyContactBinding(btn,entity,id);});};
// Los tonos salen de la escala de estado del dominio, no de matices de color
// elegidos aqui. Cada llamada va dentro de etiqueta PHP y entre comillas:
// estamos en zona de script y una llamada sin resolver reventaria el arranque.
const ticketStatusMeta={
  open:{text:'Nuevo',className:'<?php echo ui_badge_state_classes('ticket', 'open', 'soft', 'sm'); ?>'},
  answered_customer:{text:'Respondió cliente',className:'<?php echo ui_badge_state_classes('ticket', 'answered_customer', 'soft', 'sm'); ?>'},
  answered_staff:{text:'Respondido',className:'<?php echo ui_badge_state_classes('ticket', 'answered_staff', 'soft', 'sm'); ?>'},
  closed:{text:'Cerrado',className:'<?php echo ui_badge_state_classes('ticket', 'closed', 'soft', 'sm'); ?>'}
};
const kpiByStatus={
  open:'tickets-kpi-open',
  answered_customer:'tickets-kpi-answered-customer',
  answered_staff:'tickets-kpi-answered-staff',
  closed:'tickets-kpi-closed'
};
const tagsCatalog=<?php echo json_encode(array_values(array_map(static fn(array $t): array => ['id'=>(int)($t['id'] ?? 0),'name'=>(string)($t['name'] ?? ''),'color'=>(string)($t['color'] ?? '#3B82F6')], $ticketTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const tagsById=new Map(tagsCatalog.map((t)=>[Number(t.id||0),t]));
const normalizeTagColor=(value)=>{const raw=String(value||'').trim();if(/^#[0-9a-f]{6}$/i.test(raw))return raw;if(/^#[0-9a-f]{3}$/i.test(raw))return '#'+raw.slice(1).split('').map((part)=>part+part).join('');return '#3B82F6';};
const ticketBulkFilteredFilters=<?php echo json_encode(['q'=>$ticketSearch,'status_filter'=>$ticketStatusFilter,'date_from'=>$ticketDateFrom,'date_to'=>$ticketDateTo,'tag_ids'=>$ticketTagFilterIds,'unread_only'=>$ticketUnreadOnly ? '1' : '','prospect_id'=>$ticketProspectFilter,'client_id'=>$ticketClientFilter], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const bulkDeleteBtn=document.getElementById('tickets-bulk-delete-btn');
const ticketsListRoot=document.querySelector('[data-core-list="tickets"]');
const currentBulkSelection=()=>window.CoreList?.getBulkSelection?.(ticketsListRoot)||{scope:'page',ids:[],count:0};
const selectedTicketIds=()=>currentBulkSelection().ids.map((id)=>Number(id)).filter((id)=>id>0);
const clearTicketBulkSelection=()=>window.CoreList?.clearBulkSelection?.(ticketsListRoot);
const getRowAssignedTags=(ticketId)=>{const row=document.querySelector(`tr[data-sort-id="${ticketId}"]`);if(!row)return[];return String(row.getAttribute('data-ticket-tag-ids')||'').split(',').map((v)=>Number(v)).filter((v)=>v>0);};
const setRowAssignedTags=(ticketId,ids)=>{const row=document.querySelector(`tr[data-sort-id="${ticketId}"]`);if(!row)return;row.setAttribute('data-ticket-tag-ids',ids.join(','));const opener=document.querySelector(`[data-ticket-tags-btn][data-ticket-id="${ticketId}"]`);if(opener)opener.setAttribute('data-ticket-assigned-tag-ids',ids.join(','));};
const setTicketRowStatus=(ticketId,status)=>{
  const row=document.querySelector(`tr[data-sort-id="${ticketId}"]`);
  if(!row)return false;
  const next=String(status||'closed');
  const meta=ticketStatusMeta[next]||ticketStatusMeta.closed;
  row.setAttribute('data-sort-status',next);
  const badge=row.querySelector('td[data-grid-col="estado"] span');
  if(badge){
    badge.className=meta.className;
    badge.textContent=meta.text;
  }
  return true;
};
const setTicketRowReadState=(ticketId,isUnread)=>{
  const row=document.querySelector(`tr[data-sort-id="${ticketId}"]`);
  if(!row)return false;
  const unread=!!isUnread;
  row.setAttribute('data-ticket-unread',unread?'1':'0');
  const titleWrap=row.querySelector('td[data-grid-col="asunto"] [data-ticket-view]');
  const subject=row.querySelector('td[data-grid-col="asunto"] span.block');
  let dot=row.querySelector('[title="No leído"]');
  if(unread && !dot && titleWrap){
    dot=document.createElement('span');
    dot.className='mt-1.5 inline-block w-2 h-2 shrink-0 rounded-full bg-tertiary';
    dot.title='No leído';
    titleWrap.insertBefore(dot,titleWrap.firstChild||null);
  }
  if(dot){
    dot.classList.toggle('opacity-0',!unread);
  }
  if(subject){
    subject.classList.toggle('font-bold',unread);
    subject.classList.toggle('font-medium',!unread);
  }
  return true;
};
const removeTicketRow=(ticketId)=>{
  const row=document.querySelector(`tr[data-sort-id="${ticketId}"]`);
  if(!row)return false;
  row.remove();
  window.CoreList?.syncBulkSelection?.(ticketsListRoot);
  return true;
};
const readKpi=(id)=>{
  const node=document.getElementById(id);
  if(!(node instanceof HTMLElement))return 0;
  const current=parseInt(String(node.textContent||'0'),10);
  return Number.isFinite(current)?Math.max(0,current):0;
};
// `#tickets-kpis-data-store` sigue siendo la única fuente de verdad de los
// contadores; el mini dashboard es su presentación. Tras una acción masiva, un
// cierre o un borrado se actualiza el almacén y el bloque refleja exactamente
// ese número, sin recalcularlo ni duplicarlo.
const miniDashboardRoot=document.getElementById('tickets-mini-dashboard');
const kpiCardByStore={
  'tickets-kpi-total':'visibles',
  'tickets-kpi-open':'nuevos',
  'tickets-kpi-answered-customer':'pendientes_staff',
  'tickets-kpi-answered-staff':'respondidos',
  'tickets-kpi-closed':'cerrados'
};
const kpiNumberFormat=new Intl.NumberFormat('es-ES');
const syncKpiCard=(id)=>{
  const cardId=kpiCardByStore[id];
  if(!cardId||!miniDashboardRoot)return;
  const region=miniDashboardRoot.querySelector(`[data-core-kpi-card-id="${cardId}"] [data-core-kpi-card-region="value"]`);
  if(!(region instanceof HTMLElement))return;
  region.textContent=kpiNumberFormat.format(readKpi(id));
};
const bumpKpi=(id,delta)=>{
  const node=document.getElementById(id);
  if(!(node instanceof HTMLElement))return;
  const current=parseInt(String(node.textContent||'0'),10);
  if(!Number.isFinite(current))return;
  node.textContent=String(Math.max(0,current+delta));
  syncKpiCard(id);
};
window.updateKpisOnStatusTransition = (fromStatus,toStatus) => {
  const from=String(fromStatus||'').trim();
  const to=String(toStatus||'').trim();
  if(from===to)return;
  const fromId=kpiByStatus[from];
  const toId=kpiByStatus[to];
  if(fromId)bumpKpi(fromId,-1);
  if(toId)bumpKpi(toId,1);
};
window.updateKpisOnDelete = (status) => {
  bumpKpi('tickets-kpi-total',-1);
  const fromId=kpiByStatus[String(status||'').trim()];
  if(fromId)bumpKpi(fromId,-1);
};
const renderTagChips=(ticketId)=>{const chipsWrap=document.querySelector(`[data-ticket-tags-chips][data-ticket-id="${ticketId}"]`);if(!chipsWrap)return;const ids=getRowAssignedTags(ticketId);chipsWrap.innerHTML='';ids.forEach((id)=>{const tag=tagsById.get(id);if(!tag)return;const color=normalizeTagColor(tag.color);const wrapper=document.createElement('span');wrapper.className='inline-flex items-center rounded border overflow-hidden';wrapper.style.borderColor=`${color}55`;const label=document.createElement('span');label.className='px-2 py-0.5 text-[11px]';label.style.color=color;label.textContent=String(tag.name||'Tag');const remove=document.createElement('button');remove.type='button';remove.className='px-1 py-0.5 text-[10px] border-l';remove.style.borderColor=`${color}55`;remove.style.color=color;remove.textContent='×';remove.title='Quitar etiqueta';remove.addEventListener('click',async(ev)=>{ev.stopPropagation();try{await postAction('unassign_tag',{ticket_id:ticketId,tag_id:id});const nextIds=getRowAssignedTags(ticketId).filter((x)=>x!==id);setRowAssignedTags(ticketId,nextIds);renderAllTagChips();}catch(e){alert(e.message);}});wrapper.appendChild(label);wrapper.appendChild(remove);chipsWrap.appendChild(wrapper);});};
const renderAllTagChips=()=>{document.querySelectorAll('[data-ticket-tags-chips]').forEach((node)=>{const ticketId=Number(node.getAttribute('data-ticket-id')||0);if(ticketId>0)renderTagChips(ticketId);});};
const openTicketTagsPicker=(button)=>{if(!(button instanceof HTMLElement)||!window.CorePines||typeof window.CorePines.openAssignmentPicker!=='function')return;const ticketId=Number(button.dataset.ticketId||0);if(ticketId<=0)return;const assignedIds=new Set(getRowAssignedTags(ticketId));const items=tagsCatalog.map((tag)=>{const tagId=Number(tag.id||0);return{id:tagId,label:String(tag.name||'Tag'),color:normalizeTagColor(tag.color),selected:assignedIds.has(tagId)};}).filter((item)=>item.id>0);window.CorePines.openAssignmentPicker({anchor:button,title:'Etiquetas del ticket',emptyMessage:'No hay etiquetas disponibles.',closeOnToggle:false,items,onToggle:async(item,shouldAssign)=>{const tagId=Number(item&&item.id?item.id:0);if(tagId<=0)return;try{if(shouldAssign){await postAction('assign_tag',{ticket_id:ticketId,tag_id:tagId});const nextIds=getRowAssignedTags(ticketId).concat([tagId]).filter((value,index,arr)=>arr.indexOf(value)===index);setRowAssignedTags(ticketId,nextIds);}else{await postAction('unassign_tag',{ticket_id:ticketId,tag_id:tagId});setRowAssignedTags(ticketId,getRowAssignedTags(ticketId).filter((id)=>id!==tagId));}renderTagChips(ticketId);}catch(e){alert(e.message);throw e;}}});};
document.querySelectorAll('[data-ticket-tags-btn]').forEach((btn)=>btn.addEventListener('click',(ev)=>{ev.stopPropagation();openTicketTagsPicker(btn);}));
renderAllTagChips();
const tm=document.getElementById('tickets-tags-modal');
const openTagsModal=()=>{tm.classList.remove('hidden');tm.classList.add('flex');document.body.classList.add('crm-overlay-active');};
const closeTagsModal=()=>{tm.classList.add('hidden');tm.classList.remove('flex');document.body.classList.remove('crm-overlay-active');};
document.getElementById('tickets-tags-manage-btn')?.addEventListener('click',openTagsModal);
document.querySelector('[data-close-tags-modal]')?.addEventListener('click',closeTagsModal);
tm?.addEventListener('click',(ev)=>{if(ev.target===tm)closeTagsModal();});
const createTagInput=document.getElementById('tickets-create-tag-input');
let createTagify=null;
if(createTagInput && window.CoreTagify){
  createTagify=window.CoreTagify.initInput(createTagInput,{whitelist:tagsCatalog.map((t)=>String(t.name||'')),maxTags:20});
}
document.getElementById('tickets-create-tag-form')?.addEventListener('submit',async(ev)=>{ev.preventDefault();const f=ev.currentTarget;const color=f.querySelector('input[name="color"]').value;const names=(createTagify?createTagify.value.map((it)=>String(it.value||'').trim()).filter(Boolean):String(f.querySelector('input[name="name"]').value||'').split(',').map((it)=>it.trim()).filter(Boolean));if(!names.length)return;try{for(const name of names){await postAction('create_tag',{name,color});}refreshTicketsView();}catch(e){alert(e.message);}});
document.querySelectorAll('[data-save-tag]').forEach(b=>b.addEventListener('click',async()=>{const id=Number(b.dataset.saveTag||0),row=document.querySelector(`[data-tag-row="${id}"]`),name=row?.querySelector('[data-tag-name]')?.value?.trim()||'',color=row?.querySelector('[data-tag-color]')?.value||'#3B82F6';if(!id||!name)return;try{await postAction('update_tag',{id,name,color});refreshTicketsView();}catch(e){alert(e.message);}}));
document.querySelectorAll('[data-delete-tag]').forEach(b=>b.addEventListener('click',async()=>{const id=Number(b.dataset.deleteTag||0);if(!id||!confirm('¿Eliminar etiqueta?'))return;try{await postAction('delete_tag',{id});refreshTicketsView();}catch(e){alert(e.message);}}));
const actionsPopover=document.getElementById('ticket-actions-popover');
const actionView=document.getElementById('ticket-action-view');
const actionConvertLead=document.getElementById('ticket-action-convert-lead');
const actionLinkEmail=document.getElementById('ticket-action-link-email');
const actionClose=document.getElementById('ticket-action-close');
const actionReopen=document.getElementById('ticket-action-reopen');
const actionDelete=document.getElementById('ticket-action-delete');
let actionsTicketId=0;
let actionsTicketStatus='closed';
const closeActionsPopover=()=>{actionsPopover?.classList.add('hidden');actionsTicketId=0;if(actionView){actionView.removeAttribute('data-ticket-id');actionView.removeAttribute('data-ticket-url');}};
const positionActionsPopover=(x,y)=>{
  if(!actionsPopover)return;
  const menuWidth=196;
  const menuHeight=160;
  const vw=window.innerWidth||1280;
  const vh=window.innerHeight||720;
  const left=Math.max(12,Math.min(vw-menuWidth-12,Math.round(x)));
  const top=Math.max(12,Math.min(vh-menuHeight-12,Math.round(y)));
  actionsPopover.style.left=`${left}px`;
  actionsPopover.style.top=`${top}px`;
};
actionsPopover?.addEventListener('click',(ev)=>ev.stopPropagation());
const openActionsMenu=(ticketId,status,x,y)=>{
  if(!actionsPopover)return;
  actionsTicketId=Number(ticketId||0);
  actionsTicketStatus=String(status||'closed');
  if(actionView){
    actionView.setAttribute('data-ticket-id',String(actionsTicketId));
    actionView.setAttribute('data-ticket-url',`router.php?view=tickets_view&id=${actionsTicketId}`);
  }
  actionClose?.classList.toggle('hidden',actionsTicketStatus==='closed');
  actionReopen?.classList.toggle('hidden',actionsTicketStatus!=='closed');
  positionActionsPopover(x,y);
  actionsPopover.classList.remove('hidden');
};
document.querySelectorAll('[data-ticket-menu-btn]').forEach((btn)=>btn.addEventListener('click',(ev)=>{
  ev.stopPropagation();
  const row=btn.closest('tr');
  const ticketId=Number(btn.dataset.ticketId||0);
  const status=String(row?.dataset.sortStatus||'closed');
  const rect=btn.getBoundingClientRect();
  openActionsMenu(ticketId,status,rect.right-180,rect.bottom+8);
}));
document.querySelectorAll('#tickets-grid-body tr[data-sort-id]').forEach((row)=>{
  row.addEventListener('contextmenu',(ev)=>{
    ev.preventDefault();
    ev.stopPropagation();
    const ticketId=Number(row.getAttribute('data-sort-id')||0);
    const status=String(row.getAttribute('data-sort-status')||'closed');
    openActionsMenu(ticketId,status,ev.clientX+4,ev.clientY+4);
  });
});
const openTicketView = (ticketId) => {
  if (!ticketId) return false;
  const routerUrl=`router.php?view=tickets_view&id=${ticketId}`;
  const adminUrl=`admin.php?view=tickets_view&id=${ticketId}`;
  try{
    if(typeof window.crmOpenView==='function' && window.crmOpenView(routerUrl,{target:'#main-content',swap:'innerHTML'})){
      return true;
    }
  }catch(_){}
  try{
    if(window.htmx && typeof window.htmx.ajax==='function'){
      window.htmx.ajax('GET',routerUrl,{target:'#main-content',swap:'innerHTML'});
      return true;
    }
  }catch(_){}
  window.location.href=adminUrl;
  return true;
};

document.querySelectorAll('[data-ticket-view]').forEach((el) => {
    el.addEventListener('click', (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        openTicketView(Number(el.dataset.ticketView || 0));
    });
});

actionView?.addEventListener('pointerdown',(ev)=>{ev.stopPropagation();});
actionView?.addEventListener('click',(ev)=>{
  ev.preventDefault();
  ev.stopPropagation();
  const directId=Number(actionView.getAttribute('data-ticket-id')||0);
  const ticketId=directId||actionsTicketId;
  if(!ticketId)return;
  closeActionsPopover();
  openTicketView(ticketId);
});
actionConvertLead?.addEventListener('click',async()=>{
  if(!actionsTicketId)return;
  try{
    const d=await postAction('upsert_contact',{ticket_id:actionsTicketId,target:'prospect'});
    const opener=document.querySelector(`[data-ticket-contact][data-ticket-id="${actionsTicketId}"]`);
    applyContactBinding(opener,'prospect',Number(d.id||0));
    if(opener){ct.textContent=`Lead #${Number(d.id||0)}`;}
    closeActionsPopover();
    toast('success','Contacto convertido a lead.');
  }catch(e){toast('error',e.message);}
});
actionLinkEmail?.addEventListener('click',async()=>{
  if(!actionsTicketId)return;
  try{
    const d=await postAction('upsert_contact',{ticket_id:actionsTicketId,target:'client',link_by_email:1});
    const opener=document.querySelector(`[data-ticket-contact][data-ticket-id="${actionsTicketId}"]`);
    const email=String(opener?.getAttribute('data-contact-email')||'').trim().toLowerCase();
    applyContactBindingByEmail(email,'client',Number(d.id||0));
    if(opener){ct.textContent=`Cliente #${Number(d.id||0)}`;}
    closeActionsPopover();
    toast('success',`Tickets asociados por email (${Number(d.linked_tickets||0)}).`);
  }catch(e){toast('error',e.message);}
});
actionClose?.addEventListener('click',async()=>{if(!actionsTicketId||!confirm('¿Cerrar ticket?'))return;const ticketId=actionsTicketId;const prevStatus=String(actionsTicketStatus||'closed');try{await postAction('close',{id:ticketId});closeActionsPopover();if(setTicketRowStatus(ticketId,'closed')){updateKpisOnStatusTransition(prevStatus,'closed');actionsTicketStatus='closed';}else refreshTicketsView();}catch(e){alert(e.message);}});
actionReopen?.addEventListener('click',async()=>{if(!actionsTicketId||!confirm('¿Reabrir ticket?'))return;const ticketId=actionsTicketId;const prevStatus=String(actionsTicketStatus||'closed');try{await postAction('reopen',{id:ticketId});closeActionsPopover();if(setTicketRowStatus(ticketId,'open')){updateKpisOnStatusTransition(prevStatus,'open');actionsTicketStatus='open';}else refreshTicketsView();}catch(e){alert(e.message);}});
actionDelete?.addEventListener('click',async()=>{if(!actionsTicketId||!confirm('¿Eliminar ticket de forma permanente?'))return;const ticketId=actionsTicketId;const prevStatus=String(actionsTicketStatus||'closed');try{await postAction('delete',{id:ticketId});closeActionsPopover();if(removeTicketRow(ticketId)){updateKpisOnDelete(prevStatus);}else refreshTicketsView();}catch(e){alert(e.message);}});
document.querySelectorAll('[data-bulk-ticket-action]').forEach((button)=>{
  button.addEventListener('click',async()=>{
    const operation=String(button.getAttribute('data-bulk-ticket-action')||'').trim();
    const selection=currentBulkSelection();
    const ids=selectedTicketIds();
    const selectedCount=selection.count;
    if(selectedCount===0||operation==='')return;
    const bulkPayload=selection.scope==='filtered'
      ? {scope:'filtered',filters:JSON.stringify(ticketBulkFilteredFilters)}
      : {scope:'page',ids:ids.join(',')};
    const statusById=new Map(ids.map((id)=>{
      const row=document.querySelector(`tr[data-sort-id="${id}"]`);
      return [id,String(row?.getAttribute('data-sort-status')||'closed')];
    }));
    const configByOp={
      mark_read:{
        action:'bulk_mark_read',
        confirm:`¿Marcar ${selectedCount} ticket(s) como leídos?`,
        success:`${selectedCount} ticket(s) marcados como leídos.`,
        apply:()=>{ids.forEach((id)=>{if(<?php echo $ticketUnreadOnly ? 'true' : 'false'; ?>){removeTicketRow(id);return;}setTicketRowReadState(id,false);});}
      },
      mark_unread:{
        action:'bulk_mark_unread',
        confirm:`¿Marcar ${selectedCount} ticket(s) como no leídos?`,
        success:`${selectedCount} ticket(s) marcados como no leídos.`,
        apply:()=>{ids.forEach((id)=>setTicketRowReadState(id,true));}
      },
      close:{
        action:'bulk_close',
        confirm:`¿Cerrar ${selectedCount} ticket(s)?`,
        success:`${selectedCount} ticket(s) cerrados.`,
        apply:()=>{ids.forEach((id)=>{const prev=statusById.get(id)||'closed';if(setTicketRowStatus(id,'closed'))updateKpisOnStatusTransition(prev,'closed');});}
      },
      reopen:{
        action:'bulk_reopen',
        confirm:`¿Reabrir ${selectedCount} ticket(s)?`,
        success:`${selectedCount} ticket(s) reabiertos.`,
        apply:()=>{ids.forEach((id)=>{const prev=statusById.get(id)||'closed';if(setTicketRowStatus(id,'open'))updateKpisOnStatusTransition(prev,'open');});}
      }
    };
    const config=configByOp[operation];
    if(!config)return;
    if(!confirm(config.confirm))return;
    try{
      const response=await postAction(config.action,bulkPayload);
      if(response.scope==='filtered'){
        toast('success',`${Number(response.affected||0)} ticket(s) actualizados.`);
        refreshTicketsView();
        return;
      }
      config.apply();
      clearTicketBulkSelection();
      toast('success',config.success);
    }catch(e){
      const fallback=operation==='mark_read'
        ? 'No fue posible marcar los tickets como leídos.'
        : operation==='mark_unread'
          ? 'No fue posible marcar los tickets como no leídos.'
          : operation==='close'
            ? 'No fue posible cerrar los tickets.'
            : 'No fue posible reabrir los tickets.';
      toast('error',e.message||fallback);
    }
  });
});
bulkDeleteBtn?.addEventListener('click',async()=>{
  const selection=currentBulkSelection();
  const ids=selectedTicketIds();
  const selectedCount=selection.count;
  if(selectedCount===0)return;
  if(!confirm(`¿Eliminar ${selectedCount} ticket(s) de forma permanente?`))return;
  const statusById=new Map(ids.map((id)=>{
    const row=document.querySelector(`tr[data-sort-id="${id}"]`);
    return [id,String(row?.getAttribute('data-sort-status')||'closed')];
  }));
  try{
    const response=await postAction('delete',selection.scope==='filtered'
      ? {scope:'filtered',filters:JSON.stringify(ticketBulkFilteredFilters)}
      : {scope:'page',ids:ids.join(',')});
    if(response.scope==='filtered'){
      toast('success',`${Number(response.affected||0)} ticket(s) eliminados.`);
      refreshTicketsView();
      return;
    }
    ids.forEach((id)=>{
      if(removeTicketRow(id)){
        updateKpisOnDelete(statusById.get(id)||'closed');
      }
    });
    clearTicketBulkSelection();
    toast('success',`${ids.length} ticket(s) eliminados.`);
  }catch(e){
    toast('error',e.message||'No fue posible eliminar los tickets seleccionados.');
  }
});
if(!window.__ticketsGlobalDismissBound){
  window.__ticketsGlobalDismissBound=true;
  document.addEventListener('click',(ev)=>{
    const target=ev.target;
    if(!(target instanceof Node))return;
    const currentActionsPopover=document.getElementById('ticket-actions-popover');
    if(currentActionsPopover?.contains(target))return;
    currentActionsPopover?.classList.add('hidden');
  });
}
const cm=document.getElementById('ticket-contact-modal'),cn=document.getElementById('contact-name'),ce=document.getElementById('contact-email'),cp=document.getElementById('contact-phone'),ct=document.getElementById('contact-type'),ca=document.getElementById('contact-actions');
const openContactModal=()=>{cm.classList.remove('hidden');cm.classList.add('flex');document.body.classList.add('crm-overlay-active');};
const closeContactModal=()=>{cm.classList.add('hidden');cm.classList.remove('flex');document.body.classList.remove('crm-overlay-active');};
document.querySelector('[data-close-contact-modal]')?.addEventListener('click',closeContactModal);
cm?.addEventListener('click',(ev)=>{if(ev.target===cm)closeContactModal();});
document.querySelectorAll('[data-ticket-contact]').forEach(b=>b.addEventListener('click',()=>{const tid=Number(b.dataset.ticketId||0),entity=b.dataset.contactEntity||'',eid=Number(b.dataset.contactEntityId||0);cn.textContent=b.dataset.contactName||'-';ce.textContent=b.dataset.contactEmail||'-';cp.textContent=b.dataset.contactPhone||'-';ct.textContent=entity==='client'?`Cliente #${eid}`:entity==='prospect'?`Lead #${eid}`:'Sin ficha';ca.innerHTML='';if(entity&&eid){const x=document.createElement('button');x.className='px-3 h-9 rounded-md border text-xs';x.textContent=entity==='client'?'Abrir cliente':'Abrir lead';x.onclick=()=>{if(typeof window.crmOpenEntityDetail==='function'){window.crmOpenEntityDetail(entity==='client'?'client':'prospect',eid);}else if(typeof window.crmOpenView==='function'){window.crmOpenView(entity==='client'?`router.php?view=clientes&modo=detalle&id=${eid}`:`router.php?view=prospectos&modo=detalle&id=${eid}`,{target:'#main-content',swap:'innerHTML show:window:top'});}else if(window.htmx){window.htmx.ajax('GET', entity==='client'?`router.php?view=clientes&modo=detalle&id=${eid}`:`router.php?view=prospectos&modo=detalle&id=${eid}`, {target:'#main-content', swap:'innerHTML show:window:top'});}else{window.location.href=entity==='client'?`admin.php?view=clientes&modo=detalle&id=${eid}`:`admin.php?view=prospectos&modo=detalle&id=${eid}`;}};ca.appendChild(x);}else{[['Crear cliente','client'],['Crear lead','prospect']].forEach(([label,target])=>{const x=document.createElement('button');x.className='px-3 h-9 rounded-md border text-xs';x.textContent=label;x.onclick=async()=>{try{const d=await postAction('upsert_contact',{ticket_id:tid,target});applyContactBinding(b,target,Number(d.id||0));ct.textContent=target==='client'?`Cliente #${Number(d.id||0)}`:`Lead #${Number(d.id||0)}`;toast('success',target==='client'?'Cliente creado y asociado.':'Lead creado.');}catch(e){toast('error',e.message);}};ca.appendChild(x);});}const byEmail=document.createElement('button');byEmail.className='px-3 h-9 rounded-md border text-xs';byEmail.textContent='Asociar por email';byEmail.onclick=async()=>{try{const d=await postAction('upsert_contact',{ticket_id:tid,target:'client',link_by_email:1});const email=String(b.dataset.contactEmail||'').trim().toLowerCase();applyContactBindingByEmail(email,'client',Number(d.id||0));ct.textContent=`Cliente #${Number(d.id||0)}`;toast('success',`Tickets asociados por email (${Number(d.linked_tickets||0)}).`);}catch(e){toast('error',e.message);}};ca.appendChild(byEmail);const asLead=document.createElement('button');asLead.className='px-3 h-9 rounded-md border text-xs';asLead.textContent='Convertir a lead';asLead.onclick=async()=>{try{const d=await postAction('upsert_contact',{ticket_id:tid,target:'prospect'});applyContactBinding(b,'prospect',Number(d.id||0));ct.textContent=`Lead #${Number(d.id||0)}`;toast('success','Contacto convertido a lead.');}catch(e){toast('error',e.message);}};ca.appendChild(asLead);openContactModal();}));
})();
</script>
