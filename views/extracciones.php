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

$extractionsActionOk = null;
$extractionsActionError = null;
$extractionsActionMessage = null;
if (isset($extracciones_action_result) && is_array($extracciones_action_result)) {
    $extractionsActionOk = (bool) ($extracciones_action_result['ok'] ?? false);
    $extractionsActionError = $extracciones_action_result['error'] ?? null;
    $extractionsActionMessage = $extracciones_action_result['message'] ?? null;
}

$extractionSearch = trim((string) ($_GET['q'] ?? ''));
$extractionStatus = strtolower(trim((string) ($_GET['status'] ?? '')));
$extractionQualification = strtolower(trim((string) ($_GET['qualification'] ?? '')));
$extractionPriority = strtolower(trim((string) ($_GET['priority'] ?? '')));
$extractionContactStatus = strtolower(trim((string) ($_GET['contact_status'] ?? '')));
$extractionTag = trim((string) ($_GET['tag'] ?? ''));
$extractionEmailState = strtolower(trim((string) ($_GET['email_state'] ?? '')));
$allowedExtractionEmailStates = ['has_email', 'no_email'];
if (!in_array($extractionEmailState, $allowedExtractionEmailStates, true)) {
    $extractionEmailState = '';
}
$allowedExtractionContactStatuses = ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'];
if (!in_array($extractionContactStatus, $allowedExtractionContactStatuses, true)) {
    $extractionContactStatus = '';
}
$extractionBatchId = max(0, (int) ($_GET['batch_id'] ?? 0));
$extractionScope = strtolower(trim((string) ($_GET['scope'] ?? 'records')));
if (!in_array($extractionScope, ['records', 'batches'], true)) {
    $extractionScope = 'records';
}
// MD4-400: Extracciones deja de tener un panel de dashboard dedicado. Su
// vista operativa es la lista de scope=records, de modo que `modo=panel`, un
// `modo` vacío o cualquier otro valor son aliases compatibles que aterrizan
// aquí sin perder el resto de la URL (`scope`, `q`, `status`, `qualification`,
// `priority`, `contact_status`, `tag`, `email_state`, `batch_id`, `sort`,
// `page` y `per_page` se siguen leyendo abajo).
$extractionMode = 'lista';
$extractionSort = strtolower(trim((string) ($_GET['sort'] ?? 'received_desc')));
$allowedExtractionSorts = ['received_desc', 'received_asc', 'name_asc', 'status_asc'];
if (!in_array($extractionSort, $allowedExtractionSorts, true)) {
    $extractionSort = 'received_desc';
}
$extractionPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($extractionPerPage, [10, 25, 50, 100], true)) {
    $extractionPerPage = 25;
}
$extractionPage = max(1, (int) ($_GET['page'] ?? 1));

$extractionBatches = [];
$extractionRows = [];
$extractionTotal = 0;
$extractionPages = 1;
$extractionOffset = 0;
$batchTotal = 0;
$recordTotal = 0;
$pendingTotal = 0;
$reviewedTotal = 0;
$discardedTotal = 0;
$hasLinkedEntityTypeColumn = false;
$hasLinkedEntityIdColumn = false;
$hasQualificationStatusColumn = false;
$hasPriorityLevelColumn = false;
$hasQuickNoteColumn = false;
$hasTagsTextColumn = false;
$hasContactStatusColumn = false;
$hasContactChannelColumn = false;
$hasLastContactedAtColumn = false;
$hasLastContactNoteColumn = false;
$duplicateProspectByEmail = [];
$duplicateProspectByPhone = [];
$duplicateClientByEmail = [];
$duplicateClientByPhone = [];
$selectedBatchSummary = null;
$dailyInboundSeries = [];
$topBatchSeries = [];
$statusSeries = [];
$dailyChartConfig = null;
$statusChartConfig = null;
$topBatchChartConfig = null;
$recordEventsById = [];
$qualificationOptions = [
    'pendiente' => 'Pendiente',
    'interesante' => 'Interesante',
    'prioritario' => 'Prioritario',
    'listo_lead' => 'Listo para lead',
];
$priorityOptions = [
    'baja' => 'Baja',
    'media' => 'Media',
    'alta' => 'Alta',
];
$contactStatusOptions = [
    'pending' => 'Sin contacto',
    'contacted' => 'Contactado',
    'replied' => 'Respondió',
    'bounced' => 'Rebotó',
    'do_not_contact' => 'No contactar',
];
if (!in_array($extractionStatus, ['', 'pending_review', 'reviewed', 'discarded'], true)) {
    $extractionStatus = '';
}
if ($extractionQualification !== '' && !isset($qualificationOptions[$extractionQualification])) {
    $extractionQualification = '';
}
if ($extractionPriority !== '' && !isset($priorityOptions[$extractionPriority])) {
    $extractionPriority = '';
}

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $tableCheck = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $tableCheck->execute([':name' => 'core_extraction_batches']);
        $hasBatchesTable = (bool) $tableCheck->fetchColumn();
        $tableCheck->execute([':name' => 'core_extraction_records']);
        $hasRecordsTable = (bool) $tableCheck->fetchColumn();
    } else {
        $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $tableCheck->execute([':name' => 'core_extraction_batches']);
        $hasBatchesTable = ((int) $tableCheck->fetchColumn()) > 0;
        $tableCheck->execute([':name' => 'core_extraction_records']);
        $hasRecordsTable = ((int) $tableCheck->fetchColumn()) > 0;
    }

    if ($hasBatchesTable && $hasRecordsTable) {
        if ($driver === 'sqlite') {
            $colStmt = $pdo->query("PRAGMA table_info(core_extraction_records)");
            foreach (($colStmt ? $colStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $colRow) {
                $colName = strtolower((string) ($colRow['name'] ?? ''));
                if ($colName === 'linked_entity_type') $hasLinkedEntityTypeColumn = true;
                if ($colName === 'linked_entity_id') $hasLinkedEntityIdColumn = true;
                if ($colName === 'qualification_status') $hasQualificationStatusColumn = true;
                if ($colName === 'priority_level') $hasPriorityLevelColumn = true;
                if ($colName === 'quick_note') $hasQuickNoteColumn = true;
                if ($colName === 'tags_text') $hasTagsTextColumn = true;
                if ($colName === 'contact_status') $hasContactStatusColumn = true;
                if ($colName === 'contact_channel') $hasContactChannelColumn = true;
                if ($colName === 'last_contacted_at') $hasLastContactedAtColumn = true;
                if ($colName === 'last_contact_note') $hasLastContactNoteColumn = true;
            }
        } else {
            $colStmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table");
            $colStmt->execute([':table' => 'core_extraction_records']);
            foreach (($colStmt ? $colStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $colRow) {
                $colName = strtolower((string) ($colRow['COLUMN_NAME'] ?? ''));
                if ($colName === 'linked_entity_type') $hasLinkedEntityTypeColumn = true;
                if ($colName === 'linked_entity_id') $hasLinkedEntityIdColumn = true;
                if ($colName === 'qualification_status') $hasQualificationStatusColumn = true;
                if ($colName === 'priority_level') $hasPriorityLevelColumn = true;
                if ($colName === 'quick_note') $hasQuickNoteColumn = true;
                if ($colName === 'tags_text') $hasTagsTextColumn = true;
                if ($colName === 'contact_status') $hasContactStatusColumn = true;
                if ($colName === 'contact_channel') $hasContactChannelColumn = true;
                if ($colName === 'last_contacted_at') $hasLastContactedAtColumn = true;
                if ($colName === 'last_contact_note') $hasLastContactNoteColumn = true;
            }
        }

        $batchStmt = $pdo->query("
            SELECT
                b.id,
                b.batch_name,
                b.query_text,
                b.total_records,
                b.status,
                b.created_at,
                SUM(CASE WHEN r.status = 'pending_review' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN r.status = 'reviewed' THEN 1 ELSE 0 END) AS reviewed_count,
                SUM(CASE WHEN r.status = 'discarded' THEN 1 ELSE 0 END) AS discarded_count,
                SUM(CASE WHEN COALESCE(r.emails_json, '') <> '' AND COALESCE(r.emails_json, '[]') <> '[]' THEN 1 ELSE 0 END) AS with_email_count,
                SUM(CASE WHEN COALESCE(r.emails_json, '') = '' OR COALESCE(r.emails_json, '[]') = '[]' THEN 1 ELSE 0 END) AS without_email_count,
                SUM(CASE WHEN " . ($hasLinkedEntityTypeColumn ? "r.linked_entity_type = 'prospect' AND COALESCE(r.linked_entity_id, 0) > 0" : "0=1") . " THEN 1 ELSE 0 END) AS converted_count
            FROM core_extraction_batches b
            LEFT JOIN core_extraction_records r ON r.batch_id = b.id
            GROUP BY b.id, b.batch_name, b.query_text, b.total_records, b.status, b.created_at
            ORDER BY b.created_at DESC, b.id DESC
            LIMIT 500
        ");
        $extractionBatches = $batchStmt ? ($batchStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($extractionBatches as $batchRow) {
            if ($extractionBatchId > 0 && (int) ($batchRow['id'] ?? 0) === $extractionBatchId) {
                $selectedBatchSummary = $batchRow;
                break;
            }
        }

        $summaryStmt = $pdo->query("
            SELECT
                (SELECT COUNT(*) FROM core_extraction_batches) AS batch_total,
                COUNT(*) AS record_total,
                SUM(CASE WHEN status = 'pending_review' THEN 1 ELSE 0 END) AS pending_total,
                SUM(CASE WHEN status = 'reviewed' THEN 1 ELSE 0 END) AS reviewed_total,
                SUM(CASE WHEN status = 'discarded' THEN 1 ELSE 0 END) AS discarded_total
            FROM core_extraction_records
        ");
        $summaryRow = $summaryStmt ? ($summaryStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        $batchTotal = (int) ($summaryRow['batch_total'] ?? 0);
        $recordTotal = (int) ($summaryRow['record_total'] ?? 0);
        $pendingTotal = (int) ($summaryRow['pending_total'] ?? 0);
        $reviewedTotal = (int) ($summaryRow['reviewed_total'] ?? 0);
        $discardedTotal = (int) ($summaryRow['discarded_total'] ?? 0);
        $statusSeries = [$pendingTotal, $reviewedTotal, $discardedTotal];

        $dailySql = $driver === 'sqlite'
            ? "SELECT DATE(created_at) AS day_key, COUNT(*) AS total
               FROM core_extraction_records
               WHERE DATE(created_at) >= DATE('now','-13 day')
               GROUP BY DATE(created_at)
               ORDER BY DATE(created_at) ASC"
            : "SELECT DATE(created_at) AS day_key, COUNT(*) AS total
               FROM core_extraction_records
               WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
               GROUP BY DATE(created_at)
               ORDER BY DATE(created_at) ASC";
        $dailyStmt = $pdo->query($dailySql);
        $dailyMap = [];
        foreach (($dailyStmt ? $dailyStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $dailyRow) {
            $dayKey = (string) ($dailyRow['day_key'] ?? '');
            if ($dayKey !== '') {
                $dailyMap[$dayKey] = (int) ($dailyRow['total'] ?? 0);
            }
        }
        if ($dailyMap === [] && $recordTotal > 0 && $extractionBatches !== []) {
            foreach ($extractionBatches as $batchForDaily) {
                $batchCreatedAt = trim((string) ($batchForDaily['created_at'] ?? ''));
                if ($batchCreatedAt === '') {
                    continue;
                }
                $dayKey = date('Y-m-d', strtotime($batchCreatedAt));
                if ($dayKey === false || $dayKey === '1970-01-01') {
                    continue;
                }
                if (!isset($dailyMap[$dayKey])) {
                    $dailyMap[$dayKey] = 0;
                }
                $dailyMap[$dayKey] += (int) ($batchForDaily['total_records'] ?? 0);
            }
        }
        for ($i = 13; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-{$i} days"));
            $dailyInboundSeries[] = [
                'label' => date('d/m', strtotime($day)),
                'total' => (int) ($dailyMap[$day] ?? 0),
            ];
        }

        foreach (array_slice($extractionBatches, 0, 6) as $batchForChart) {
            $topBatchSeries[] = [
                'name' => (string) ($batchForChart['batch_name'] ?? 'Lote'),
                'total' => (int) ($batchForChart['total_records'] ?? 0),
            ];
        }

        $where = [];
        $params = [];
        if ($extractionSearch !== '') {
            $where[] = '(r.business_name LIKE :q_business OR r.address LIKE :q_address OR r.website LIKE :q_website OR r.phone_number LIKE :q_phone OR b.batch_name LIKE :q_batch)';
            $searchPattern = '%' . $extractionSearch . '%';
            $params[':q_business'] = $searchPattern;
            $params[':q_address'] = $searchPattern;
            $params[':q_website'] = $searchPattern;
            $params[':q_phone'] = $searchPattern;
            $params[':q_batch'] = $searchPattern;
        }
        if (in_array($extractionStatus, ['pending_review', 'reviewed', 'discarded'], true)) {
            $where[] = 'r.status = :status';
            $params[':status'] = $extractionStatus;
        }
        if (isset($qualificationOptions[$extractionQualification])) {
            $where[] = ($hasQualificationStatusColumn ? 'r.qualification_status' : "'pendiente'") . ' = :qualification';
            $params[':qualification'] = $extractionQualification;
        }
        if (isset($priorityOptions[$extractionPriority])) {
            $where[] = ($hasPriorityLevelColumn ? 'r.priority_level' : "'media'") . ' = :priority';
            $params[':priority'] = $extractionPriority;
        }
        if ($extractionTag !== '') {
            $where[] = ($hasTagsTextColumn ? 'r.tags_text' : "''") . ' LIKE :tag';
            $params[':tag'] = '%' . $extractionTag . '%';
        }
        if ($extractionEmailState === 'has_email') {
            $where[] = "COALESCE(r.emails_json, '') <> '' AND COALESCE(r.emails_json, '[]') <> '[]'";
        } elseif ($extractionEmailState === 'no_email') {
            $where[] = "(COALESCE(r.emails_json, '') = '' OR COALESCE(r.emails_json, '[]') = '[]')";
        }
        if (isset($contactStatusOptions[$extractionContactStatus])) {
            $where[] = ($hasContactStatusColumn ? "COALESCE(r.contact_status, 'pending')" : "'pending'") . ' = :contact_status';
            $params[':contact_status'] = $extractionContactStatus;
        }
        if ($extractionBatchId > 0) {
            $where[] = 'r.batch_id = :batch_id';
            $params[':batch_id'] = $extractionBatchId;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $orderSql = 'r.created_at DESC, r.id DESC';
        if ($extractionSort === 'received_asc') {
            $orderSql = 'r.created_at ASC, r.id ASC';
        } elseif ($extractionSort === 'name_asc') {
            $orderSql = 'r.business_name ASC, r.id DESC';
        } elseif ($extractionSort === 'status_asc') {
            $orderSql = 'r.status ASC, r.created_at DESC';
        }

        $countStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM core_extraction_records r
            INNER JOIN core_extraction_batches b ON b.id = r.batch_id
            {$whereSql}
        ");
        $countStmt->execute($params);
        $extractionTotal = (int) ($countStmt->fetchColumn() ?: 0);
        $extractionPages = max(1, (int) ceil($extractionTotal / max(1, $extractionPerPage)));
        $extractionPage = min($extractionPage, $extractionPages);
        $extractionOffset = ($extractionPage - 1) * $extractionPerPage;

        $rowsSql = "
            SELECT
                r.id,
                r.batch_id,
                r.external_hash,
                r.business_name,
                r.address,
                r.website,
                r.phone_number,
                r.reviews_count,
                r.reviews_average,
                r.place_type,
                r.emails_json,
                r.image_path,
                r.status,
                " . ($hasLinkedEntityTypeColumn ? "r.linked_entity_type" : "'' AS linked_entity_type") . ",
                " . ($hasLinkedEntityIdColumn ? "r.linked_entity_id" : "0 AS linked_entity_id") . ",
                " . ($hasQualificationStatusColumn ? "r.qualification_status" : "'pendiente' AS qualification_status") . ",
                " . ($hasPriorityLevelColumn ? "r.priority_level" : "'media' AS priority_level") . ",
                " . ($hasQuickNoteColumn ? "r.quick_note" : "'' AS quick_note") . ",
                " . ($hasTagsTextColumn ? "r.tags_text" : "'' AS tags_text") . ",
                " . ($hasContactStatusColumn ? "r.contact_status" : "'pending' AS contact_status") . ",
                " . ($hasContactChannelColumn ? "r.contact_channel" : "'' AS contact_channel") . ",
                " . ($hasLastContactedAtColumn ? "r.last_contacted_at" : "'' AS last_contacted_at") . ",
                " . ($hasLastContactNoteColumn ? "r.last_contact_note" : "'' AS last_contact_note") . ",
                r.created_at,
                b.batch_name,
                b.query_text
            FROM core_extraction_records r
            INNER JOIN core_extraction_batches b ON b.id = r.batch_id
            {$whereSql}
            ORDER BY {$orderSql}
            LIMIT :limit OFFSET :offset
        ";
        $rowsStmt = $pdo->prepare($rowsSql);
        foreach ($params as $key => $value) {
            $rowsStmt->bindValue($key, $value);
        }
        $rowsStmt->bindValue(':limit', $extractionPerPage, PDO::PARAM_INT);
        $rowsStmt->bindValue(':offset', $extractionOffset, PDO::PARAM_INT);
        $rowsStmt->execute();
        $extractionRows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $emailsToCheck = [];
        $phonesToCheck = [];
        foreach ($extractionRows as $dupRow) {
            $emails = json_decode((string) ($dupRow['emails_json'] ?? '[]'), true);
            if (is_array($emails)) {
                foreach ($emails as $mail) {
                    $mail = strtolower(trim((string) $mail));
                    if ($mail !== '') $emailsToCheck[$mail] = true;
                }
            }
            $phone = trim((string) ($dupRow['phone_number'] ?? ''));
            if ($phone !== '') $phonesToCheck[$phone] = true;
        }
        if ($emailsToCheck !== []) {
            $emailKeys = array_keys($emailsToCheck);
            $emailPlaceholders = implode(',', array_fill(0, count($emailKeys), '?'));
            $st = $pdo->prepare("SELECT id, name, LOWER(email) AS email_norm FROM prospects WHERE LOWER(email) IN ($emailPlaceholders)");
            $st->execute($emailKeys);
            foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $duplicateProspectByEmail[(string) ($row['email_norm'] ?? '')] = ['id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? '')];
            }
            $st = $pdo->prepare("SELECT id, name, LOWER(email) AS email_norm FROM clients WHERE LOWER(email) IN ($emailPlaceholders)");
            $st->execute($emailKeys);
            foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $duplicateClientByEmail[(string) ($row['email_norm'] ?? '')] = ['id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? '')];
            }
        }
        if ($phonesToCheck !== []) {
            $phoneKeys = array_keys($phonesToCheck);
            $phonePlaceholders = implode(',', array_fill(0, count($phoneKeys), '?'));
            $st = $pdo->prepare("SELECT id, name, phone FROM prospects WHERE phone IN ($phonePlaceholders)");
            $st->execute($phoneKeys);
            foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $duplicateProspectByPhone[(string) ($row['phone'] ?? '')] = ['id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? '')];
            }
            $st = $pdo->prepare("SELECT id, name, phone FROM clients WHERE phone IN ($phonePlaceholders)");
            $st->execute($phoneKeys);
            foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $duplicateClientByPhone[(string) ($row['phone'] ?? '')] = ['id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? '')];
            }
        }

        if ($extractionRows !== []) {
            if ($driver === 'sqlite') {
                $tableCheck->execute([':name' => 'core_extraction_record_events']);
                $hasEventsTable = (bool) $tableCheck->fetchColumn();
            } else {
                $tableCheck->execute([':name' => 'core_extraction_record_events']);
                $hasEventsTable = ((int) $tableCheck->fetchColumn()) > 0;
            }
            if ($hasEventsTable) {
                $recordIds = array_values(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $extractionRows), static fn(int $id): bool => $id > 0));
                if ($recordIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
                    $eventsStmt = $pdo->prepare("
                        SELECT record_id, event_type, message, actor_name, created_at
                        FROM core_extraction_record_events
                        WHERE record_id IN ($placeholders)
                        ORDER BY created_at DESC, id DESC
                    ");
                    $eventsStmt->execute($recordIds);
                    foreach (($eventsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $eventRow) {
                        $eventRecordId = (int) ($eventRow['record_id'] ?? 0);
                        if ($eventRecordId <= 0) continue;
                        if (!isset($recordEventsById[$eventRecordId])) {
                            $recordEventsById[$eventRecordId] = [];
                        }
                        if (count($recordEventsById[$eventRecordId]) >= 6) {
                            continue;
                        }
                        $recordEventsById[$eventRecordId][] = [
                            'type' => (string) ($eventRow['event_type'] ?? ''),
                            'message' => (string) ($eventRow['message'] ?? ''),
                            'actor_name' => (string) ($eventRow['actor_name'] ?? ''),
                            'created_at' => (string) ($eventRow['created_at'] ?? ''),
                        ];
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    $extractionsActionOk = false;
    $extractionsActionError = 'Error al cargar las extracciones: ' . $e->getMessage();
}

if ($statusSeries !== []) {
    $statusChartConfig = [
        'chart' => ['type' => 'donut', 'height' => 320, 'toolbar' => ['show' => false]],
        'labels' => ['Pendientes', 'Revisados', 'Descartados'],
        'series' => $statusSeries,
        // Paleta unica por token (assets/js/core-echarts.js): pendiente,
        // revisado y descartado son etapas de la cola de revision, no un
        // bueno/malo. Una rampa de un solo matiz las distingue sin pintar de
        // rojo el acto deliberado de descartar un registro.
        'colors' => ['ramp'],
        'legend' => ['position' => 'bottom'],
        'dataLabels' => ['enabled' => true],
        'stroke' => ['width' => 0],
    ];
}
if ($dailyInboundSeries !== []) {
    $dailyInboundTotal = array_sum(array_map(static fn(array $row): int => (int) ($row['total'] ?? 0), $dailyInboundSeries));
    if ($dailyInboundTotal <= 0 && $recordTotal > 0 && $topBatchSeries !== []) {
        $fallbackSeries = [];
        $fallbackCategories = [];
        foreach (array_slice($topBatchSeries, 0, 6) as $fallbackBatch) {
            $fallbackCategories[] = (string) ($fallbackBatch['name'] ?? 'Lote');
            $fallbackSeries[] = (int) ($fallbackBatch['total'] ?? 0);
        }
        $dailyChartConfig = [
            'chart' => ['type' => 'bar', 'height' => 320, 'toolbar' => ['show' => false]],
            'series' => [[
                'name' => 'Registros',
                'data' => $fallbackSeries,
            ]],
            'xaxis' => ['categories' => $fallbackCategories],
            'colors' => ['accent'],
            'plotOptions' => ['bar' => ['borderRadius' => 8, 'columnWidth' => '52%']],
            'dataLabels' => ['enabled' => false],
            'grid' => ['borderColor' => 'rgba(107,114,128,.18)'],
        ];
    } else {
    $dailyChartConfig = [
        'chart' => ['type' => 'area', 'height' => 320, 'toolbar' => ['show' => false]],
        'series' => [[
            'name' => 'Registros',
            'data' => array_map(static fn(array $row): int => (int) ($row['total'] ?? 0), $dailyInboundSeries),
        ]],
        'xaxis' => ['categories' => array_map(static fn(array $row): string => (string) ($row['label'] ?? ''), $dailyInboundSeries)],
        'colors' => ['accent'],
        'stroke' => ['curve' => 'smooth', 'width' => 3],
        'fill' => [
            'type' => 'gradient',
            'gradient' => ['shadeIntensity' => 1, 'opacityFrom' => 0.35, 'opacityTo' => 0.04, 'stops' => [0, 100]],
        ],
        'grid' => ['borderColor' => 'rgba(107,114,128,.18)'],
        'dataLabels' => ['enabled' => false],
    ];
    }
}
if ($topBatchSeries !== []) {
    $topBatchChartConfig = [
        'chart' => ['type' => 'bar', 'height' => 320, 'toolbar' => ['show' => false]],
        'series' => [[
            'name' => 'Registros',
            'data' => array_map(static fn(array $row): int => (int) ($row['total'] ?? 0), $topBatchSeries),
        ]],
        'xaxis' => ['categories' => array_map(static fn(array $row): string => (string) ($row['name'] ?? 'Lote'), $topBatchSeries)],
        'plotOptions' => ['bar' => ['borderRadius' => 8, 'columnWidth' => '48%']],
        // Serie unica sin estado: acento de marca, no un ambar que sugiere aviso.
        'colors' => ['accent'],
        'dataLabels' => ['enabled' => false],
        'grid' => ['borderColor' => 'rgba(107,114,128,.18)'],
    ];
}

$extractionColumns = [
    'batch' => true,
    'business' => true,
    'contact' => true,
    'source' => true,
    'score' => true,
    'curation' => true,
    'note' => true,
    'status' => true,
    'received' => true,
    'actions' => true,
];

// ---------------------------------------------------------------------------
// MD4-400: mini dashboard de área. Los totales agregados arriba alimentan un
// catálogo de cinco bloques del que el área muestra cuatro. El dominio
// conserva cálculo, formato y destino; el partial compartido sólo compone
// slots, editor y persistencia. `extracciones_dashboard_v1` (GridStack del
// panel retirado) deja de montarse: este scope nuevo (`extractions_mini`) no
// reutiliza sus filas de `core_layouts`.
// ---------------------------------------------------------------------------
// Contexto que un bloque conserva al filtrar: cambiar de dimensión no puede
// perder la búsqueda, la curación, la prioridad, el contacto, la etiqueta, el
// estado de correo ni el lote activo que la lista ya tiene aplicados. Cada
// bloque sobrescribe únicamente `scope`/`status`.
$extractionsMiniContext = ['view' => 'extracciones', 'modo' => 'lista'];
if ($extractionSearch !== '') {
    $extractionsMiniContext['q'] = $extractionSearch;
}
if ($extractionQualification !== '') {
    $extractionsMiniContext['qualification'] = $extractionQualification;
}
if ($extractionPriority !== '') {
    $extractionsMiniContext['priority'] = $extractionPriority;
}
if ($extractionContactStatus !== '') {
    $extractionsMiniContext['contact_status'] = $extractionContactStatus;
}
if ($extractionTag !== '') {
    $extractionsMiniContext['tag'] = $extractionTag;
}
if ($extractionEmailState !== '') {
    $extractionsMiniContext['email_state'] = $extractionEmailState;
}
if ($extractionBatchId > 0) {
    $extractionsMiniContext['batch_id'] = (string) $extractionBatchId;
}
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$extractionsMiniCard = static function (string $id, string $label, int $value, string $tone, array $ownFilter) use ($extractionsMiniContext): array {
    $query = http_build_query(array_merge($extractionsMiniContext, $ownFilter));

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
$extractionsMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'lotes' => ['label' => 'Lotes', 'card' => $extractionsMiniCard('lotes', 'Lotes', $batchTotal, 'neutral', ['scope' => 'batches'])],
    'registros' => ['label' => 'Registros', 'card' => $extractionsMiniCard('registros', 'Registros', $recordTotal, 'neutral', ['scope' => 'records'])],
    'pendientes' => ['label' => 'Pendientes', 'card' => $extractionsMiniCard('pendientes', 'Pendientes', $pendingTotal, 'neutral', ['scope' => 'records', 'status' => 'pending_review'])],
    'revisados' => ['label' => 'Revisados', 'card' => $extractionsMiniCard('revisados', 'Revisados', $reviewedTotal, 'neutral', ['scope' => 'records', 'status' => 'reviewed'])],
    'descartados' => ['label' => 'Descartados', 'card' => $extractionsMiniCard('descartados', 'Descartados', $discardedTotal, 'neutral', ['scope' => 'records', 'status' => 'discarded'])],
];
// Cuatro slots iniciales según el inventario del plan: Lotes, Registros,
// Pendientes y Revisados (estado de entrada compacto). Descartados queda como
// alternativa seleccionable dentro del mismo catálogo de cinco. La descarga
// del ejecutable no entra en el catálogo: es una acción de la vista.
$extractionsMiniDefaults = ['lotes', 'registros', 'pendientes', 'revisados'];
?>

<div class="space-y-4">
        <?php ob_start(); ?>
            <a
                href="https://www.nexgestion.es/apps/nexleads.exe"
                target="_blank"
                rel="noopener"
                class="crm-mobile-fill inline-flex items-center justify-center px-4 h-10 rounded-md border border-tertiary/20 bg-tertiary/10 label-mono text-[10px] font-bold text-tertiary shadow-xs hover:brightness-105"
            >Descargar extractor</a>
        <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
        <?php
            $moduleHeroKey = 'extracciones';
            $moduleHeroTitle = 'Extracciones';
            $moduleHeroDescription = 'Lotes recibidos desde NEXGestión Extracción de Leads y pendientes de revisión comercial.';
            $moduleHeroOnCanvas = true;
            include __DIR__ . '/partials/module_hero.php';
        ?>
    <?php
        // MD4-400: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="extraction-records"]` /
        // `div[data-core-list="extraction-batches"]`, porque el compositor
        // CoreList gobierna su propio interior. `extractions_mini` estrena
        // scope en `core_layouts` en vez de reutilizar `extracciones_dashboard`
        // (el scope GridStack del panel retirado): esas filas describían la
        // geometría de cinco widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'extracciones-mini-dashboard',
            'scope' => 'extractions_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Extracciones',
            'catalog' => $extractionsMiniCatalog,
            'default_ids' => $extractionsMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0)),
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>

    <div data-extractions-list-summary class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <nav aria-label="Vista de extracciones" class="ui-selectable-track inline-flex w-fit items-center gap-1 rounded-md p-1 ring-1 ring-secondary/10">
            <a href="admin.php?view=extracciones&modo=lista&scope=records" hx-get="router.php?view=extracciones&modo=lista&scope=records" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records" <?php echo ui_selected_attribute($extractionScope === 'records', 'current'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-9 items-center rounded px-4 label-mono text-[10px] transition">
                Registros
            </a>
            <a href="admin.php?view=extracciones&modo=lista&scope=batches" hx-get="router.php?view=extracciones&modo=lista&scope=batches" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=batches" <?php echo ui_selected_attribute($extractionScope === 'batches', 'current'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-9 items-center rounded px-4 label-mono text-[10px] transition">
                Lotes
            </a>
        </nav>
    </div>

    <?php if ($selectedBatchSummary || $extractionStatus !== '' || $extractionQualification !== '' || $extractionPriority !== '' || $extractionContactStatus !== '' || $extractionEmailState !== ''): ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($selectedBatchSummary): ?>
                <span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>">Lote activo: <?php echo s((string) ($selectedBatchSummary['batch_name'] ?? 'Lote')); ?></span>
            <?php endif; ?>
            <?php if ($extractionStatus !== ''): ?>
                <span class="<?php echo ui_badge_classes('warning', 'soft', 'md', true); ?>">Estado: <?php echo s($extractionStatus); ?></span>
            <?php endif; ?>
            <?php if ($extractionQualification !== ''): ?>
                <span class="<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>">Curación: <?php echo s($qualificationOptions[$extractionQualification] ?? $extractionQualification); ?></span>
            <?php endif; ?>
            <?php if ($extractionPriority !== ''): ?>
                <span class="<?php echo ui_badge_classes('special', 'soft', 'md', true); ?>">Prioridad: <?php echo s($priorityOptions[$extractionPriority] ?? $extractionPriority); ?></span>
            <?php endif; ?>
            <?php if ($extractionContactStatus !== ''): ?>
                <span class="<?php echo ui_badge_classes('danger', 'soft', 'md', true); ?>">Contacto: <?php echo s($contactStatusOptions[$extractionContactStatus] ?? $extractionContactStatus); ?></span>
            <?php endif; ?>
            <?php if ($extractionEmailState !== ''): ?>
                <span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>"><?php echo $extractionEmailState === 'has_email' ? 'Solo con correo' : 'Solo sin correo'; ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($extractionsActionOk === true || $extractionsActionError): ?>
        <script>
        (function () {
            const type = <?php echo json_encode($extractionsActionError ? 'error' : 'success', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const message = <?php echo json_encode((string) ($extractionsActionError ?: ($extractionsActionMessage ?: 'Operación realizada correctamente.')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                window.CorePines.toast({ type, message });
                return;
            }
            if (window.crmNotify) {
                window.crmNotify(message, type === 'error' ? 'error' : 'success');
            }
        })();
        </script>
    <?php endif; ?>

    <?php if ($extractionBatches !== []): ?>
        <section class="rounded-2xl border border-secondary/15 bg-surface p-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Lotes recibidos</p>
                    <p class="mt-1 text-sm text-secondary">Selecciona un lote para concentrar revisión, filtros y conversión.</p>
                </div>
                <?php if ($selectedBatchSummary): ?>
                    <div class="rounded-xl border border-tertiary/15 bg-neutral/40 px-4 py-3 text-right">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Lote activo</p>
                        <p class="mt-1 font-semibold text-primary"><?php echo s((string) ($selectedBatchSummary['batch_name'] ?? 'Lote')); ?></p>
                        <p class="mt-1 text-xs text-secondary"><?php echo (int) ($selectedBatchSummary['pending_count'] ?? 0); ?> pendientes · <?php echo (int) ($selectedBatchSummary['reviewed_count'] ?? 0); ?> revisados · <?php echo (int) ($selectedBatchSummary['discarded_count'] ?? 0); ?> descartados</p>
                    </div>
                <?php endif; ?>
            </div>
                <div class="mt-4 flex flex-wrap gap-3">
                <a
                    href="admin.php?view=extracciones&modo=lista"
                    hx-get="router.php?view=extracciones&modo=lista&scope=<?php echo s($extractionScope); ?>"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=extracciones&modo=lista&scope=<?php echo s($extractionScope); ?>"
                    <?php echo ui_selected_attribute($extractionBatchId <= 0, 'current'); ?>
                    class="<?php echo ui_selectable_classes('card'); ?> rounded-xl border px-4 py-3 transition"
                >
                    <p class="label-mono text-[9px] uppercase tracking-[0.16em]">Todos los lotes</p>
                    <p class="mt-1 text-sm font-semibold">Vista global</p>
                </a>
                <?php foreach (array_slice($extractionBatches, 0, 12) as $batchCard): ?>
                    <?php $batchCardId = (int) ($batchCard['id'] ?? 0); ?>
                    <?php
                        $batchCardTotal = max(1, (int) ($batchCard['total_records'] ?? 0));
                        $batchCardPendingPct = (int) round((((int) ($batchCard['pending_count'] ?? 0)) / $batchCardTotal) * 100);
                        $batchCardReviewedPct = (int) round((((int) ($batchCard['reviewed_count'] ?? 0)) / $batchCardTotal) * 100);
                        $batchCardDiscardedPct = max(0, 100 - $batchCardPendingPct - $batchCardReviewedPct);
                    ?>
                    <a
                        href="admin.php?view=extracciones&modo=lista&batch_id=<?php echo $batchCardId; ?>"
                        hx-get="router.php?view=extracciones&modo=lista&scope=<?php echo s($extractionScope); ?>&batch_id=<?php echo $batchCardId; ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=extracciones&modo=lista&scope=<?php echo s($extractionScope); ?>&batch_id=<?php echo $batchCardId; ?>"
                        <?php echo ui_selected_attribute($extractionBatchId === $batchCardId, 'current'); ?>
                        class="<?php echo ui_selectable_classes('card'); ?> min-w-[220px] rounded-xl border px-4 py-3 transition"
                    >
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em]">#<?php echo $batchCardId; ?></p>
                        <p class="mt-1 text-sm font-semibold leading-5"><?php echo s((string) ($batchCard['batch_name'] ?? 'Lote')); ?></p>
                        <p class="mt-2 text-xs"><?php echo (int) ($batchCard['pending_count'] ?? 0); ?> pendientes · <?php echo (int) ($batchCard['total_records'] ?? 0); ?> registros</p>
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-secondary/10">
                            <div class="flex h-full">
                                <span class="bg-amber-400" style="width: <?php echo $batchCardPendingPct; ?>%"></span>
                                <span class="bg-emerald-500" style="width: <?php echo $batchCardReviewedPct; ?>%"></span>
                                <span class="bg-red-400" style="width: <?php echo $batchCardDiscardedPct; ?>%"></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ($selectedBatchSummary): ?>
                <?php
                    $selectedBatchName = (string) ($selectedBatchSummary['batch_name'] ?? 'Lote');
                    $selectedBatchQuery = trim((string) ($selectedBatchSummary['query_text'] ?? ''));
                    $selectedBatchTotalRecords = (int) ($selectedBatchSummary['total_records'] ?? 0);
                    $selectedBatchPending = (int) ($selectedBatchSummary['pending_count'] ?? 0);
                    $selectedBatchReviewed = (int) ($selectedBatchSummary['reviewed_count'] ?? 0);
                    $selectedBatchDiscarded = (int) ($selectedBatchSummary['discarded_count'] ?? 0);
                    $selectedBatchDate = trim((string) ($selectedBatchSummary['created_at'] ?? ''));
                ?>
                <div class="mt-4 rounded-2xl border border-secondary/15 bg-neutral/20 p-4">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex rounded-full px-3 py-1 label-mono text-[9px] uppercase tracking-[0.14em] <?php echo ui_badge_skin_classes('neutral'); ?>">Detalle del lote</span>
                                <span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>">#<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?></span>
                            </div>
                            <div>
                                <p class="text-lg font-semibold text-primary"><?php echo s($selectedBatchName); ?></p>
                                <p class="mt-1 text-sm text-secondary"><?php echo s($selectedBatchQuery !== '' ? $selectedBatchQuery : 'Sin consulta de origen disponible.'); ?></p>
                            </div>
                            <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Recibido: <?php echo s($selectedBatchDate !== '' ? $selectedBatchDate : 'N/D'); ?></p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div class="rounded-xl border border-secondary/15 bg-surface px-4 py-3">
                                <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Registros</p>
                                <p class="mt-2 text-2xl font-semibold text-primary"><?php echo number_format($selectedBatchTotalRecords); ?></p>
                            </div>
                            <div class="rounded-xl border border-amber-500/15 bg-amber-50/60 px-4 py-3">
                                <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-amber-700">Pendientes</p>
                                <p class="mt-2 text-2xl font-semibold text-amber-700"><?php echo number_format($selectedBatchPending); ?></p>
                            </div>
                            <div class="rounded-xl border border-emerald-500/15 bg-emerald-50 px-4 py-3">
                                <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-emerald-700">Revisados</p>
                                <p class="mt-2 text-2xl font-semibold text-emerald-700"><?php echo number_format($selectedBatchReviewed); ?></p>
                            </div>
                            <div class="rounded-xl border border-red-500/15 bg-red-50 px-4 py-3">
                                <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-red-700">Descartados</p>
                                <p class="mt-2 text-2xl font-semibold text-red-700"><?php echo number_format($selectedBatchDiscarded); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($extractionScope === 'records'): ?>
        <?php ob_start(); ?>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Estado</span>
                <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Estado: todos</option>
                    <option value="pending_review" <?php echo $extractionStatus === 'pending_review' ? 'selected' : ''; ?>>Pendiente</option>
                    <option value="reviewed" <?php echo $extractionStatus === 'reviewed' ? 'selected' : ''; ?>>Revisado</option>
                    <option value="discarded" <?php echo $extractionStatus === 'discarded' ? 'selected' : ''; ?>>Descartado</option>
                </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Lote</span>
                <select name="batch_id" data-core-select data-core-select-placeholder="Lote" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Lote: todos</option>
                    <?php foreach ($extractionBatches as $batchOption): ?>
                        <option value="<?php echo (int) ($batchOption['id'] ?? 0); ?>" <?php echo $extractionBatchId === (int) ($batchOption['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s((string) ($batchOption['batch_name'] ?? 'Lote')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Curación</span>
                <select name="qualification" data-core-select data-core-select-search="false" data-core-select-placeholder="Curación" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Curación: todas</option>
                    <?php foreach ($qualificationOptions as $qualificationKey => $qualificationLabel): ?>
                        <option value="<?php echo s($qualificationKey); ?>" <?php echo $extractionQualification === $qualificationKey ? 'selected' : ''; ?>><?php echo s($qualificationLabel); ?></option>
                    <?php endforeach; ?>
                </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Prioridad</span>
                    <select name="priority" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Prioridad: todas</option>
                        <?php foreach ($priorityOptions as $priorityKey => $priorityLabel): ?>
                            <option value="<?php echo s($priorityKey); ?>" <?php echo $extractionPriority === $priorityKey ? 'selected' : ''; ?>><?php echo s($priorityLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Contacto</span>
                    <select name="contact_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Contacto" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Contacto: todos</option>
                        <?php foreach ($contactStatusOptions as $contactStatusKey => $contactStatusLabel): ?>
                            <option value="<?php echo s($contactStatusKey); ?>" <?php echo $extractionContactStatus === $contactStatusKey ? 'selected' : ''; ?>><?php echo s($contactStatusLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Correo</span>
                    <select name="email_state" data-core-select data-core-select-search="false" data-core-select-placeholder="Correo" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Correo: todos</option>
                        <option value="has_email" <?php echo $extractionEmailState === 'has_email' ? 'selected' : ''; ?>>Con correo</option>
                        <option value="no_email" <?php echo $extractionEmailState === 'no_email' ? 'selected' : ''; ?>>Sin correo</option>
                    </select>
                </label>
                <label class="space-y-1">
                    <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Etiqueta</span>
                    <input type="text" name="tag" value="<?php echo s($extractionTag); ?>" placeholder="Etiqueta contiene..." class="<?php echo ui_field_classes('text'); ?>">
                </label>
            </div>
        <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

        <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex h-8 items-center gap-2 px-1 label-mono text-[10px] text-secondary transition hover:text-primary">
                <input id="extractions-select-all" type="checkbox" class="<?php echo ui_field_classes('choice'); ?>">
                Seleccionar página
            </label>

        <div id="extractions-bulk-bar" class="hidden min-w-0 flex-1 rounded-lg border border-secondary/15 bg-surface p-2.5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Selección activa</p>
                    <p id="extractions-bulk-count" class="mt-1 text-sm text-primary">0 registros seleccionados</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="extractions-bulk-manage" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Etiquetar y clasificar</button>
                    <button type="button" id="extractions-bulk-create-leads" class="rounded-md border border-blue-600/20 bg-blue-50 px-4 h-10 label-mono text-[10px] text-blue-700">Crear leads</button>
                    <button type="button" data-ex-bulk-status="reviewed" class="rounded-md border border-emerald-500/20 bg-emerald-50 px-4 h-10 label-mono text-[10px] text-emerald-700">Marcar revisados</button>
                    <button type="button" data-ex-bulk-status="discarded" class="<?php echo ui_button_classes('danger', 'md'); ?>">Descartar</button>
                </div>
            </div>
        </div>
        </div>
        <?php $coreListModeNavHtml = trim((string) ob_get_clean()); ?>
    <?php endif; ?>

    <?php if ($extractionScope === 'batches'): ?>
    <?php if ($selectedBatchSummary): ?>
        <?php
            $batchPreviewRows = array_slice(array_values(array_filter($extractionRows, static function (array $row) use ($extractionBatchId): bool {
                return (int) ($row['batch_id'] ?? 0) === (int) $extractionBatchId;
            })), 0, 6);
        ?>
        <section class="grid gap-4 xl:grid-cols-[1.2fr_.8fr]">
            <article class="rounded-2xl border border-secondary/15 bg-surface p-5">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Lote activo</p>
                        <h3 class="mt-2 text-xl font-display font-bold uppercase tracking-tight text-primary"><?php echo s((string) ($selectedBatchSummary['batch_name'] ?? 'Lote')); ?></h3>
                        <p class="mt-2 text-sm text-secondary"><?php echo s((string) (($selectedBatchSummary['query_text'] ?? '') !== '' ? $selectedBatchSummary['query_text'] : 'Sin consulta registrada')); ?></p>
                    </div>
                    <button type="button" hx-get="router.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>" class="<?php echo ui_button_classes('primary', 'md'); ?>">Abrir registros</button>
                </div>
                <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-secondary/15 bg-neutral/20 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Registros</p>
                        <p class="mt-2 text-2xl font-semibold text-primary"><?php echo number_format((int) ($selectedBatchSummary['total_records'] ?? 0)); ?></p>
                    </div>
                    <div class="rounded-xl border border-amber-500/15 bg-amber-50/60 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-amber-700">Pendientes</p>
                        <p class="mt-2 text-2xl font-semibold text-amber-700"><?php echo number_format((int) ($selectedBatchSummary['pending_count'] ?? 0)); ?></p>
                    </div>
                    <div class="rounded-xl border border-emerald-500/15 bg-emerald-50 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-emerald-700">Revisados</p>
                        <p class="mt-2 text-2xl font-semibold text-emerald-700"><?php echo number_format((int) ($selectedBatchSummary['reviewed_count'] ?? 0)); ?></p>
                    </div>
                    <div class="rounded-xl border border-red-500/15 bg-red-50 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-red-700">Descartados</p>
                        <p class="mt-2 text-2xl font-semibold text-red-700"><?php echo number_format((int) ($selectedBatchSummary['discarded_count'] ?? 0)); ?></p>
                    </div>
                </div>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-sky-500/15 bg-sky-50/60 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-sky-700">Con correo</p>
                        <p class="mt-2 text-2xl font-semibold text-sky-700"><?php echo number_format((int) ($selectedBatchSummary['with_email_count'] ?? 0)); ?></p>
                    </div>
                    <div class="rounded-xl border border-slate-400/15 bg-slate-50 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-slate-700">Sin correo</p>
                        <p class="mt-2 text-2xl font-semibold text-slate-700"><?php echo number_format((int) ($selectedBatchSummary['without_email_count'] ?? 0)); ?></p>
                    </div>
                    <div class="rounded-xl border border-blue-500/15 bg-blue-50 px-4 py-3">
                        <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-blue-700">Convertidos</p>
                        <p class="mt-2 text-2xl font-semibold text-blue-700"><?php echo number_format((int) ($selectedBatchSummary['converted_count'] ?? 0)); ?></p>
                    </div>
                </div>
                <div class="mt-5 rounded-xl border border-secondary/15 bg-neutral/20 px-4 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Recibido</p>
                            <p class="mt-2 text-sm text-primary"><?php echo s((string) ($selectedBatchSummary['created_at'] ?? '')); ?></p>
                        </div>
                        <form
                            hx-post="router.php?view=extracciones&modo=lista&scope=batches&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&action=set_batch_status"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=extracciones&modo=lista&scope=batches&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>"
                            class="flex flex-wrap gap-2"
                        >
                            <input type="hidden" name="batch_id" value="<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>">
                            <button type="submit" name="status" value="reviewing" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Marcar en revisión</button>
                            <button type="submit" name="status" value="reviewed" class="rounded-md border border-emerald-500/20 bg-emerald-50 px-3 h-9 label-mono text-[10px] text-emerald-700">Marcar revisado</button>
                        </form>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&status=pending_review" hx-get="router.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&status=pending_review" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&status=pending_review" class="rounded-md border border-amber-500/20 bg-amber-50 px-3 h-9 inline-flex items-center label-mono text-[10px] text-amber-700">Abrir solo pendientes</a>
                    <a href="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=has_email" hx-get="router.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=has_email" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=has_email" class="rounded-md border border-sky-500/20 bg-sky-50 px-3 h-9 inline-flex items-center label-mono text-[10px] text-sky-700">Abrir con correo</a>
                    <a href="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=no_email" hx-get="router.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=no_email" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo (int) ($selectedBatchSummary['id'] ?? 0); ?>&email_state=no_email" class="rounded-md border border-slate-400/20 bg-slate-50 px-3 h-9 inline-flex items-center label-mono text-[10px] text-slate-700">Abrir sin correo</a>
                </div>
            </article>
            <article class="rounded-2xl border border-secondary/15 bg-surface p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Vista previa</p>
                        <h3 class="mt-2 text-lg font-display font-bold uppercase tracking-tight text-primary">Primeros registros del lote</h3>
                    </div>
                </div>
                <div class="mt-4 space-y-3">
                    <?php if ($batchPreviewRows === []): ?>
                        <div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/10 px-4 py-5 text-sm text-secondary">Todavía no hay registros cargados para este lote en la vista previa.</div>
                    <?php else: ?>
                        <?php foreach ($batchPreviewRows as $previewRow): ?>
                            <?php
                                $previewName = trim((string) ($previewRow['business_name'] ?? 'Sin nombre'));
                                $previewAddress = trim((string) ($previewRow['address'] ?? ''));
                                $previewStatus = (string) ($previewRow['status'] ?? 'pending_review');
                                $previewStatusClass = $previewStatus === 'reviewed'
                                    ? ui_badge_classes('success', 'soft', 'md', true)
                                    : ($previewStatus === 'discarded'
                                        ? ui_badge_classes('danger', 'soft', 'md', true)
                                        : ui_badge_classes('neutral', 'soft', 'md', true));
                                $previewStatusLabel = $previewStatus === 'reviewed' ? 'Revisado' : ($previewStatus === 'discarded' ? 'Descartado' : 'Pendiente');
                            ?>
                            <div class="rounded-xl border border-secondary/15 bg-neutral/20 px-4 py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-medium text-primary"><?php echo s($previewName); ?></p>
                                        <p class="mt-1 text-sm leading-5 text-secondary"><?php echo s($previewAddress !== '' ? $previewAddress : 'Sin dirección'); ?></p>
                                    </div>
                                    <span class="<?php echo $previewStatusClass; ?>"><?php echo s($previewStatusLabel); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </article>
        </section>
    <?php else: ?>
        <section class="rounded-2xl border border-secondary/15 bg-surface p-6">
            <p class="label-mono text-[10px] text-secondary">Detalle de lote</p>
            <h3 class="mt-2 text-xl font-display font-bold uppercase tracking-tight text-primary">Selecciona un lote para profundizar</h3>
            <p class="mt-3 max-w-2xl text-sm text-secondary">Desde esta vista puedes comparar lotes, abrir su resumen operativo y luego entrar al workspace de registros solo cuando ya sepas qué lote quieres trabajar.</p>
        </section>
    <?php endif; ?>
    <?php ob_start(); ?>
                        <?php foreach ($extractionBatches as $batchRow): ?>
                            <?php $batchRowId = (int) ($batchRow['id'] ?? 0); ?>
                            <tr data-core-list-row data-core-list-row-key="<?php echo $batchRowId; ?>" class="border-t border-secondary/10 align-top transition-colors hover:bg-neutral/20">
                                <td data-core-list-column="batch" class="px-6 py-4">
                                    <div data-core-list-cell="meta">
                                        <p data-core-list-cell="primary"><?php echo s((string) ($batchRow['batch_name'] ?? 'Lote')); ?></p>
                                        <p data-core-list-cell="secondary" class="font-mono">#<?php echo $batchRowId; ?></p>
                                    </div>
                                </td>
                                <td data-core-list-column="query" class="px-6 py-4">
                                    <p><?php echo s((string) ($batchRow['query_text'] ?? 'Sin consulta')); ?></p>
                                </td>
                                <td data-core-list-column="totals" class="px-6 py-4">
                                    <p class="text-sm text-primary"><?php echo (int) ($batchRow['total_records'] ?? 0); ?> registros</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>"><?php echo (int) ($batchRow['pending_count'] ?? 0); ?> pendientes</span>
                                        <span class="<?php echo ui_badge_classes('success', 'soft', 'sm', true); ?>"><?php echo (int) ($batchRow['reviewed_count'] ?? 0); ?> revisados</span>
                                        <span class="<?php echo ui_badge_classes('danger', 'soft', 'sm', true); ?>"><?php echo (int) ($batchRow['discarded_count'] ?? 0); ?> descartados</span>
                                    </div>
                                </td>
                                <td data-core-list-column="status" class="px-6 py-4">
                                    <span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>"><?php echo s((string) ($batchRow['status'] ?? 'received')); ?></span>
                                </td>
                                <td data-core-list-column="received" class="px-6 py-4">
                                    <?php $batchReceivedTs = strtotime((string) ($batchRow['created_at'] ?? '')); ?>
                                    <?php if ($batchReceivedTs !== false): ?>
                                        <div data-core-list-cell="meta" data-core-list-cell-variant="datetime">
                                            <p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $batchReceivedTs)); ?></p>
                                            <p data-core-list-cell="secondary"><?php echo s(date('H:i', $batchReceivedTs)); ?></p>
                                        </div>
                                    <?php else: ?>
                                        <span data-core-list-cell="identifier"><?php echo s((string) ($batchRow['created_at'] ?? '')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-core-list-column="actions" class="px-6 py-4">
                                    <div class="flex justify-end gap-2">
                                        <a href="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo $batchRowId; ?>" hx-get="router.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo $batchRowId; ?>" hx-target="#main-content" hx-push-url="admin.php?view=extracciones&modo=lista&scope=records&batch_id=<?php echo $batchRowId; ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Abrir registros</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
    <?php
        $coreListRowsHtml = trim((string) ob_get_clean());
        $coreListDefinition = new ListDefinition(
            'extraction-batches',
            'Lotes de extracción',
            [
                new ListColumn('batch', 'Lote', static fn(array $row): string => ''),
                new ListColumn('query', 'Consulta', static fn(array $row): string => ''),
                new ListColumn('totals', 'Totales', static fn(array $row): string => ''),
                new ListColumn('status', 'Estado', static fn(array $row): string => ''),
                new ListColumn('received', 'Recibido', static fn(array $row): string => ''),
                new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
            ],
            search: ListSearch::disabled('Los lotes se consultan como inventario operativo completo.'),
            sort: ListSort::disabled('Los lotes conservan el orden de recepción del dominio.'),
            pagination: ListPagination::disabled('El inventario de lotes ya está limitado por la consulta operativa.'),
            navigation: new ListNavigation(
                'router.php?view=extracciones&modo=lista&scope=batches',
                'admin.php?view=extracciones&modo=lista&scope=batches'
            ),
            surface: new ListSurface('extraction-batches', 'extraction-batches-columns-v2', contractVersion: 'v2')
        );
        $coreListState = new ListState();
        $coreListResult = new ListResult($extractionBatches, count($extractionBatches), 'Sin lotes todavía.');
        $coreListFilterControlsHtml = '';
        $coreListModeNavHtml = '';
        $coreListSurfaceClass = 'space-y-2';
        // CRMUI-040: sin min-w fijo; celda de lote compuesta y fecha/hora compactada caben en 1280px.
        $coreListTableClass = 'w-full min-w-[820px] text-left border-collapse';
        include __DIR__ . '/partials/core_list_complete.php';
    ?>
    <?php else: ?>
    <?php ob_start(); ?>
                        <?php foreach ($extractionRows as $row): ?>
                            <?php
                                $emails = json_decode((string) ($row['emails_json'] ?? '[]'), true);
                                if (!is_array($emails)) $emails = [];
                                $primaryEmail = '';
                                foreach ($emails as $candidateEmail) {
                                    $candidateEmail = strtolower(trim((string) $candidateEmail));
                                    if ($candidateEmail !== '') {
                                        $primaryEmail = $candidateEmail;
                                        break;
                                    }
                                }
                                $phone = trim((string) ($row['phone_number'] ?? ''));
                                $linkedEntityType = trim((string) ($row['linked_entity_type'] ?? ''));
                                $linkedEntityId = (int) ($row['linked_entity_id'] ?? 0);
                                $duplicateEntityType = '';
                                $duplicateEntityId = 0;
                                $duplicateEntityName = '';
                                if ($linkedEntityType === '' || $linkedEntityId <= 0) {
                                    if ($primaryEmail !== '' && isset($duplicateProspectByEmail[$primaryEmail])) {
                                        $duplicateEntityType = 'prospect';
                                        $duplicateEntityId = (int) ($duplicateProspectByEmail[$primaryEmail]['id'] ?? 0);
                                        $duplicateEntityName = (string) ($duplicateProspectByEmail[$primaryEmail]['name'] ?? '');
                                    } elseif ($primaryEmail !== '' && isset($duplicateClientByEmail[$primaryEmail])) {
                                        $duplicateEntityType = 'client';
                                        $duplicateEntityId = (int) ($duplicateClientByEmail[$primaryEmail]['id'] ?? 0);
                                        $duplicateEntityName = (string) ($duplicateClientByEmail[$primaryEmail]['name'] ?? '');
                                    } elseif ($phone !== '' && isset($duplicateProspectByPhone[$phone])) {
                                        $duplicateEntityType = 'prospect';
                                        $duplicateEntityId = (int) ($duplicateProspectByPhone[$phone]['id'] ?? 0);
                                        $duplicateEntityName = (string) ($duplicateProspectByPhone[$phone]['name'] ?? '');
                                    } elseif ($phone !== '' && isset($duplicateClientByPhone[$phone])) {
                                        $duplicateEntityType = 'client';
                                        $duplicateEntityId = (int) ($duplicateClientByPhone[$phone]['id'] ?? 0);
                                        $duplicateEntityName = (string) ($duplicateClientByPhone[$phone]['name'] ?? '');
                                    }
                                }
                                $status = (string) ($row['status'] ?? 'pending_review');
                                $qualificationStatus = strtolower(trim((string) ($row['qualification_status'] ?? 'pendiente')));
                                if (!isset($qualificationOptions[$qualificationStatus])) {
                                    $qualificationStatus = 'pendiente';
                                }
                                $priorityLevel = strtolower(trim((string) ($row['priority_level'] ?? 'media')));
                                if (!isset($priorityOptions[$priorityLevel])) {
                                    $priorityLevel = 'media';
                                }
                                $contactStatus = strtolower(trim((string) ($row['contact_status'] ?? 'pending')));
                                if (!isset($contactStatusOptions[$contactStatus])) {
                                    $contactStatus = 'pending';
                                }
                                $contactChannel = trim((string) ($row['contact_channel'] ?? ''));
                                $lastContactedAt = trim((string) ($row['last_contacted_at'] ?? ''));
                                $lastContactNote = trim((string) ($row['last_contact_note'] ?? ''));
                                $quickNote = trim((string) ($row['quick_note'] ?? ''));
                                $imagePath = trim((string) ($row['image_path'] ?? ''));
                                $imageUrl = $imagePath !== '' ? $imagePath : '';
                                $statusLabel = 'Pendiente';
                                $statusClass = ui_badge_classes('neutral', 'soft', 'md', true);
                                if ($status === 'reviewed') {
                                    $statusLabel = 'Revisado';
                                    $statusClass = ui_badge_classes('success', 'soft', 'md', true);
                                } elseif ($status === 'discarded') {
                                    $statusLabel = 'Descartado';
                                    $statusClass = ui_badge_classes('danger', 'soft', 'md', true);
                                }
                                $openLinkedUrl = '';
                                $openLinkedLabel = '';
                                if ($linkedEntityType === 'prospect' && $linkedEntityId > 0) {
                                    $openLinkedUrl = 'router.php?view=prospectos&modo=detalle&id=' . $linkedEntityId;
                                    $openLinkedLabel = 'Abrir lead';
                                } elseif ($linkedEntityType === 'client' && $linkedEntityId > 0) {
                                    $openLinkedUrl = 'router.php?view=clientes&modo=detalle&id=' . $linkedEntityId;
                                    $openLinkedLabel = 'Abrir cliente';
                                } elseif ($duplicateEntityType === 'prospect' && $duplicateEntityId > 0) {
                                    $openLinkedUrl = 'router.php?view=prospectos&modo=detalle&id=' . $duplicateEntityId;
                                    $openLinkedLabel = 'Abrir lead';
                                } elseif ($duplicateEntityType === 'client' && $duplicateEntityId > 0) {
                                    $openLinkedUrl = 'router.php?view=clientes&modo=detalle&id=' . $duplicateEntityId;
                                    $openLinkedLabel = 'Abrir cliente';
                                }
                                $qualificationBadgeClass = match ($qualificationStatus) {
                                    'interesante' => ui_badge_classes('info', 'soft', 'md', true),
                                    'prioritario' => ui_badge_classes('warning', 'soft', 'md', true),
                                    'listo_lead' => ui_badge_classes('success', 'soft', 'md', true),
                                    default => ui_badge_classes('neutral', 'soft', 'md', true),
                                };
                                $priorityBadgeClass = match ($priorityLevel) {
                                    'alta' => ui_badge_classes('danger', 'soft', 'md', true),
                                    'media' => ui_badge_classes('warning', 'soft', 'md', true),
                                    default => ui_badge_classes('neutral', 'soft', 'md', true),
                                };
                                $contactBadgeClass = match ($contactStatus) {
                                    'contacted' => ui_badge_classes('info', 'soft', 'md', true),
                                    'replied' => ui_badge_classes('success', 'soft', 'md', true),
                                    'bounced' => ui_badge_classes('warning', 'soft', 'md', true),
                                    'do_not_contact' => ui_badge_classes('danger', 'soft', 'md', true),
                                    default => ui_badge_classes('neutral', 'soft', 'md', true),
                                };
                                $automationKey = $contactChannel !== '' ? strtolower($contactChannel) : 'none';
                                $automationBadgeLabel = match ($automationKey) {
                                    'n8n' => 'n8n',
                                    'email' => 'Email',
                                    'whatsapp' => 'WhatsApp',
                                    'manual' => 'Manual',
                                    default => 'Sin automatización',
                                };
                                // El canal de automatizacion NO es un estado: lo
                                // dice la etiqueta, no el color. Todos neutros.
                                $automationBadgeClass = ui_badge_classes('neutral', 'soft', 'md', true);
                                $rowToneClass = match ($qualificationStatus) {
                                    'prioritario' => 'after:absolute after:inset-y-0 after:left-0 after:w-1 after:rounded-l-2xl after:bg-amber-400',
                                    'listo_lead' => 'after:absolute after:inset-y-0 after:left-0 after:w-1 after:rounded-l-2xl after:bg-emerald-500',
                                    'interesante' => 'after:absolute after:inset-y-0 after:left-0 after:w-1 after:rounded-l-2xl after:bg-sky-500',
                                    default => '',
                                };
                            ?>
                            <?php $rowHistory = $recordEventsById[(int) ($row['id'] ?? 0)] ?? []; ?>
                            <tr
                                class="relative border-t border-secondary/10 align-top transition-colors odd:bg-white even:bg-neutral/10 hover:bg-neutral/20 <?php echo s($rowToneClass); ?>"
                                data-core-list-row
                                data-core-list-row-key="<?php echo (int) ($row['id'] ?? 0); ?>"
                                data-extraction-row="1"
                                data-record-id="<?php echo (int) ($row['id'] ?? 0); ?>"
                                data-qualification="<?php echo s($qualificationStatus); ?>"
                                data-priority="<?php echo s($priorityLevel); ?>"
                                data-contact-status="<?php echo s($contactStatus); ?>"
                                data-contact-channel="<?php echo s($contactChannel); ?>"
                                data-last-contacted-at="<?php echo s($lastContactedAt); ?>"
                                data-last-contact-note="<?php echo s($lastContactNote); ?>"
                                data-note="<?php echo s($quickNote); ?>"
                                data-tags="<?php echo s(trim((string) ($row['tags_text'] ?? ''))); ?>"
                                data-history="<?php echo s((string) json_encode($rowHistory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                data-can-create-lead="<?php echo ($linkedEntityType === '' && $linkedEntityId <= 0 && $duplicateEntityType === '' && $duplicateEntityId <= 0) ? '1' : '0'; ?>"
                            >
                                <td data-core-list-column="selection" class="px-4 py-4">
                                    <input type="checkbox" data-ex-select-row="1" value="<?php echo (int) ($row['id'] ?? 0); ?>" class="<?php echo ui_field_classes('choice'); ?>">
                                </td>
                                <td data-core-list-column="batch" data-ex-col="batch" class="px-6 py-4">
                                    <div data-core-list-cell="meta">
                                        <p data-core-list-cell="primary"><?php echo s((string) ($row['batch_name'] ?? 'Lote')); ?></p>
                                        <p data-core-list-cell="secondary" class="font-mono">#<?php echo (int) ($row['batch_id'] ?? 0); ?></p>
                                    </div>
                                </td>
                                <td data-core-list-column="business" data-ex-col="business" class="px-6 py-4">
                                    <div class="flex items-start gap-3">
                                        <?php if ($imageUrl !== ''): ?>
                                            <a href="<?php echo s($imageUrl); ?>" target="_blank" rel="noopener" class="shrink-0">
                                                <img src="<?php echo s($imageUrl); ?>" alt="" class="h-12 w-12 rounded-xl border border-secondary/15 object-cover bg-neutral/20">
                                            </a>
                                        <?php else: ?>
                                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-dashed border-secondary/15 bg-neutral/10 label-mono text-[8px] uppercase tracking-[0.14em] text-secondary">Sin imagen</div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <button type="button" data-ex-action="detail" class="text-left font-semibold text-primary hover:text-tertiary"><?php echo s((string) ($row['business_name'] ?? 'Sin nombre')); ?></button>
                                                <?php if ((float) ($row['reviews_average'] ?? 0) >= 4): ?>
                                                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>">Buen rating</span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mt-1 text-sm leading-5 text-secondary"><?php echo s((string) ($row['address'] ?? 'Sin dirección')); ?></p>
                                            <?php if ($imageUrl !== ''): ?>
                                                <a href="<?php echo s($imageUrl); ?>" target="_blank" rel="noopener" class="mt-2 inline-block text-sm text-tertiary underline">Abrir imagen</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-core-list-column="contact" data-ex-col="contact" class="px-6 py-4">
                                    <p class="text-sm text-primary"><?php echo s((string) ($row['phone_number'] ?? 'Sin teléfono')); ?></p>
                                    <p class="mt-1 text-sm leading-5 text-secondary"><?php echo s($emails !== [] ? implode(', ', $emails) : 'Sin correos'); ?></p>
                                    <?php if ((string) ($row['website'] ?? '') !== ''): ?>
                                        <a href="<?php echo s((string) $row['website']); ?>" target="_blank" rel="noopener" class="mt-2 inline-block text-sm text-tertiary underline">Abrir web</a>
                                    <?php endif; ?>
                                </td>
                                <td data-core-list-column="source" data-ex-col="source" class="px-6 py-4">
                                    <p class="text-sm text-primary"><?php echo s((string) ($row['query_text'] ?? 'Extracción')); ?></p>
                                    <p class="mt-1 label-mono text-[9px] uppercase tracking-[0.16em] text-secondary"><?php echo s((string) ($row['place_type'] ?? 'maps')); ?></p>
                                </td>
                                <td data-core-list-column="score" data-ex-col="score" class="px-6 py-4">
                                    <p class="font-semibold text-primary"><?php echo s(number_format((float) ($row['reviews_average'] ?? 0), 1)); ?></p>
                                    <p class="mt-1 text-sm text-secondary"><?php echo (int) ($row['reviews_count'] ?? 0); ?> reseñas</p>
                                </td>
                                <td data-core-list-column="curation" data-ex-col="curation" class="px-6 py-4">
                                    <div class="space-y-3 min-w-[160px]">
                                        <div class="flex flex-wrap gap-2">
                                            <span data-ex-qualification-badge="1" class="<?php echo $qualificationBadgeClass; ?>"><?php echo s($qualificationOptions[$qualificationStatus] ?? 'Pendiente'); ?></span>
                                            <span data-ex-priority-badge="1" class="<?php echo $priorityBadgeClass; ?>"><?php echo s($priorityOptions[$priorityLevel] ?? 'Media'); ?></span>
                                        </div>
                                        <button type="button" data-ex-action="manage" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Gestionar rápido</button>
                                    </div>
                                </td>
                                <td data-core-list-column="note" data-ex-col="note" class="px-6 py-4">
                                    <div class="min-w-[170px]">
                                        <?php $tagsText = trim((string) ($row['tags_text'] ?? '')); ?>
                                        <?php if ($tagsText !== ''): ?>
                                            <div data-ex-tags-preview="1" class="mb-2 flex flex-wrap gap-2">
                                                <?php foreach (array_filter(array_map('trim', preg_split('/,/', $tagsText) ?: [])) as $tagLabel): ?>
                                                    <button type="button" data-ex-filter-tag="<?php echo s($tagLabel); ?>" class="inline-flex rounded-full border border-tertiary/20 bg-tertiary/10 px-2 py-1 label-mono text-[9px] uppercase tracking-[0.12em] text-tertiary hover:brightness-105"><?php echo s($tagLabel); ?></button>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <p data-ex-note-preview="1" class="text-sm leading-5 text-secondary"><?php echo s($quickNote !== '' ? $quickNote : 'Sin nota rápida'); ?></p>
                                    </div>
                                </td>
                                <td data-core-list-column="status" data-ex-col="status" class="px-6 py-4">
                                    <div class="space-y-2 min-w-[150px]">
                                        <div>
                                            <p class="label-mono text-[8px] uppercase tracking-[0.14em] text-secondary">Estado comercial</p>
                                            <span data-ex-status-badge="1" data-ex-badge-extra="mt-1" class="mt-1 <?php echo $statusClass; ?>">
                                                <?php echo s($statusLabel); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <p class="label-mono text-[8px] uppercase tracking-[0.14em] text-secondary">Contacto</p>
                                            <span data-ex-contact-badge="1" data-ex-badge-extra="mt-1" class="mt-1 <?php echo $contactBadgeClass; ?>">
                                                <?php echo s($contactStatusOptions[$contactStatus] ?? 'Sin contacto'); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <p class="label-mono text-[8px] uppercase tracking-[0.14em] text-secondary">Automatización</p>
                                            <span data-ex-automation-badge="1" data-ex-badge-extra="mt-1" class="mt-1 <?php echo $automationBadgeClass; ?>">
                                                <?php echo s($automationBadgeLabel); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php $hasContactMeta = ($contactChannel !== '' || $lastContactedAt !== ''); ?>
                                    <p data-ex-contact-meta="1" class="mt-2 text-xs leading-5 text-secondary<?php echo $hasContactMeta ? '' : ' hidden'; ?>">
                                            <?php echo s($contactChannel !== '' ? strtoupper($contactChannel) : ''); ?>
                                            <?php echo ($contactChannel !== '' && $lastContactedAt !== '') ? ' · ' : ''; ?>
                                            <?php echo s($lastContactedAt); ?>
                                    </p>
                                    <p data-ex-contact-note="1" class="mt-1 text-xs leading-5 text-secondary<?php echo $lastContactNote !== '' ? '' : ' hidden'; ?>"><?php echo s($lastContactNote); ?></p>
                                    <?php if ($linkedEntityType === 'prospect' && $linkedEntityId > 0): ?>
                                        <p class="mt-2 label-mono text-[9px] uppercase tracking-[0.14em] text-emerald-700">Convertido a lead #<?php echo $linkedEntityId; ?></p>
                                    <?php elseif ($duplicateEntityType !== '' && $duplicateEntityId > 0): ?>
                                        <p class="mt-2 label-mono text-[9px] uppercase tracking-[0.14em] text-amber-700">Duplicado en <?php echo $duplicateEntityType === 'client' ? 'cliente' : 'lead'; ?> #<?php echo $duplicateEntityId; ?></p>
                                    <?php endif; ?>
                                </td>
                                <td data-core-list-column="received" data-ex-col="received" class="px-6 py-4">
                                    <?php $exRowReceivedTs = strtotime((string) ($row['created_at'] ?? '')); ?>
                                    <?php if ($exRowReceivedTs !== false): ?>
                                        <div data-core-list-cell="meta" data-core-list-cell-variant="datetime">
                                            <p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $exRowReceivedTs)); ?></p>
                                            <p data-core-list-cell="secondary"><?php echo s(date('H:i', $exRowReceivedTs)); ?></p>
                                        </div>
                                    <?php else: ?>
                                        <span data-core-list-cell="identifier"><?php echo s((string) ($row['created_at'] ?? '')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-core-list-column="actions" data-ex-col="actions" class="px-6 py-4">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <button type="button" data-ex-action="menu" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Acciones</button>
                                        <?php if ($linkedEntityType === 'prospect' && $linkedEntityId > 0): ?>
                                            <button type="button" hx-get="<?php echo s($openLinkedUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $openLinkedUrl)); ?>" class="<?php echo ui_button_classes('secondary', 'md', true); ?>"><?php echo s($openLinkedLabel); ?></button>
                                        <?php elseif ($duplicateEntityType !== '' && $duplicateEntityId > 0): ?>
                                            <button type="button" hx-get="<?php echo s($openLinkedUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $openLinkedUrl)); ?>" class="rounded-md border border-amber-500/20 bg-amber-50 px-3 h-9 label-mono text-[10px] text-amber-700"><?php echo s($openLinkedLabel); ?></button>
                                        <?php else: ?>
                                            <button type="button" data-ex-action="create-lead" class="rounded-md border border-blue-600/20 bg-blue-50 px-3 h-9 label-mono text-[10px] text-blue-700">Crear lead</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
    <?php
        $coreListRowsHtml = trim((string) ob_get_clean());
        $extractionBatchFilterOptions = ['' => 'Todos los lotes'];
        foreach ($extractionBatches as $batchOption) {
            $batchOptionId = (int) ($batchOption['id'] ?? 0);
            if ($batchOptionId > 0) {
                $extractionBatchFilterOptions[(string) $batchOptionId] = (string) ($batchOption['batch_name'] ?? 'Lote');
            }
        }
        $coreListDefinition = new ListDefinition(
            'extraction-records',
            'Registros de extracción',
            [
                new ListColumn('selection', 'Selección', static fn(array $row): string => '', align: 'center', headerClass: 'w-20'),
                new ListColumn('batch', 'Lote', static fn(array $row): string => ''),
                new ListColumn('business', 'Negocio', static fn(array $row): string => ''),
                new ListColumn('contact', 'Contacto', static fn(array $row): string => ''),
                new ListColumn('source', 'Origen', static fn(array $row): string => ''),
                new ListColumn('score', 'Rating', static fn(array $row): string => ''),
                new ListColumn('curation', 'Curación', static fn(array $row): string => ''),
                new ListColumn('note', 'Nota rápida', static fn(array $row): string => ''),
                new ListColumn('status', 'Estado', static fn(array $row): string => ''),
                new ListColumn('received', 'Recibido', static fn(array $row): string => ''),
                new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
            ],
            [
                new ListFilter('status', 'Estado', 'select', [
                    '' => 'Todos',
                    'pending_review' => 'Pendiente',
                    'reviewed' => 'Revisado',
                    'discarded' => 'Descartado',
                ]),
                new ListFilter('batch_id', 'Lote', 'select', $extractionBatchFilterOptions),
                new ListFilter('qualification', 'Curación', 'select', ['' => 'Todas'] + $qualificationOptions),
                new ListFilter('priority', 'Prioridad', 'select', ['' => 'Todas'] + $priorityOptions),
                new ListFilter('contact_status', 'Contacto', 'select', ['' => 'Todos'] + $contactStatusOptions),
                new ListFilter('email_state', 'Correo', 'select', [
                    '' => 'Todos',
                    'has_email' => 'Con correo',
                    'no_email' => 'Sin correo',
                ]),
                new ListFilter('tag', 'Etiqueta', 'text'),
            ],
            search: ListSearch::server('q', 'Buscar negocio, lote, web o teléfono...', ['business_name', 'address', 'website', 'phone_number', 'batch_name']),
            sort: new ListSort([
                'received_desc' => 'Recientes',
                'received_asc' => 'Antiguos',
                'name_asc' => 'Negocio',
                'status_asc' => 'Estado',
            ], 'received_desc'),
            pagination: ListPagination::paged([10, 25, 50, 100], 25),
            navigation: new ListNavigation(
                'router.php?view=extracciones&modo=lista&scope=records',
                'admin.php?view=extracciones&modo=lista&scope=records'
            ),
            surface: new ListSurface('extraction-records', 'extraction-records-columns-v2', contractVersion: 'v2')
        );
        $coreListState = new ListState(
            search: $extractionSearch,
            filters: [
                'status' => $extractionStatus,
                'batch_id' => $extractionBatchId > 0 ? (string) $extractionBatchId : '',
                'qualification' => $extractionQualification,
                'priority' => $extractionPriority,
                'contact_status' => $extractionContactStatus,
                'email_state' => $extractionEmailState,
                'tag' => $extractionTag,
            ],
            sort: $extractionSort,
            page: $extractionPage,
            perPage: $extractionPerPage
        );
        $coreListResult = new ListResult($extractionRows, $extractionTotal, 'No hay extracciones con los filtros actuales.');
        $coreListSurfaceClass = 'space-y-2';
            // CRMUI-040: 11 columnas de curación de leads (imagen, negocio, contacto, 3 badges de estado,
            // notas/etiquetas, acciones) no caben en 1280px sin perder información operativa. Se compactó
            // fecha/hora y los anchos internos de curación/nota/estado (190->160, 200->170, 180->150px),
            // pero se conserva un min-w reducido porque ocultar columnas de curación excede el alcance de
            // este lote (CRMUI-040 es densidad visual, no rediseño de columnas). Pendiente para un lote de
            // columnas opcionales por breakpoint.
        $coreListTableClass = 'w-full min-w-[1320px] text-left border-collapse';
        $coreListTableBodyAttributes = ['id' => 'extractions-grid-body', 'data-auto-animate' => '1'];
        include __DIR__ . '/partials/core_list_complete.php';
    ?>

    <?php endif; ?>
</div>

<div id="extractions-quick-modal" class="hidden fixed inset-0 z-[210]">
    <div id="extractions-quick-modal-backdrop" class="absolute inset-0 bg-primary/45"></div>
    <div class="relative flex h-full items-center justify-center p-4">
        <div class="w-full max-w-2xl rounded-lg border border-secondary/20 bg-surface shadow-xl">
            <div class="flex items-center justify-between border-b border-secondary/10 px-6 py-4">
                <div>
                    <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Prospección rápida</p>
                    <h3 id="extractions-quick-modal-title" class="mt-1 text-xl font-display font-bold tracking-tight text-primary uppercase">Editar ficha</h3>
                </div>
                <button type="button" id="extractions-quick-modal-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <form id="extractions-quick-form" class="space-y-5 px-6 py-5">
                <input type="hidden" name="record_id" value="">
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Curación</span>
                        <select name="qualification_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Curación" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($qualificationOptions as $qualificationKey => $qualificationLabel): ?>
                                <option value="<?php echo s($qualificationKey); ?>"><?php echo s($qualificationLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Prioridad</span>
                        <select name="priority_level" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($priorityOptions as $priorityKey => $priorityLabel): ?>
                                <option value="<?php echo s($priorityKey); ?>"><?php echo s($priorityLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Contacto</span>
                        <select name="contact_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Contacto" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($contactStatusOptions as $contactKey => $contactLabel): ?>
                                <option value="<?php echo s($contactKey); ?>"><?php echo s($contactLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Canal</span>
                        <select name="contact_channel" data-core-select data-core-select-search="false" data-core-select-placeholder="Canal" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="manual">Manual</option>
                            <option value="email">Email</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="n8n">n8n</option>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Nota de contacto</span>
                        <input type="text" name="last_contact_note" maxlength="1000" class="<?php echo ui_field_classes('text'); ?>" placeholder="Primer email enviado, respondió, no contactar...">
                    </label>
                </div>
                <label class="block space-y-2">
                    <span class="label-mono text-[10px] text-secondary">Nota rápida</span>
                    <textarea name="quick_note" rows="5" maxlength="1000" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Añadir observación operativa, siguientes pasos o contexto comercial..."></textarea>
                </label>
                <label class="block space-y-2">
                    <span class="label-mono text-[10px] text-secondary">Etiquetas</span>
                    <input type="text" name="tags_text" class="<?php echo ui_field_classes('text'); ?>" placeholder="premium, franquicia, sin email, visita física...">
                </label>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" id="extractions-quick-form-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar ficha</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="extractions-bulk-modal" class="hidden fixed inset-0 z-[211]">
    <div id="extractions-bulk-modal-backdrop" class="absolute inset-0 bg-primary/45"></div>
    <div class="relative flex h-full items-center justify-center p-4">
        <div class="w-full max-w-xl rounded-lg border border-secondary/20 bg-surface shadow-xl">
            <div class="flex items-center justify-between border-b border-secondary/10 px-6 py-4">
                <div>
                    <p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Selección masiva</p>
                    <h3 class="mt-1 text-xl font-display font-bold tracking-tight text-primary uppercase">Etiquetar y clasificar</h3>
                </div>
                <button type="button" id="extractions-bulk-modal-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <form id="extractions-bulk-form" class="space-y-5 px-6 py-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Curación</span>
                        <select name="qualification_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Curación" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="">No cambiar</option>
                            <?php foreach ($qualificationOptions as $qualificationKey => $qualificationLabel): ?>
                                <option value="<?php echo s($qualificationKey); ?>"><?php echo s($qualificationLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Prioridad</span>
                        <select name="priority_level" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="">No cambiar</option>
                            <?php foreach ($priorityOptions as $priorityKey => $priorityLabel): ?>
                                <option value="<?php echo s($priorityKey); ?>"><?php echo s($priorityLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Contacto</span>
                        <select name="contact_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Contacto" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="">No cambiar</option>
                            <?php foreach ($contactStatusOptions as $contactKey => $contactLabel): ?>
                                <option value="<?php echo s($contactKey); ?>"><?php echo s($contactLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Canal</span>
                        <select name="contact_channel" data-core-select data-core-select-search="false" data-core-select-placeholder="Canal" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="manual">Manual</option>
                            <option value="email">Email</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="n8n">n8n</option>
                        </select>
                    </label>
                    <label class="space-y-2">
                        <span class="label-mono text-[10px] text-secondary">Nota de contacto</span>
                        <input type="text" name="last_contact_note" maxlength="1000" class="<?php echo ui_field_classes('text'); ?>" placeholder="Se aplicará a la selección si hay cambio de contacto">
                    </label>
                </div>
                <label class="block space-y-2">
                    <span class="label-mono text-[10px] text-secondary">Etiquetas a añadir</span>
                    <input type="text" name="tags_text" class="<?php echo ui_field_classes('text'); ?>" placeholder="premium, franquicia, revisar mapa...">
                </label>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" id="extractions-bulk-form-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Aplicar a la selección</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    if (window.__extractionsViewAbortController instanceof AbortController) {
        window.__extractionsViewAbortController.abort();
    }
    const extractionViewAbortController = new AbortController();
    window.__extractionsViewAbortController = extractionViewAbortController;
    const extractionViewSignal = extractionViewAbortController.signal;
    const modal = document.getElementById('extractions-quick-modal');
    const modalBackdrop = document.getElementById('extractions-quick-modal-backdrop');
    const modalClose = document.getElementById('extractions-quick-modal-close');
    const modalCancel = document.getElementById('extractions-quick-form-cancel');
    const modalTitle = document.getElementById('extractions-quick-modal-title');
    const quickForm = document.getElementById('extractions-quick-form');
    const bulkBar = document.getElementById('extractions-bulk-bar');
    const bulkCount = document.getElementById('extractions-bulk-count');
    const selectAllToggle = document.getElementById('extractions-select-all');
    const bulkManageBtn = document.getElementById('extractions-bulk-manage');
    const bulkCreateLeadsBtn = document.getElementById('extractions-bulk-create-leads');
    const bulkStatusButtons = Array.from(document.querySelectorAll('[data-ex-bulk-status]'));
    const bulkModal = document.getElementById('extractions-bulk-modal');
    const bulkModalBackdrop = document.getElementById('extractions-bulk-modal-backdrop');
    const bulkModalClose = document.getElementById('extractions-bulk-modal-close');
    const bulkModalCancel = document.getElementById('extractions-bulk-form-cancel');
    const bulkForm = document.getElementById('extractions-bulk-form');
    let currentRow = null;

    const qualificationLabels = {
        pendiente: 'Pendiente',
        interesante: 'Interesante',
        prioritario: 'Prioritario',
        listo_lead: 'Listo para lead',
    };
    // Las clases salen enteras de la primitiva PHP: este bloque y el marcado
    // que pinta el servidor tienen que decir exactamente lo mismo.
    const qualificationClasses = {
        pendiente: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        interesante: '<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>',
        prioritario: '<?php echo ui_badge_classes('warning', 'soft', 'md', true); ?>',
        listo_lead: '<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>',
    };
    const priorityLabels = { baja: 'Baja', media: 'Media', alta: 'Alta' };
    const priorityClasses = {
        baja: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        media: '<?php echo ui_badge_classes('warning', 'soft', 'md', true); ?>',
        alta: '<?php echo ui_badge_classes('danger', 'soft', 'md', true); ?>',
    };
    const contactLabels = {
        pending: 'Sin contacto',
        contacted: 'Contactado',
        replied: 'Respondió',
        bounced: 'Rebotó',
        do_not_contact: 'No contactar',
    };
    const contactClasses = {
        pending: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        contacted: '<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>',
        replied: '<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>',
        bounced: '<?php echo ui_badge_classes('warning', 'soft', 'md', true); ?>',
        do_not_contact: '<?php echo ui_badge_classes('danger', 'soft', 'md', true); ?>',
    };
    const automationLabels = {
        n8n: 'n8n',
        email: 'Email',
        whatsapp: 'WhatsApp',
        manual: 'Manual',
        none: 'Sin automatización',
    };
    const automationClasses = {
        n8n: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        email: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        whatsapp: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        manual: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        none: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
    };
    const statusLabels = {
        pending_review: 'Pendiente',
        reviewed: 'Revisado',
        discarded: 'Descartado',
    };
    const statusClasses = {
        pending_review: '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>',
        reviewed: '<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>',
        discarded: '<?php echo ui_badge_classes('danger', 'soft', 'md', true); ?>',
    };

    const showToast = (type, message) => {
        if (window.CorePines) {
            window.CorePines.toast({ type, message });
            return;
        }
        if (window.crmNotify) {
            window.crmNotify(message, type === 'error' ? 'error' : 'success');
        }
    };

    const openContextMenu = (row, x, y) => {
        if (!(row instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        currentRow = row;
        const canCreateLead = row.dataset.canCreateLead === '1';
        window.CorePines.openContextMenu({
            x,
            y,
            items: [
                { label: 'Ver detalle', onClick: () => handleContextAction(row, 'detail') },
                { label: 'Editar ficha', onClick: () => handleContextAction(row, 'manage') },
                { label: 'Crear lead', disabled: !canCreateLead, onClick: () => handleContextAction(row, 'create_lead') },
                { label: 'Marcar revisado', onClick: () => handleContextAction(row, 'reviewed') },
                { label: 'Marcar interesante', onClick: () => handleContextAction(row, 'interesting') },
                { label: 'Marcar prioritario', onClick: () => handleContextAction(row, 'priority') },
                { label: 'Listo para lead', onClick: () => handleContextAction(row, 'ready') },
                { label: 'Marcar contactado', onClick: () => handleContextAction(row, 'contacted') },
                { label: 'Marcar respondió', onClick: () => handleContextAction(row, 'replied') },
                { label: 'No contactar', onClick: () => handleContextAction(row, 'do_not_contact') },
                { label: 'Descartar', danger: true, onClick: () => handleContextAction(row, 'discarded') },
            ],
        });
    };

    const openQuickModal = (row) => {
        if (!(row instanceof HTMLElement) || !modal || !quickForm) return;
        currentRow = row;
        const business = row.querySelector('[data-ex-col="business"] p');
        if (modalTitle) {
            modalTitle.textContent = business ? `Editar ficha · ${business.textContent.trim()}` : 'Editar ficha';
        }
        quickForm.record_id.value = String(row.dataset.recordId || '');
        quickForm.qualification_status.value = String(row.dataset.qualification || 'pendiente');
        quickForm.priority_level.value = String(row.dataset.priority || 'media');
        quickForm.contact_status.value = String(row.dataset.contactStatus || 'pending');
        quickForm.contact_channel.value = String(row.dataset.contactChannel || 'manual');
        quickForm.last_contact_note.value = String(row.dataset.lastContactNote || '');
        quickForm.quick_note.value = String(row.dataset.note || '');
        quickForm.tags_text.value = String(row.dataset.tags || '');
        modal.classList.remove('hidden');
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(modal));
        }
    };

    const closeQuickModal = () => {
        modal?.classList.add('hidden');
    };
    const closeBulkModal = () => {
        bulkModal?.classList.add('hidden');
    };
    const readRowHistory = (row) => {
        if (!(row instanceof HTMLElement)) return [];
        try {
            const parsed = JSON.parse(String(row.dataset.history || '[]'));
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    };
    const openDetailSlideover = (row) => {
        if (!(row instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
        const business = row.querySelector('[data-ex-col="business"] button, [data-ex-col="business"] p');
        const address = row.querySelector('[data-ex-col="business"] p:nth-of-type(2)');
        const phone = row.querySelector('[data-ex-col="contact"] p');
        const email = row.querySelector('[data-ex-col="contact"] p:nth-of-type(2)');
        const website = row.querySelector('[data-ex-col="contact"] a');
        const image = row.querySelector('[data-ex-col="business"] img');
        const lot = row.querySelector('[data-ex-col="batch"] p');
        const source = row.querySelector('[data-ex-col="source"] p');
        const rating = row.querySelector('[data-ex-col="score"] p');
        const status = row.querySelector('[data-ex-status-badge="1"]');
        const contact = row.querySelector('[data-ex-contact-badge="1"]');
        const automation = row.querySelector('[data-ex-automation-badge="1"]');
        const qualification = row.querySelector('[data-ex-qualification-badge="1"]');
        const priority = row.querySelector('[data-ex-priority-badge="1"]');
        const note = row.querySelector('[data-ex-note-preview="1"]');
        const contactMeta = row.querySelector('[data-ex-contact-meta="1"]');
        const contactNote = row.querySelector('[data-ex-contact-note="1"]');
        const tagsWrap = row.querySelector('[data-ex-tags-preview="1"]');
        const history = readRowHistory(row);
        const historyHtml = history.length > 0
            ? history.map((item) => `
                <div class="rounded-xl border border-secondary/15 bg-neutral/20 p-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm font-medium text-primary">${String(item.message || 'Movimiento registrado')}</p>
                        <span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">${String(item.created_at || '')}</span>
                    </div>
                    <p class="mt-1 text-xs text-secondary">${String(item.actor_name || 'Sistema')}</p>
                </div>
            `).join('')
            : '<div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/10 p-4 text-sm text-secondary">Todavía no hay movimientos registrados para esta extracción.</div>';
        const html = `
            <div class="space-y-5">
                <div class="flex items-start gap-4">
                    ${image ? `<img src="${image.getAttribute('src') || ''}" alt="" class="h-24 w-24 rounded-xl border border-secondary/15 object-cover bg-neutral/20">` : '<div class="flex h-24 w-24 items-center justify-center rounded-xl border border-dashed border-secondary/15 bg-neutral/10 label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Sin imagen</div>'}
                    <div class="space-y-2">
                        <h4 class="text-xl font-display font-bold text-primary uppercase tracking-tight">${business ? business.textContent.trim() : 'Extracción'}</h4>
                        <p class="text-sm text-secondary">${address ? address.textContent.trim() : 'Sin dirección'}</p>
                        <div class="flex flex-wrap gap-2">
                            ${qualification ? qualification.outerHTML : ''}
                            ${priority ? priority.outerHTML : ''}
                            ${status ? status.outerHTML : ''}
                            ${contact ? contact.outerHTML : ''}
                            ${automation ? automation.outerHTML : ''}
                        </div>
                    </div>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="rounded-xl border border-secondary/15 bg-neutral/20 p-4">
                        <p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Contacto</p>
                        <p class="mt-2 text-sm text-primary">${phone ? phone.textContent.trim() : 'Sin teléfono'}</p>
                        <p class="mt-1 text-sm text-secondary">${email ? email.textContent.trim() : 'Sin correos'}</p>
                        ${website ? `<a href="${website.getAttribute('href') || '#'}" target="_blank" rel="noopener" class="mt-2 inline-block text-sm text-tertiary underline">${website.textContent.trim()}</a>` : ''}
                    </div>
                    <div class="rounded-xl border border-secondary/15 bg-neutral/20 p-4">
                        <p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Origen</p>
                        <p class="mt-2 text-sm text-primary">${source ? source.textContent.trim() : 'Extracción'}</p>
                        <p class="mt-1 text-sm text-secondary">${lot ? lot.textContent.trim() : 'Sin lote'}</p>
                        <p class="mt-2 text-sm text-primary">Rating: ${rating ? rating.textContent.trim() : '0.0'}</p>
                        ${contactMeta ? `<p class="mt-2 text-sm text-secondary">${contactMeta.textContent.trim()}</p>` : ''}
                        ${contactNote ? `<p class="mt-1 text-sm text-secondary">${contactNote.textContent.trim()}</p>` : ''}
                    </div>
                </div>
                <div class="rounded-xl border border-secondary/15 bg-surface p-4">
                    <p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Etiquetas</p>
                    <div class="mt-3 flex flex-wrap gap-2">${tagsWrap ? tagsWrap.innerHTML : '<span class="text-sm text-secondary">Sin etiquetas</span>'}</div>
                </div>
                <div class="rounded-xl border border-secondary/15 bg-surface p-4">
                    <p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Nota rápida</p>
                    <p class="mt-3 whitespace-pre-line text-sm leading-6 text-primary">${note ? note.textContent.trim() : 'Sin nota rápida'}</p>
                </div>
                <div class="rounded-xl border border-secondary/15 bg-surface p-4">
                    <p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Historial reciente</p>
                    <div class="mt-3 space-y-3">${historyHtml}</div>
                </div>
            </div>
        `;
        window.CorePines.openSlideover({
            title: business ? business.textContent.trim() : 'Detalle de extracción',
            html,
        });
    };

    const postExtractionAction = async (action, payload) => {
        const formData = new FormData();
        Object.keys(payload || {}).forEach((key) => {
            const value = payload[key];
            if (Array.isArray(value)) {
                value.forEach((item) => formData.append(`${key}[]`, String(item ?? '')));
                return;
            }
            formData.append(key, String(value ?? ''));
        });
        const response = await fetch(`router.php?view=extracciones&action=${encodeURIComponent(action)}&ajax=1`, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor.' }));
        if (!result || result.ok !== true) {
            throw new Error(result?.error || 'No se pudo completar la acción.');
        }
        return result;
    };

    const updateBadge = (el, classesMap, value, text) => {
        if (!(el instanceof HTMLElement)) return;
        const extra = el.dataset.exBadgeExtra ? el.dataset.exBadgeExtra + ' ' : '';
        el.className = extra + (classesMap[value] || classesMap.pendiente || '<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>');
        el.textContent = text;
    };

    const applyRowMeta = (row, data) => {
        if (!(row instanceof HTMLElement)) return;
        if (typeof data.qualification_status === 'string') {
            row.dataset.qualification = data.qualification_status;
            updateBadge(row.querySelector('[data-ex-qualification-badge="1"]'), qualificationClasses, data.qualification_status, qualificationLabels[data.qualification_status] || data.qualification_status);
        }
        if (typeof data.priority_level === 'string') {
            row.dataset.priority = data.priority_level;
            updateBadge(row.querySelector('[data-ex-priority-badge="1"]'), priorityClasses, data.priority_level, priorityLabels[data.priority_level] || data.priority_level);
        }
        if (typeof data.contact_status === 'string') {
            row.dataset.contactStatus = data.contact_status;
            updateBadge(row.querySelector('[data-ex-contact-badge="1"]'), contactClasses, data.contact_status, contactLabels[data.contact_status] || data.contact_status);
        }
        if (typeof data.contact_channel === 'string') {
            row.dataset.contactChannel = data.contact_channel;
        }
        if (typeof data.last_contacted_at === 'string') {
            row.dataset.lastContactedAt = data.last_contacted_at;
        }
        if (typeof data.last_contact_note === 'string') {
            row.dataset.lastContactNote = data.last_contact_note;
        }
        const contactMeta = row.querySelector('[data-ex-contact-meta="1"]');
        if (contactMeta) {
            const channel = String(row.dataset.contactChannel || '').trim();
            const when = String(row.dataset.lastContactedAt || '').trim();
            contactMeta.textContent = [channel !== '' ? channel.toUpperCase() : '', when].filter(Boolean).join(' · ');
            contactMeta.classList.toggle('hidden', contactMeta.textContent.trim() === '');
        }
        const automationBadge = row.querySelector('[data-ex-automation-badge="1"]');
        if (automationBadge) {
            const channel = String(row.dataset.contactChannel || '').trim().toLowerCase();
            const automationKey = channel !== '' ? channel : 'none';
            updateBadge(automationBadge, automationClasses, automationKey, automationLabels[automationKey] || automationKey);
        }
        const contactNoteEl = row.querySelector('[data-ex-contact-note="1"]');
        if (contactNoteEl) {
            const noteText = String(row.dataset.lastContactNote || '').trim();
            contactNoteEl.textContent = noteText;
            contactNoteEl.classList.toggle('hidden', noteText === '');
        }
        if (typeof data.quick_note === 'string') {
            row.dataset.note = data.quick_note;
            const preview = row.querySelector('[data-ex-note-preview="1"]');
            if (preview) {
                preview.textContent = data.quick_note.trim() !== '' ? data.quick_note.trim() : 'Sin nota rápida';
            }
        }
        if (typeof data.tags_text === 'string') {
            row.dataset.tags = data.tags_text;
            const noteCell = row.querySelector('[data-ex-col="note"] > div');
            if (noteCell) {
                let tagsWrap = noteCell.querySelector('[data-ex-tags-preview="1"]');
                const tags = data.tags_text.split(',').map((tag) => tag.trim()).filter(Boolean);
                if (!tagsWrap && tags.length > 0) {
                    tagsWrap = document.createElement('div');
                    tagsWrap.setAttribute('data-ex-tags-preview', '1');
                    tagsWrap.className = 'mb-2 flex flex-wrap gap-2';
                    noteCell.prepend(tagsWrap);
                }
                if (tagsWrap) {
                    if (tags.length === 0) {
                        tagsWrap.remove();
                    } else {
                        tagsWrap.innerHTML = tags.map((tag) => `<button type="button" data-ex-filter-tag="${tag.replace(/[<>&"]/g, '')}" class="inline-flex rounded-full border border-tertiary/20 bg-tertiary/10 px-2 py-1 label-mono text-[9px] uppercase tracking-[0.12em] text-tertiary hover:brightness-105">${tag.replace(/[<>&"]/g, '')}</button>`).join('');
                    }
                }
            }
        }
        if (typeof data.status === 'string') {
            const statusBadge = row.querySelector('[data-ex-status-badge="1"]');
            updateBadge(statusBadge, statusClasses, data.status, statusLabels[data.status] || data.status);
        }
        if (typeof data.history_event === 'string' && data.history_event.trim() !== '') {
            const history = readRowHistory(row);
            history.unshift({
                message: data.history_event.trim(),
                actor_name: 'Ahora mismo',
                created_at: new Date().toLocaleString('es-ES'),
            });
            row.dataset.history = JSON.stringify(history.slice(0, 6));
        }
    };

    const selectedRows = () => Array.from(document.querySelectorAll('[data-ex-select-row="1"]:checked')).map((input) => input.closest('[data-extraction-row="1"]')).filter((row) => row instanceof HTMLElement);
    const updateBulkBar = () => {
        const rows = selectedRows();
        const creatableRows = rows.filter((row) => row.dataset.canCreateLead === '1');
        if (bulkBar) {
            bulkBar.classList.toggle('hidden', rows.length === 0);
        }
        if (bulkCount) {
            bulkCount.textContent = `${rows.length} ${rows.length === 1 ? 'registro seleccionado' : 'registros seleccionados'}`;
        }
        if (bulkCreateLeadsBtn) {
            bulkCreateLeadsBtn.disabled = creatableRows.length === 0;
            bulkCreateLeadsBtn.classList.toggle('opacity-40', creatableRows.length === 0);
        }
        if (selectAllToggle) {
            const all = Array.from(document.querySelectorAll('[data-ex-select-row="1"]'));
            selectAllToggle.checked = all.length > 0 && all.every((input) => input.checked);
        }
    };

    const openBulkModal = () => {
        if (!bulkModal || !bulkForm) return;
        bulkForm.reset();
        bulkModal.classList.remove('hidden');
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(bulkModal));
        }
    };

    const createLeadFromRow = async (row) => {
        const recordId = String(row.dataset.recordId || '');
        const result = await postExtractionAction('create_prospect', { record_id: recordId });
        applyRowMeta(row, { status: result.status || 'reviewed', qualification_status: 'listo_lead', history_event: result.message || 'Lead creado desde extracción.' });
        row.dataset.canCreateLead = '0';
        const actionsCell = row.querySelector('[data-ex-col="actions"] > div');
        if (actionsCell) {
            const oldCreate = actionsCell.querySelector('[data-ex-action="create-lead"]');
            if (oldCreate) oldCreate.remove();
            const openBtn = document.createElement('button');
            openBtn.type = 'button';
            openBtn.className = 'rounded-md border border-secondary/20 bg-neutral px-3 h-9 label-mono text-[10px] text-primary';
            openBtn.textContent = 'Abrir lead';
            const openUrl = `router.php?view=prospectos&modo=detalle&id=${result.linked_entity_id}`;
            openBtn.addEventListener('click', () => {
                if (window.htmx) {
                    window.htmx.ajax('GET', openUrl, { target: '#main-content', swap: 'innerHTML' });
                    history.replaceState({}, '', `admin.php?view=prospectos&modo=detalle&id=${result.linked_entity_id}`);
                }
            });
            actionsCell.appendChild(openBtn);
        }
        showToast('success', result.message || 'Lead creado desde extracción.');
    };

    document.querySelectorAll('[data-ex-select-row="1"]').forEach((checkbox) => {
        checkbox.addEventListener('change', updateBulkBar);
    });
    selectAllToggle?.addEventListener('change', () => {
        document.querySelectorAll('[data-ex-select-row="1"]').forEach((checkbox) => {
            checkbox.checked = selectAllToggle.checked;
        });
        updateBulkBar();
    });
    updateBulkBar();

    document.querySelectorAll('[data-extraction-row="1"]').forEach((row) => {
        row.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            openContextMenu(row, event.clientX, event.clientY);
        });
    });
    document.addEventListener('click', (event) => {
        const trigger = event.target instanceof HTMLElement ? event.target.closest('[data-ex-filter-tag]') : null;
        if (!(trigger instanceof HTMLElement)) return;
        const params = new URLSearchParams(window.location.search);
        params.set('view', 'extracciones');
        params.set('modo', 'lista');
        params.set('scope', 'records');
        params.set('tag', String(trigger.getAttribute('data-ex-filter-tag') || ''));
        params.set('page', '1');
        const endpoint = 'router.php?' + params.toString();
        const pushUrl = 'admin.php?' + params.toString();
        if (window.htmx) {
            window.htmx.ajax('GET', endpoint, { target: '#main-content', swap: 'innerHTML' });
            history.replaceState({}, '', pushUrl);
        } else {
            window.location.assign(pushUrl);
        }
    }, { signal: extractionViewSignal });

    document.querySelectorAll('[data-ex-action="menu"], [data-ex-action="manage"], [data-ex-action="create-lead"], [data-ex-action="detail"]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const row = event.currentTarget.closest('[data-extraction-row="1"]');
            if (!(row instanceof HTMLElement)) return;
            const action = event.currentTarget.getAttribute('data-ex-action');
            if (action === 'manage') {
                openQuickModal(row);
                return;
            }
            if (action === 'detail') {
                openDetailSlideover(row);
                return;
            }
            if (action === 'create-lead') {
                createLeadFromRow(row).catch((error) => {
                    showToast('error', error instanceof Error ? error.message : 'No se pudo crear el lead.');
                });
                return;
            }
            const rect = event.currentTarget.getBoundingClientRect();
            openContextMenu(row, rect.left, rect.bottom + 6);
        });
    });

    const handleContextAction = async (row, action) => {
        if (!(row instanceof HTMLElement)) return;
        const recordId = String(row.dataset.recordId || '');
        try {
            if (action === 'detail') {
                openDetailSlideover(row);
                return;
            }
            if (action === 'manage') {
                openQuickModal(row);
                return;
            }
            if (action === 'reviewed' || action === 'discarded') {
                const result = await postExtractionAction('set_record_status', { record_id: recordId, status: action });
                applyRowMeta(row, { status: action, history_event: result.message || 'Estado actualizado.' });
                showToast('success', result.message || 'Estado actualizado.');
                return;
            }
            if (action === 'interesting' || action === 'priority' || action === 'ready') {
                const qualification = action === 'interesting' ? 'interesante' : (action === 'priority' ? 'prioritario' : 'listo_lead');
                const result = await postExtractionAction('set_qualification', { record_id: recordId, qualification_status: qualification });
                applyRowMeta(row, { qualification_status: qualification, history_event: result.message || 'Curación actualizada.' });
                showToast('success', result.message || 'Curación actualizada.');
                return;
            }
            if (action === 'contacted' || action === 'replied' || action === 'do_not_contact') {
                const result = await postExtractionAction('update_record_meta', {
                    record_id: recordId,
                    qualification_status: row.dataset.qualification || 'pendiente',
                    priority_level: row.dataset.priority || 'media',
                    contact_status: action,
                    contact_channel: 'manual',
                    last_contact_note: action === 'contacted' ? 'Marcado manualmente como contactado.' : (action === 'replied' ? 'Marcado manualmente como respuesta recibida.' : 'Marcado manualmente como no contactar.'),
                    quick_note: row.dataset.note || '',
                    tags_text: row.dataset.tags || '',
                });
                applyRowMeta(row, Object.assign({}, result, { history_event: result.message || 'Contacto actualizado.' }));
                showToast('success', result.message || 'Contacto actualizado.');
                return;
            }
            if (action === 'create_lead') {
                await createLeadFromRow(row);
                return;
            }
        } catch (error) {
            showToast('error', error instanceof Error ? error.message : 'No se pudo completar la acción.');
        }
    };

    quickForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(currentRow instanceof HTMLElement) || !quickForm) return;
        const payload = {
            record_id: quickForm.record_id.value,
            qualification_status: quickForm.qualification_status.value,
            priority_level: quickForm.priority_level.value,
            contact_status: quickForm.contact_status.value,
            contact_channel: quickForm.contact_channel.value,
            last_contact_note: quickForm.last_contact_note.value,
            quick_note: quickForm.quick_note.value,
            tags_text: quickForm.tags_text.value,
        };
        try {
            const result = await postExtractionAction('update_record_meta', payload);
            applyRowMeta(currentRow, Object.assign({}, result, { history_event: result.message || 'Ficha actualizada.' }));
            closeQuickModal();
            showToast('success', result.message || 'Ficha actualizada.');
        } catch (error) {
            showToast('error', error instanceof Error ? error.message : 'No se pudo guardar la ficha.');
        }
    });

    modalClose?.addEventListener('click', closeQuickModal);
    modalCancel?.addEventListener('click', closeQuickModal);
    bulkManageBtn?.addEventListener('click', openBulkModal);
    bulkModalClose?.addEventListener('click', closeBulkModal);
    bulkModalCancel?.addEventListener('click', closeBulkModal);
    bulkStatusButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            const rows = selectedRows();
            if (rows.length === 0) return;
            const status = String(button.getAttribute('data-ex-bulk-status') || '');
            try {
                const result = await postExtractionAction('bulk_set_record_status', {
                    record_ids: rows.map((row) => row.dataset.recordId || ''),
                    status,
                });
                rows.forEach((row) => applyRowMeta(row, { status: result.status || status, history_event: result.message || 'Selección actualizada.' }));
                updateBulkBar();
                showToast('success', result.message || 'Selección actualizada.');
            } catch (error) {
                showToast('error', error instanceof Error ? error.message : 'No se pudo actualizar la selección.');
            }
        });
    });
    bulkCreateLeadsBtn?.addEventListener('click', async () => {
        const rows = selectedRows().filter((row) => row.dataset.canCreateLead === '1');
        if (rows.length === 0) return;
        let created = 0;
        let failed = 0;
        for (const row of rows) {
            try {
                await createLeadFromRow(row);
                created += 1;
            } catch (error) {
                failed += 1;
            }
        }
        updateBulkBar();
        if (created > 0 && failed === 0) {
            showToast('success', `${created} ${created === 1 ? 'lead creado' : 'leads creados'} desde la selección.`);
        } else if (created > 0 && failed > 0) {
            showToast('success', `${created} creados y ${failed} omitidos.`);
        } else {
            showToast('error', 'No se pudo crear ningún lead desde la selección.');
        }
    });
    bulkForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const rows = selectedRows();
        if (rows.length === 0 || !bulkForm) return;
        const payload = {
            record_ids: rows.map((row) => row.dataset.recordId || ''),
            qualification_status: bulkForm.qualification_status.value,
            priority_level: bulkForm.priority_level.value,
            contact_status: bulkForm.contact_status.value,
            contact_channel: bulkForm.contact_channel.value,
            last_contact_note: bulkForm.last_contact_note.value,
            tags_text: bulkForm.tags_text.value,
        };
        try {
            const result = await postExtractionAction('bulk_update_meta', payload);
            rows.forEach((row) => applyRowMeta(row, {
                qualification_status: result.qualification_status || row.dataset.qualification,
                priority_level: result.priority_level || row.dataset.priority,
                contact_status: result.contact_status || row.dataset.contactStatus,
                contact_channel: result.contact_channel || row.dataset.contactChannel,
                last_contact_note: result.last_contact_note !== undefined ? result.last_contact_note : row.dataset.lastContactNote,
                last_contacted_at: result.last_contacted_at !== undefined ? result.last_contacted_at : row.dataset.lastContactedAt,
                tags_text: result.tags_text ? [row.dataset.tags, result.tags_text].filter(Boolean).join(', ') : row.dataset.tags,
                history_event: result.message || 'Selección enriquecida.',
            }));
            closeBulkModal();
            updateBulkBar();
            showToast('success', result.message || 'Selección enriquecida.');
        } catch (error) {
            showToast('error', error instanceof Error ? error.message : 'No se pudo actualizar la selección.');
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeQuickModal();
            closeBulkModal();
        }
    }, { signal: extractionViewSignal });
})();
</script>
<script data-fragment-script="extracciones-charts-init-v1">
(() => {
    const root = document.getElementById('main-content');
    if (!root) {
        return;
    }
    if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
        window.CRMECharts.autoMount(root);
    }
})();
</script>
