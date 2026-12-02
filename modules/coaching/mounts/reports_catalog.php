<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$report_catalog->register([
    'id' => 'coaching.evolucion',
    'module' => 'coaching',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'coaching',
    'group_label' => 'Coaching',
    'title' => 'Evolución de acompañamientos',
    'summary' => 'Progreso, objetivos, sesiones y compromisos por expediente.',
    'icon' => 'trending-up',
    'order' => 10,
    'group_order' => 40,
    'permission' => 'coaching_panel.ver',
    'export_permission' => 'coaching_panel.ver',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'engagement_title', 'label' => 'Acompañamiento', 'type' => 'text'],
        ['key' => 'status', 'label' => 'Estado', 'type' => 'text'],
        ['key' => 'progress', 'label' => 'Progreso', 'type' => 'percent'],
        ['key' => 'goals', 'label' => 'Objetivos', 'type' => 'integer'],
        ['key' => 'actions_pending', 'label' => 'Compromisos pendientes', 'type' => 'integer'],
        ['key' => 'actions_completed', 'label' => 'Compromisos completados', 'type' => 'integer'],
        ['key' => 'sessions_completed', 'label' => 'Sesiones realizadas', 'type' => 'integer'],
        ['key' => 'next_review', 'label' => 'Próxima revisión', 'type' => 'date'],
    ],
    'provider' => static function (\PDO $pdo, array $filters): \App\Reports\ReportResult {
        coaching_ensure_phase_three_schema($pdo);
        $from = trim((string) ($filters['from'] ?? ''));
        $to = trim((string) ($filters['to'] ?? ''));
        $where = ['1 = 1'];
        $params = [];
        if ($from !== '') {
            $where[] = 'e.updated_at >= :from_date';
            $params[':from_date'] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $where[] = 'e.updated_at < :to_date';
            $params[':to_date'] = date('Y-m-d H:i:s', strtotime($to . ' 00:00:00') + 86400);
        }
        $sql = 'SELECT e.id, e.title, e.status, e.progress_percent, e.next_review_date,
                       (SELECT COUNT(*) FROM coaching_goals g WHERE g.engagement_id = e.id) AS goals,
                       (SELECT COUNT(*) FROM coaching_actions a WHERE a.engagement_id = e.id AND a.status <> \'completed\') AS actions_pending,
                       (SELECT COUNT(*) FROM coaching_actions a WHERE a.engagement_id = e.id AND a.status = \'completed\') AS actions_completed,
                       (SELECT COUNT(*) FROM coaching_sessions s WHERE s.engagement_id = e.id AND s.status = \'completed\') AS sessions_completed
                  FROM coaching_engagements e
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY e.updated_at DESC, e.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        $labels = [];
        $values = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            $progress = coaching_normalize_progress($row['progress_percent'] ?? 0);
            $rows[] = [
                'engagement_title' => (string) ($row['title'] ?? ('Acompañamiento #' . $id)),
                'status' => (string) ($row['status'] ?? ''),
                'progress' => $progress,
                'goals' => (int) ($row['goals'] ?? 0),
                'actions_pending' => (int) ($row['actions_pending'] ?? 0),
                'actions_completed' => (int) ($row['actions_completed'] ?? 0),
                'sessions_completed' => (int) ($row['sessions_completed'] ?? 0),
                'next_review' => (string) ($row['next_review_date'] ?? ''),
                'detail_url' => 'router.php?view=coaching_engagement&id=' . $id,
            ];
            $labels[] = mb_strimwidth((string) ($row['title'] ?? ''), 0, 24, '…');
            $values[] = $progress;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'engagement_title', 'label' => 'Acompañamiento', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'progress', 'label' => 'Progreso', 'type' => 'percent'],
                ['key' => 'goals', 'label' => 'Objetivos', 'type' => 'integer'],
                ['key' => 'actions_pending', 'label' => 'Compromisos pendientes', 'type' => 'integer'],
                ['key' => 'actions_completed', 'label' => 'Compromisos completados', 'type' => 'integer'],
                ['key' => 'sessions_completed', 'label' => 'Sesiones realizadas', 'type' => 'integer'],
                ['key' => 'next_review', 'label' => 'Próxima revisión', 'type' => 'date'],
            ],
            $rows,
            ['title' => 'Evolución de acompañamientos', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => count($rows)],
            [['id' => 'coaching_progress', 'type' => 'bar', 'height' => 300, 'labels' => $labels, 'values' => $values]]
        );
    },
]);
