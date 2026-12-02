<?php

if (!function_exists('work_reports_pdf_status_label')) {
    function work_reports_pdf_status_label(string $status): string
    {
        return [
            'draft' => 'Borrador',
            'assigned' => 'Asignada',
            'in_progress' => 'En curso',
            'under_review' => 'En revisión',
            'closed' => 'Cerrada',
            'cancelled' => 'Cancelada',
        ][strtolower(trim($status))] ?? 'Borrador';
    }
}

if (!function_exists('work_reports_pdf_point_status_label')) {
    function work_reports_pdf_point_status_label(string $status): string
    {
        return [
            'pending' => 'Pendiente',
            'assigned' => 'Asignado',
            'in_progress' => 'En ruta',
            'completed' => 'Completado',
            'blocked' => 'Bloqueado',
        ][strtolower(trim($status))] ?? 'Pendiente';
    }
}

if (!function_exists('work_reports_pdf_h')) {
    function work_reports_pdf_h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('work_reports_route_plan_payload')) {
    /**
     * @return array<string,mixed>
     */
    function work_reports_route_plan_payload(PDO $pdo, int $planId): array
    {
        if ($planId <= 0) {
            throw new RuntimeException('Tarea no válida para PDF.');
        }

        $stmtPlan = $pdo->prepare("
            SELECT rp.*, c.name AS client_name
            FROM work_route_plans rp
            LEFT JOIN clients c ON c.id = rp.client_id
            WHERE rp.id = ?
            LIMIT 1
        ");
        $stmtPlan->execute([$planId]);
        $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($plan)) {
            throw new RuntimeException('La tarea no existe.');
        }

        $stmtMembers = $pdo->prepare("
            SELECT u.id, u.name
            FROM work_route_plan_members m
            INNER JOIN users u ON u.id = m.user_id
            WHERE m.plan_id = ?
            ORDER BY u.name ASC
        ");
        $stmtMembers->execute([$planId]);
        $members = $stmtMembers->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtPoints = $pdo->prepare("
            SELECT p.*, c.name AS client_name, u.name AS assignee_name
            FROM work_route_plan_points p
            LEFT JOIN clients c ON c.id = p.client_id
            LEFT JOIN users u ON u.id = p.assignee_user_id
            WHERE p.plan_id = ?
            ORDER BY p.sort_order ASC, p.id ASC
        ");
        $stmtPoints->execute([$planId]);
        $points = $stmtPoints->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtForms = $pdo->prepare("
            SELECT MIN(a.id) AS id,
                   a.point_id,
                   a.template_id,
                   a.scope,
                   MAX(a.required) AS required,
                   MIN(a.template_name_snapshot) AS template_name_snapshot
            FROM work_route_form_assignments a
            WHERE a.plan_id = ?
            GROUP BY a.plan_id, a.point_id, a.template_id, a.scope
            ORDER BY a.scope ASC, a.point_id ASC, id ASC
        ");
        $stmtForms->execute([$planId]);
        $assignments = $stmtForms->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $taskAssignments = [];
        $pointAssignmentsByPointId = [];
        foreach ($assignments as $assignment) {
            $pointId = (int) ($assignment['point_id'] ?? 0);
            if ($pointId <= 0) {
                $taskAssignments[] = $assignment;
                continue;
            }
            if (!isset($pointAssignmentsByPointId[$pointId])) {
                $pointAssignmentsByPointId[$pointId] = [];
            }
            $pointAssignmentsByPointId[$pointId][] = $assignment;
        }

        return [
            'plan' => $plan,
            'members' => $members,
            'points' => $points,
            'task_assignments' => $taskAssignments,
            'point_assignments_by_point_id' => $pointAssignmentsByPointId,
        ];
    }
}

if (!function_exists('work_reports_render_route_plan_pdf_html')) {
    /**
     * @param array<string,mixed> $payload
     */
    function work_reports_render_route_plan_pdf_html(array $payload, bool $forPdf = false): string
    {
        $plan = is_array($payload['plan'] ?? null) ? $payload['plan'] : [];
        $members = is_array($payload['members'] ?? null) ? $payload['members'] : [];
        $points = is_array($payload['points'] ?? null) ? $payload['points'] : [];
        $taskAssignments = is_array($payload['task_assignments'] ?? null) ? $payload['task_assignments'] : [];
        $pointAssignmentsByPointId = is_array($payload['point_assignments_by_point_id'] ?? null) ? $payload['point_assignments_by_point_id'] : [];

        $title = trim((string) ($plan['title'] ?? 'Planificador diario'));
        if ($title === '') {
            $title = 'Planificador diario';
        }
        $statusLabel = work_reports_pdf_status_label((string) ($plan['status'] ?? 'draft'));
        $planDate = trim((string) ($plan['plan_date'] ?? ''));
        $clientName = trim((string) ($plan['client_name'] ?? ''));
        $notes = trim((string) ($plan['notes'] ?? ''));
        $memberNames = array_values(array_filter(array_map(static fn ($row) => trim((string) ($row['name'] ?? '')), $members)));

        $cardsHtml = '';
        foreach ($points as $index => $point) {
            $pointId = (int) ($point['id'] ?? 0);
            $pointTitle = trim((string) ($point['title'] ?? ''));
            if ($pointTitle === '') {
                $pointTitle = 'Visita #' . ($index + 1);
            }
            $ownAssignments = $pointAssignmentsByPointId[$pointId] ?? [];
            $address = trim((string) ($point['address'] ?? ''));
            $coords = trim((string) ($point['lat'] ?? '')) !== '' && trim((string) ($point['lng'] ?? '')) !== ''
                ? trim((string) $point['lat']) . ', ' . trim((string) $point['lng'])
                : '';
            $clientLabel = trim((string) ($point['client_name'] ?? ''));
            $assigneeLabel = trim((string) ($point['assignee_name'] ?? ''));
            $priorityLabel = [
                'low' => 'Baja',
                'medium' => 'Media',
                'high' => 'Alta',
                'critical' => 'Crítica',
            ][strtolower(trim((string) ($point['priority'] ?? 'medium')))] ?? 'Media';
            $statusPointLabel = work_reports_pdf_point_status_label((string) ($point['status'] ?? 'pending'));

            $ownHtml = '';
            foreach ($ownAssignments as $assignment) {
                $ownHtml .= '<li>' . work_reports_pdf_h((string) ($assignment['template_name_snapshot'] ?? 'Formulario'))
                    . ((int) ($assignment['required'] ?? 0) === 1 ? ' <span class="pill own">Obligatorio</span>' : ' <span class="pill optional">Opcional</span>')
                    . '</li>';
            }
            if ($ownHtml === '') {
                $ownHtml = '<li class="muted">Sin formularios propios.</li>';
            }

            $generalHtml = '';
            foreach ($taskAssignments as $assignment) {
                $generalHtml .= '<li>' . work_reports_pdf_h((string) ($assignment['template_name_snapshot'] ?? 'Formulario'))
                    . ((int) ($assignment['required'] ?? 0) === 1 ? ' <span class="pill general">Obligatorio</span>' : ' <span class="pill optional">Opcional</span>')
                    . '</li>';
            }
            if ($generalHtml === '') {
                $generalHtml = '<li class="muted">Sin formularios generales heredados.</li>';
            }

            $cardsHtml .= '<section class="point-card">'
                . '<div class="point-head">'
                . '<div><div class="point-kicker">Parada #' . ($index + 1) . '</div><h3>' . work_reports_pdf_h($pointTitle) . '</h3></div>'
                . '<div class="point-status">' . work_reports_pdf_h($statusPointLabel) . '</div>'
                . '</div>'
                . '<div class="meta-grid">'
                . '<div><span>Prioridad</span><strong>' . work_reports_pdf_h($priorityLabel) . '</strong></div>'
                . '<div><span>Responsable</span><strong>' . work_reports_pdf_h($assigneeLabel !== '' ? $assigneeLabel : 'Sin asignar') . '</strong></div>'
                . '<div><span>Cliente</span><strong>' . work_reports_pdf_h($clientLabel !== '' ? $clientLabel : 'Sin cliente asociado') . '</strong></div>'
                . '<div><span>Ubicación</span><strong>' . work_reports_pdf_h($address !== '' ? $address : ($coords !== '' ? $coords : 'Sin ubicación detallada')) . '</strong></div>'
                . '</div>'
                . '<div class="forms-grid">'
                . '<div class="forms-box"><div class="forms-title">Formularios propios</div><ul>' . $ownHtml . '</ul></div>'
                . '<div class="forms-box"><div class="forms-title">Formularios generales heredados</div><ul>' . $generalHtml . '</ul></div>'
                . '</div>'
                . '</section>';
        }

        if ($cardsHtml === '') {
            $cardsHtml = '<div class="empty-card">No hay paradas registradas en esta tarea.</div>';
        }

        $generalSummaryHtml = '';
        foreach ($taskAssignments as $assignment) {
            $generalSummaryHtml .= '<li>' . work_reports_pdf_h((string) ($assignment['template_name_snapshot'] ?? 'Formulario'))
                . ((int) ($assignment['required'] ?? 0) === 1 ? ' <span class="pill general">Obligatorio</span>' : ' <span class="pill optional">Opcional</span>')
                . '</li>';
        }
        if ($generalSummaryHtml === '') {
            $generalSummaryHtml = '<li class="muted">No hay formularios generales definidos.</li>';
        }

        $notesHtml = $notes !== '' ? nl2br(work_reports_pdf_h($notes), false) : 'Sin observaciones operativas.';
        $teamHtml = $memberNames !== [] ? work_reports_pdf_h(implode(' · ', $memberNames)) : 'Sin equipo asignado.';

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>' . work_reports_pdf_h($title) . '</title><style>'
            . 'body{margin:0;background:#eef2ff;font-family:DejaVu Sans,Arial,sans-serif;color:#0f172a;}'
            . ($forPdf ? '@page{margin:18mm 14mm;}body{background:#fff;}' : '')
            . '.shell{max-width:1080px;margin:0 auto;padding:28px 24px 40px;}'
            . '.paper{background:#fff;border-radius:24px;border:1px solid #dbe2ea;box-shadow:0 30px 90px -50px rgba(15,23,42,.35);overflow:hidden;}'
            . '.hero{padding:28px 30px 22px;background:linear-gradient(135deg,#0f172a 0%,#1d4ed8 62%,#dbeafe 100%);color:#fff;}'
            . '.hero h1{margin:8px 0 6px;font-size:28px;line-height:1.1;}'
            . '.hero p{margin:0;color:rgba(255,255,255,.86);font-size:13px;line-height:1.6;}'
            . '.hero-top{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;}.chip{display:inline-flex;border-radius:999px;padding:7px 12px;background:rgba(255,255,255,.14);font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;}'
            . '.body{padding:24px 30px 30px;}.summary{display:grid;grid-template-columns:1.5fr 1fr;gap:18px;margin-bottom:18px;}'
            . '.box{border:1px solid #dbe2ea;border-radius:18px;padding:16px 18px;background:#fff;}'
            . '.box h2{margin:0 0 12px;font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#475569;}'
            . '.facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 16px;}'
            . '.fact span{display:block;font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px;}'
            . '.fact strong{font-size:14px;color:#0f172a;}'
            . '.notes{font-size:13px;line-height:1.6;color:#334155;}'
            . '.forms-summary ul,.forms-box ul{margin:0;padding-left:18px;}.forms-summary li,.forms-box li{margin:0 0 8px;font-size:13px;line-height:1.55;color:#1e293b;}'
            . '.points{display:flex;flex-direction:column;gap:14px;}'
            . '.point-card{border:1px solid #dbe2ea;border-radius:20px;padding:16px 18px;background:#f8fafc;page-break-inside:avoid;}'
            . '.point-head{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;margin-bottom:12px;}.point-kicker{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#64748b;font-weight:700;}'
            . '.point-card h3{margin:4px 0 0;font-size:20px;line-height:1.15;color:#0f172a;}.point-status{border-radius:999px;background:#e2e8f0;padding:7px 12px;font-size:11px;font-weight:700;text-transform:uppercase;color:#334155;}'
            . '.meta-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px;margin-bottom:14px;}.meta-grid span{display:block;font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin-bottom:4px;}.meta-grid strong{font-size:13px;color:#0f172a;}'
            . '.forms-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}.forms-box{border:1px solid #dbe2ea;border-radius:14px;background:#fff;padding:12px 14px;}.forms-title{margin-bottom:10px;font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#475569;font-weight:700;}'
            . '.pill{display:inline-flex;margin-left:6px;border-radius:999px;padding:2px 7px;font-size:10px;font-weight:700;vertical-align:middle;}.pill.general{background:#dbeafe;color:#1d4ed8;}.pill.own{background:#dcfce7;color:#166534;}.pill.optional{background:#e2e8f0;color:#475569;}'
            . '.muted{color:#64748b;}.empty-card{border:1px dashed #cbd5e1;border-radius:18px;padding:18px;text-align:center;color:#64748b;background:#fff;}'
            . '@media (max-width: 900px){.summary,.forms-grid,.meta-grid,.facts{grid-template-columns:1fr;}.hero-top{flex-direction:column;}}'
            . '</style></head><body><div class="shell"><article class="paper">'
            . '<header class="hero"><div class="hero-top"><div><div class="chip">Parte operativo exportable</div><h1>' . work_reports_pdf_h($title) . '</h1><p>Fecha: ' . work_reports_pdf_h($planDate) . ' · Estado: ' . work_reports_pdf_h($statusLabel) . ($clientName !== '' ? ' · Cliente principal: ' . work_reports_pdf_h($clientName) : '') . '</p></div>'
            . '<div class="chip">' . count($points) . ' parada' . (count($points) === 1 ? '' : 's') . ' · ' . count($taskAssignments) . ' formulario' . (count($taskAssignments) === 1 ? '' : 's') . ' general' . (count($taskAssignments) === 1 ? '' : 'es') . '</div></div></header>'
            . '<div class="body">'
            . '<section class="summary"><div class="box"><h2>Resumen operativo</h2><div class="facts">'
            . '<div class="fact"><span>Equipo</span><strong>' . $teamHtml . '</strong></div>'
            . '<div class="fact"><span>Cliente principal</span><strong>' . work_reports_pdf_h($clientName !== '' ? $clientName : 'Sin cliente principal') . '</strong></div>'
            . '<div class="fact"><span>Paradas</span><strong>' . count($points) . '</strong></div>'
            . '<div class="fact"><span>Formularios generales</span><strong>' . count($taskAssignments) . '</strong></div>'
            . '</div></div>'
            . '<div class="box forms-summary"><h2>Notas de la tarea</h2><div class="notes">' . $notesHtml . '</div></div></section>'
            . '<section class="box forms-summary" style="margin-bottom:18px;"><h2>Formularios generales aplicados a toda la tarea</h2><ul>' . $generalSummaryHtml . '</ul></section>'
            . '<section class="points">' . $cardsHtml . '</section>'
            . '</div></article></div></body></html>';
    }
}
