<?php

    $client_id = (int) ($_GET['id'] ?? 0);
    if ($client_id <= 0) {
        ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700">Cliente inválido para la vista 360.</p>
        </div>
        <?php
        return;
    }

    $detalle_tabs = [
        'vista_general' => 'Vista General',
        'tareas' => 'Tareas',
        'notas' => 'Notas',
        'interacciones' => 'Interacciones',
        'correos' => 'Correos',
        'campanas_email' => 'Campañas Email',
    ];
    $detalle_tab_mounts = [];
    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
        $clientProfileMounts = $gestor_modulos->obtenerMontajes('client.profile.panels', isset($current_group_id) ? (int) $current_group_id : null);
        foreach ($clientProfileMounts as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $tabId = strtolower(trim((string) ($mount['tab_id'] ?? $mount['id'] ?? '')));
            if ($tabId === '' || !preg_match('/^[a-z0-9_]+$/', $tabId)) {
                continue;
            }
            if (!array_key_exists($tabId, $detalle_tabs)) {
                $detalle_tabs[$tabId] = trim((string) ($mount['title'] ?? $tabId));
            }
            if (!isset($detalle_tab_mounts[$tabId])) {
                $detalle_tab_mounts[$tabId] = [];
            }
            $detalle_tab_mounts[$tabId][] = $mount;
        }
    }
    $detalle_tab_input = strtolower(trim((string) ($_GET['tab'] ?? 'vista_general')));
    $detalle_tab = array_key_exists($detalle_tab_input, $detalle_tabs) ? $detalle_tab_input : 'vista_general';
    $detalle_month_input = trim((string) ($_GET['month'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $detalle_month_input)) {
        $detalle_month_input = date('Y-m');
    }

    $client_email_campaigns = [];
    $entityDocumentsRelatedProspectIds = [];
    $entityDocumentsHasAny = false;
    try {
        $client = $clientRepository->findById($client_id);
        if (!$client) {
            ?>
            <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
                <p class="label-mono text-[10px] text-red-700">El cliente solicitado no existe.</p>
            </div>
            <?php
            return;
        }

        $task_summary = $clientRepository->fetchTaskSummary($client_id);
        $tasks = $clientRepository->fetchRecentTasks($client_id, 12);
        $prospect_conversions = $clientRepository->fetchProspectConversions($client_id, 10);

        $representatives = [];
        $represented_companies = [];
        if (($client['client_type'] ?? 'persona') === 'empresa') {
            $representatives = $clientRepository->fetchRepresentativesForCompany($client_id);
        } else {
            $represented_companies = $clientRepository->fetchCompaniesForRepresentative($client_id);
        }

        $client_notes = $clientRepository->fetchClientNotes($client_id, 20);
        $client_interactions = $clientRepository->fetchClientInteractions($client_id, 25);
        $client_followups = \App\Application\Service\ClientViewService::buildFollowups($client_interactions, 8);
        $profileActivityService = new \App\Application\Service\ProfileActivityService($pdo);
        $client_profile_activity_notes = $profileActivityService->fetchNotes('client', $client_id, '', 25);
        $client_profile_activity_interactions = $profileActivityService->fetchInteractions('client', $client_id, 25);
        $client_profile_activity_items = $profileActivityService->buildTimeline(
            $client_profile_activity_notes,
            $client_profile_activity_interactions,
            12
        );

        $staff_assignments = $clientRepository->fetchStaffAssignments($client_id);
        $client_tags = $clientRepository->fetchClientTags($client_id);
        $all_users = $clientRepository->fetchAllUsersBasic();
        $all_available_tags = $clientRepository->fetchAllClientTags();
        $all_campaigns = $clientRepository->fetchRecentCampaigns(200);
        $client_email_campaigns = \App\Application\Service\ClientViewService::filterCampaignsForClient(
            $all_campaigns,
            (string) ($client['province'] ?? ''),
            (string) ($client['city'] ?? ''),
            200
        );

        foreach ($prospect_conversions as $conv_row) {
            $relatedProspectId = (int) ($conv_row['prospect_id'] ?? $conv_row['id'] ?? 0);
            if ($relatedProspectId > 0) {
                $entityDocumentsRelatedProspectIds[] = $relatedProspectId;
            }
        }
        $entityDocumentsRelatedProspectIds = array_values(array_unique($entityDocumentsRelatedProspectIds));

        $entityDocumentsGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
        $entityDocParams = [':client_id' => $client_id];
        $proposalDocWhere = ($entityDocumentsGroupId > 0 ? 'group_id = :gid AND ' : '') . 'client_id = :client_id';
        $budgetDocWhere = ($entityDocumentsGroupId > 0 ? 'group_id = :gid AND ' : '') . 'client_id = :client_id';
        if ($entityDocumentsGroupId > 0) {
            $entityDocParams[':gid'] = $entityDocumentsGroupId;
        }
        if ($entityDocumentsRelatedProspectIds !== []) {
            $relatedPlaceholders = [];
            foreach ($entityDocumentsRelatedProspectIds as $idx => $relatedProspectId) {
                $placeholder = ':rp' . $idx;
                $relatedPlaceholders[] = $placeholder;
                $entityDocParams[$placeholder] = $relatedProspectId;
            }
            $relatedSql = implode(',', $relatedPlaceholders);
            $proposalDocWhere .= ' OR ('. ($entityDocumentsGroupId > 0 ? 'group_id = :gid AND ' : '') . 'prospect_id IN (' . $relatedSql . '))';
            $budgetDocWhere .= ' OR ('. ($entityDocumentsGroupId > 0 ? 'group_id = :gid AND ' : '') . 'prospect_id IN (' . $relatedSql . '))';
        }
        $proposalCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_proposals WHERE ' . $proposalDocWhere);
        $proposalCountStmt->execute($entityDocParams);
        $budgetCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_budgets WHERE ' . $budgetDocWhere);
        $budgetCountStmt->execute($entityDocParams);
        $entityDocumentsHasAny = ((int) $proposalCountStmt->fetchColumn() > 0) || ((int) $budgetCountStmt->fetchColumn() > 0);
        $clientTaxId = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) ($client['dni'] ?? ''))) ?? '');
        if (!$entityDocumentsHasAny && $clientTaxId !== '') {
            try {
                $billingTableStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $billingTableStmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");
                }
                $billingTableStmt->execute([':name' => 'billing_invoices']);
                $billingTableExists = ((int) $billingTableStmt->fetchColumn()) > 0;
                if ($billingTableExists) {
                    $billingCountStmt = $pdo->prepare("SELECT COUNT(*) FROM billing_invoices WHERE UPPER(REPLACE(REPLACE(REPLACE(COALESCE(customer_tax_id, ''), ' ', ''), '-', ''), '.', '')) = :tax_id");
                    $billingCountStmt->execute([':tax_id' => $clientTaxId]);
                    $entityDocumentsHasAny = ((int) $billingCountStmt->fetchColumn()) > 0;
                }
            } catch (Throwable $e) {
            }
        }
    } catch (Throwable $e) {
        ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700">No se pudo cargar la vista 360 del cliente.</p>
        </div>
        <?php
        return;
    }
    if ($entityDocumentsHasAny) {
        $detalle_tabs['documentos_comerciales'] = 'Presupuestos / Facturas';
    }
    $detalle_tab = array_key_exists($detalle_tab_input, $detalle_tabs) ? $detalle_tab_input : 'vista_general';
    $profile_page = max(1, (int) ($_GET['profile_page'] ?? 1));
    $profile_page_size = 8;
    $client_email_campaigns_total = count($client_email_campaigns);
    $client_profile_activity_notes_total = count($client_profile_activity_notes);
    $client_profile_activity_interactions_total = count($client_profile_activity_interactions);
    if ($detalle_tab === 'tareas') {
        $task_total_pages = max(1, (int) ceil(max(1, (int) ($task_summary['total'] ?? 0)) / $profile_page_size));
        $profile_page = min($profile_page, $task_total_pages);
        $tasks = $clientRepository->fetchTasksPage($client_id, $profile_page, $profile_page_size);
    } elseif ($detalle_tab === 'notas') {
        $client_profile_activity_notes_total = $profileActivityService->countNotes('client', $client_id);
        $profile_total_pages = max(1, (int) ceil(max(1, $client_profile_activity_notes_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $client_profile_activity_notes = $profileActivityService->fetchNotesPage('client', $client_id, '', $profile_page, $profile_page_size);
    } elseif ($detalle_tab === 'interacciones') {
        $client_profile_activity_interactions_total = $profileActivityService->countInteractions('client', $client_id);
        $profile_total_pages = max(1, (int) ceil(max(1, $client_profile_activity_interactions_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $client_profile_activity_interactions = $profileActivityService->fetchInteractionsPage('client', $client_id, $profile_page, $profile_page_size);
    } elseif ($detalle_tab === 'campanas_email') {
        $profile_total_pages = max(1, (int) ceil(max(1, $client_email_campaigns_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $client_email_campaigns = array_slice($client_email_campaigns, ($profile_page - 1) * $profile_page_size, $profile_page_size);
    }
    $clientSnapshots = [];
    try {
        $clientSnapshots = entity_snapshots_list($pdo, 'client', $client_id, 8);
    } catch (Throwable $e) {
        $clientSnapshots = [];
    }
    $client_profile_rating = 0;
    try {
        $ratingStmt = $pdo->prepare("SELECT rating FROM core_entity_ratings WHERE entity_type = 'client' AND entity_id = :entity_id LIMIT 1");
        $ratingStmt->execute([':entity_id' => $client_id]);
        $client_profile_rating = max(0, min(5, (int) $ratingStmt->fetchColumn()));
    } catch (Throwable $e) {
        $client_profile_rating = 0;
    }

    $client_type = ($client['client_type'] ?? 'persona') === 'empresa' ? 'empresa' : 'persona';
    $client_custom_definitions = [];
    $client_custom_values = [];
    $client_custom_groups = [];
    try {
        $client_custom_definitions = \App\CustomFields\CustomFieldService::getDefinitions($pdo, 'client', true);
        $client_custom_values = \App\CustomFields\CustomFieldService::getEntityValues($pdo, 'client', $client_id);
        // Tercera consulta de este bloque, no una por seccion: la agrupacion es
        // pura sobre las definiciones que acaban de leerse.
        $client_custom_groups = \App\CustomFields\CustomFieldService::groupBySection(
            $client_custom_definitions,
            \App\CustomFields\CustomFieldService::getSections($pdo, 'client')
        );
    } catch (Throwable $e) {
        $client_custom_definitions = [];
        $client_custom_values = [];
        $client_custom_groups = [];
    }
    $client_health_score = 0;
    try {
        $client_health_score = $clientRepository->fetchHealthScore($client_id);
    } catch (Throwable $e) {
        $client_health_score = 0;
    }
    $latestInteractionAt = trim((string) ($client_interactions[0]['created_at'] ?? ''));
    $openTaskNextDueAt = \App\Application\Service\ClientViewService::findNextOpenTaskDueAt($tasks);
    $client_profile_badges = client_build_insight_badges($latestInteractionAt, $openTaskNextDueAt, $client_health_score);
    $client_icon = $client_type === 'empresa'
        ? "<svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M3 21h18M5 21V7l8-4 6 3v15M9 9h.01M9 12h.01M9 15h.01M13 9h.01M13 12h.01M13 15h.01'></path></svg>"
        : "<svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M16 14a4 4 0 10-8 0m8 0a4 4 0 014 4v1H4v-1a4 4 0 014-4m8 0H8'></path></svg>";

    $now_ts = time();
    $window_end_ts = strtotime('+30 days', $now_ts);
    $window_start_ts = strtotime('-7 days', $now_ts);
    $milestones = [];
    $milestones[] = [
        'ts' => strtotime((string) ($client['created_at'] ?? '')) ?: $now_ts,
        'label' => 'Alta de cliente',
        'detail' => (string) ($client['created_at'] ?? ''),
        'color_class' => ui_badge_classes('info', 'soft', 'sm'),
    ];
    foreach ($tasks as $task_row) {
        $due_at = (string) ($task_row['due_at'] ?? '');
        if ($due_at === '') {
            continue;
        }
        $due_ts = strtotime($due_at);
        if ($due_ts === false || $due_ts < $window_start_ts || $due_ts > $window_end_ts) {
            continue;
        }
        $milestones[] = [
            'ts' => $due_ts,
            'label' => 'Vence tarea',
            'detail' => (string) ($task_row['title'] ?? 'Tarea'),
            'color_class' => ui_badge_classes('warning', 'soft', 'sm'),
        ];
    }
    foreach ($prospect_conversions as $conv_row) {
        $conv_date = (string) ($conv_row['converted_at'] ?? '');
        $conv_ts = strtotime($conv_date);
        if ($conv_ts === false || $conv_ts < $window_start_ts || $conv_ts > $window_end_ts) {
            continue;
        }
        $milestones[] = [
            'ts' => $conv_ts,
            'label' => 'Conversión prospecto',
            'detail' => (string) ($conv_row['name'] ?? 'Prospecto'),
            'color_class' => ui_badge_classes('special', 'soft', 'sm'),
        ];
    }
    usort($milestones, static function (array $a, array $b): int {
        return ((int) ($a['ts'] ?? 0)) <=> ((int) ($b['ts'] ?? 0));
    });
    $milestones = array_slice($milestones, 0, 12);
    $activityWindowDays = 30;
    $calendarWindowDays = 60;
    $taskStatusCounts = [];
    $taskPriorityCounts = [];
    $taskTrendMap = [];
    $interactionTypeCounts = [];
    $interactionOutcomeCounts = [];
    $interactionTrendMap = [];
    $ticketStatusCounts = [];
    $ticketPriorityCounts = [];
    $ticketTrendMap = [];
    $ticketMessageAvg = 0.0;
    $coreNoteCategoryCounts = [];
    $coreNoteTrendMap = [];
    $legacyNoteTrendMap = [];
    $calendarTypeCounts = [];
    $calendarStatusCounts = [];
    $calendarTrendMap = [];
    $timeByUser = [];
    $timeTrendMap = [];
    $healthSeries = [];
    $healthAvg = 0;
    $campaignDeliveryStats = ['sent' => 0, 'failed' => 0, 'pending' => 0];
    $mediaEntityCounts = [];
    $timelineByDate = [];

    try {
        $stmtTaskStatus = $pdo->prepare("
            SELECT LOWER(COALESCE(status, 'sin_estado')) AS k, COUNT(*) AS total
            FROM tasks
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(status, 'sin_estado'))
        ");
        $stmtTaskStatus->execute([':client_id' => $client_id]);
        foreach (($stmtTaskStatus->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $taskStatusCounts[(string) ($r['k'] ?? 'sin_estado')] = (int) ($r['total'] ?? 0);
        }

        $stmtTaskPriority = $pdo->prepare("
            SELECT LOWER(COALESCE(priority, 'media')) AS k, COUNT(*) AS total
            FROM tasks
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(priority, 'media'))
        ");
        $stmtTaskPriority->execute([':client_id' => $client_id]);
        foreach (($stmtTaskPriority->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $taskPriorityCounts[(string) ($r['k'] ?? 'media')] = (int) ($r['total'] ?? 0);
        }

        $stmtTaskTrend = $pdo->prepare("
            SELECT DATE(created_at) AS d, COUNT(*) AS total
            FROM tasks
            WHERE client_id = :client_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(created_at)
        ");
        $stmtTaskTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtTaskTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtTaskTrend->execute();
        foreach (($stmtTaskTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $taskTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }

        $stmtItType = $pdo->prepare("
            SELECT LOWER(COALESCE(interaction_type, 'general')) AS k, COUNT(*) AS total
            FROM crm_interactions
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(interaction_type, 'general'))
        ");
        $stmtItType->execute([':client_id' => $client_id]);
        foreach (($stmtItType->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $interactionTypeCounts[(string) ($r['k'] ?? 'general')] = (int) ($r['total'] ?? 0);
        }

        $stmtItOutcome = $pdo->prepare("
            SELECT LOWER(COALESCE(outcome, 'pendiente')) AS k, COUNT(*) AS total
            FROM crm_interactions
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(outcome, 'pendiente'))
        ");
        $stmtItOutcome->execute([':client_id' => $client_id]);
        foreach (($stmtItOutcome->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $interactionOutcomeCounts[(string) ($r['k'] ?? 'pendiente')] = (int) ($r['total'] ?? 0);
        }

        $stmtItTrend = $pdo->prepare("
            SELECT DATE(created_at) AS d, COUNT(*) AS total
            FROM crm_interactions
            WHERE client_id = :client_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(created_at)
        ");
        $stmtItTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtItTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtItTrend->execute();
        foreach (($stmtItTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $interactionTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }
    } catch (Throwable $e) {
        $taskStatusCounts = [];
    }

    try {
        $stmtTkStatus = $pdo->prepare("
            SELECT LOWER(COALESCE(status, 'open')) AS k, COUNT(*) AS total
            FROM mod_tickets
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(status, 'open'))
        ");
        $stmtTkStatus->execute([':client_id' => $client_id]);
        foreach (($stmtTkStatus->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $ticketStatusCounts[(string) ($r['k'] ?? 'open')] = (int) ($r['total'] ?? 0);
        }

        $stmtTkPriority = $pdo->prepare("
            SELECT LOWER(COALESCE(priority, 'normal')) AS k, COUNT(*) AS total
            FROM mod_tickets
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(priority, 'normal'))
        ");
        $stmtTkPriority->execute([':client_id' => $client_id]);
        foreach (($stmtTkPriority->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $ticketPriorityCounts[(string) ($r['k'] ?? 'normal')] = (int) ($r['total'] ?? 0);
        }

        $stmtTkTrend = $pdo->prepare("
            SELECT DATE(created_at) AS d, COUNT(*) AS total
            FROM mod_tickets
            WHERE client_id = :client_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(created_at)
        ");
        $stmtTkTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtTkTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtTkTrend->execute();
        foreach (($stmtTkTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $ticketTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }

        $stmtTkMsg = $pdo->prepare("
            SELECT COALESCE(AVG(m.cnt), 0) AS avg_messages
            FROM (
                SELECT tm.ticket_id, COUNT(*) AS cnt
                FROM mod_ticket_messages tm
                INNER JOIN mod_tickets t ON t.id = tm.ticket_id
                WHERE t.client_id = :client_id
                GROUP BY tm.ticket_id
            ) m
        ");
        $stmtTkMsg->execute([':client_id' => $client_id]);
        $ticketMessageAvg = (float) ($stmtTkMsg->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $ticketStatusCounts = [];
    }

    try {
        $stmtCoreCat = $pdo->prepare("
            SELECT COALESCE(NULLIF(TRIM(category), ''), 'General') AS k, COUNT(*) AS total
            FROM core_notes
            WHERE client_id = :client_id
            GROUP BY COALESCE(NULLIF(TRIM(category), ''), 'General')
            ORDER BY total DESC
            LIMIT 8
        ");
        $stmtCoreCat->execute([':client_id' => $client_id]);
        foreach (($stmtCoreCat->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $coreNoteCategoryCounts[(string) ($r['k'] ?? 'General')] = (int) ($r['total'] ?? 0);
        }

        $stmtCoreTrend = $pdo->prepare("
            SELECT DATE(created_at) AS d, COUNT(*) AS total
            FROM core_notes
            WHERE client_id = :client_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(created_at)
        ");
        $stmtCoreTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtCoreTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtCoreTrend->execute();
        foreach (($stmtCoreTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $coreNoteTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }

        $stmtLegacyTrend = $pdo->prepare("
            SELECT DATE(created_at) AS d, COUNT(*) AS total
            FROM client_notes
            WHERE client_id = :client_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(created_at)
        ");
        $stmtLegacyTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtLegacyTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtLegacyTrend->execute();
        foreach (($stmtLegacyTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $legacyNoteTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }
    } catch (Throwable $e) {
        $coreNoteCategoryCounts = [];
    }

    try {
        $stmtCalType = $pdo->prepare("
            SELECT LOWER(COALESCE(event_type, 'event')) AS k, COUNT(*) AS total
            FROM core_calendar_events
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(event_type, 'event'))
        ");
        $stmtCalType->execute([':client_id' => $client_id]);
        foreach (($stmtCalType->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $calendarTypeCounts[(string) ($r['k'] ?? 'event')] = (int) ($r['total'] ?? 0);
        }

        $stmtCalStatus = $pdo->prepare("
            SELECT LOWER(COALESCE(status, 'active')) AS k, COUNT(*) AS total
            FROM core_calendar_events
            WHERE client_id = :client_id
            GROUP BY LOWER(COALESCE(status, 'active'))
        ");
        $stmtCalStatus->execute([':client_id' => $client_id]);
        foreach (($stmtCalStatus->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $calendarStatusCounts[(string) ($r['k'] ?? 'active')] = (int) ($r['total'] ?? 0);
        }

        $stmtCalTrend = $pdo->prepare("
            SELECT DATE(start_at) AS d, COUNT(*) AS total
            FROM core_calendar_events
            WHERE client_id = :client_id
              AND start_at >= CURDATE()
              AND start_at < DATE_ADD(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(start_at)
        ");
        $stmtCalTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtCalTrend->bindValue(':win', $calendarWindowDays, PDO::PARAM_INT);
        $stmtCalTrend->execute();
        foreach (($stmtCalTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $calendarTrendMap[(string) ($r['d'] ?? '')] = (int) ($r['total'] ?? 0);
        }
    } catch (Throwable $e) {
        $calendarTypeCounts = [];
    }

    try {
        $stmtTimeUser = $pdo->prepare("
            SELECT COALESCE(u.name, 'Sin usuario') AS user_name, COALESCE(SUM(t.duration_sec), 0) AS sec_total
            FROM mod_time_entries t
            LEFT JOIN users u ON u.id = t.user_id
            WHERE t.client_id = :client_id
              AND t.status = 'stopped'
            GROUP BY u.id, u.name
            ORDER BY sec_total DESC
            LIMIT 8
        ");
        $stmtTimeUser->execute([':client_id' => $client_id]);
        foreach (($stmtTimeUser->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $timeByUser[(string) ($r['user_name'] ?? 'Sin usuario')] = (int) ($r['sec_total'] ?? 0);
        }

        $stmtTimeTrend = $pdo->prepare("
            SELECT DATE(end_at) AS d, COALESCE(SUM(duration_sec), 0) AS sec_total
            FROM mod_time_entries
            WHERE client_id = :client_id
              AND status = 'stopped'
              AND end_at >= DATE_SUB(CURDATE(), INTERVAL :win DAY)
            GROUP BY DATE(end_at)
        ");
        $stmtTimeTrend->bindValue(':client_id', $client_id, PDO::PARAM_INT);
        $stmtTimeTrend->bindValue(':win', $activityWindowDays, PDO::PARAM_INT);
        $stmtTimeTrend->execute();
        foreach (($stmtTimeTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $timeTrendMap[(string) ($r['d'] ?? '')] = (int) round(((int) ($r['sec_total'] ?? 0)) / 3600);
        }
    } catch (Throwable $e) {
        $timeByUser = [];
    }

    try {
        $stmtHealth = $pdo->prepare("
            SELECT score, audit_score, task_score, note_score, calculated_at
            FROM client_health_snapshots
            WHERE client_id = :client_id
            ORDER BY calculated_at DESC
            LIMIT 12
        ");
        $stmtHealth->execute([':client_id' => $client_id]);
        $healthRows = $stmtHealth->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $healthRows = array_reverse($healthRows);
        foreach ($healthRows as $r) {
            $healthSeries[] = [
                'date' => (string) ($r['calculated_at'] ?? ''),
                'score' => (int) ($r['score'] ?? 0),
                'audit' => (int) ($r['audit_score'] ?? 0),
                'task' => (int) ($r['task_score'] ?? 0),
                'note' => (int) ($r['note_score'] ?? 0),
            ];
        }
        if (!empty($healthSeries)) {
            $sum = 0;
            foreach ($healthSeries as $s) {
                $sum += (int) ($s['score'] ?? 0);
            }
            $healthAvg = (int) round($sum / max(1, count($healthSeries)));
        }
    } catch (Throwable $e) {
        $healthSeries = [];
    }

    try {
        $email = trim((string) ($client['email'] ?? ''));
        if ($email !== '') {
            $stmtDel = $pdo->prepare("
                SELECT LOWER(COALESCE(status, 'pending')) AS k, COUNT(*) AS total
                FROM email_campaign_deliveries
                WHERE recipient_email = :email
                GROUP BY LOWER(COALESCE(status, 'pending'))
            ");
            $stmtDel->execute([':email' => $email]);
            foreach (($stmtDel->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
                $k = (string) ($r['k'] ?? 'pending');
                if (!array_key_exists($k, $campaignDeliveryStats)) {
                    $campaignDeliveryStats[$k] = 0;
                }
                $campaignDeliveryStats[$k] = (int) ($r['total'] ?? 0);
            }
        }
    } catch (Throwable $e) {
        $campaignDeliveryStats = ['sent' => 0, 'failed' => 0, 'pending' => 0];
    }

    try {
        $stmtMedia = $pdo->prepare("
            SELECT COALESCE(NULLIF(TRIM(entity_type), ''), 'generic') AS k, COUNT(*) AS total
            FROM core_media
            WHERE entity_id = :client_id
               OR (entity_type = 'client' AND entity_id = :client_id_2)
            GROUP BY COALESCE(NULLIF(TRIM(entity_type), ''), 'generic')
        ");
        $stmtMedia->execute([':client_id' => $client_id, ':client_id_2' => $client_id]);
        foreach (($stmtMedia->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $mediaEntityCounts[(string) ($r['k'] ?? 'generic')] = (int) ($r['total'] ?? 0);
        }
    } catch (Throwable $e) {
        $mediaEntityCounts = [];
    }

    $timelineSources = [
        $interactionTrendMap,
        $taskTrendMap,
        $coreNoteTrendMap,
        $legacyNoteTrendMap,
        $ticketTrendMap,
    ];
    foreach ($timelineSources as $sourceMap) {
        foreach ($sourceMap as $dateKey => $countValue) {
            if (!isset($timelineByDate[$dateKey])) {
                $timelineByDate[$dateKey] = 0;
            }
            $timelineByDate[$dateKey] += (int) $countValue;
        }
    }

    $chartLabels30 = [];
    $chartTaskTrend = [];
    $chartInteractionTrend = [];
    $chartTicketTrend = [];
    $chartNotesTrend = [];
    $chartTimeTrend = [];
    $cursor = new DateTimeImmutable('-' . $activityWindowDays . ' days');
    for ($i = 0; $i <= $activityWindowDays; $i++) {
        $k = $cursor->format('Y-m-d');
        $chartLabels30[] = $cursor->format('d/m');
        $chartTaskTrend[] = (int) ($taskTrendMap[$k] ?? 0);
        $chartInteractionTrend[] = (int) ($interactionTrendMap[$k] ?? 0);
        $chartTicketTrend[] = (int) ($ticketTrendMap[$k] ?? 0);
        $chartNotesTrend[] = (int) (($coreNoteTrendMap[$k] ?? 0) + ($legacyNoteTrendMap[$k] ?? 0));
        $chartTimeTrend[] = (int) ($timeTrendMap[$k] ?? 0);
        $cursor = $cursor->modify('+1 day');
    }

    $chartLabelsCalendar = [];
    $chartCalendarTrend = [];
    $cursorCal = new DateTimeImmutable('today');
    for ($i = 0; $i <= $calendarWindowDays; $i++) {
        $k = $cursorCal->format('Y-m-d');
        $chartLabelsCalendar[] = $cursorCal->format('d/m');
        $chartCalendarTrend[] = (int) ($calendarTrendMap[$k] ?? 0);
        $cursorCal = $cursorCal->modify('+1 day');
    }

    $taskStatusLabels = array_keys($taskStatusCounts);
    $taskStatusSeries = array_values($taskStatusCounts);
    if (empty($taskStatusLabels)) {
        $taskStatusLabels = ['Sin datos'];
        $taskStatusSeries = [1];
    }
    $taskPriorityLabels = array_keys($taskPriorityCounts);
    $taskPrioritySeries = array_values($taskPriorityCounts);
    if (empty($taskPriorityLabels)) {
        $taskPriorityLabels = ['media'];
        $taskPrioritySeries = [0];
    }

    $interactionTypeLabels = array_keys($interactionTypeCounts);
    $interactionTypeSeries = array_values($interactionTypeCounts);
    if (empty($interactionTypeLabels)) {
        $interactionTypeLabels = ['general'];
        $interactionTypeSeries = [0];
    }

    $ticketStatusLabels = array_keys($ticketStatusCounts);
    $ticketStatusSeries = array_values($ticketStatusCounts);
    if (empty($ticketStatusLabels)) {
        $ticketStatusLabels = ['open'];
        $ticketStatusSeries = [0];
    }
    $ticketPriorityLabels = array_keys($ticketPriorityCounts);
    $ticketPrioritySeries = array_values($ticketPriorityCounts);
    if (empty($ticketPriorityLabels)) {
        $ticketPriorityLabels = ['normal'];
        $ticketPrioritySeries = [0];
    }

    $noteTreemapData = [];
    foreach ($coreNoteCategoryCounts as $name => $total) {
        $noteTreemapData[] = ['x' => (string) $name, 'y' => (int) $total];
    }
    if (empty($noteTreemapData)) {
        $noteTreemapData[] = ['x' => 'Sin datos', 'y' => 0];
    }

    $timeUserLabels = array_keys($timeByUser);
    $timeUserHours = array_map(static fn (int $s): int => (int) round($s / 3600), array_values($timeByUser));
    if (empty($timeUserLabels)) {
        $timeUserLabels = ['Sin registros'];
        $timeUserHours = [0];
    }

    $campaignLabels = ['Enviadas', 'Pendientes', 'Fallidas'];
    $campaignSeries = [
        (int) ($campaignDeliveryStats['sent'] ?? 0),
        (int) ($campaignDeliveryStats['pending'] ?? 0),
        (int) ($campaignDeliveryStats['failed'] ?? 0),
    ];
    if (array_sum($campaignSeries) <= 0) {
        $campaignLabels = ['Sin entregas'];
        $campaignSeries = [1];
    }

    $mediaLabels = array_keys($mediaEntityCounts);
    $mediaSeries = array_values($mediaEntityCounts);
    if (empty($mediaLabels)) {
        $mediaLabels = ['Sin adjuntos'];
        $mediaSeries = [0];
    }

    $timelineHeatmap = [];
    $daysES = ['Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom'];
    $weekBuckets = [];
    $startHeat = new DateTimeImmutable('-34 days');
    for ($i = 0; $i < 35; $i++) {
        $d = $startHeat->modify('+' . $i . ' days');
        $dateKey = $d->format('Y-m-d');
        $weekKey = 'S' . $d->format('W');
        $dayIdx = (int) $d->format('N') - 1;
        if (!isset($weekBuckets[$weekKey])) {
            $weekBuckets[$weekKey] = array_fill(0, 7, 0);
        }
        $weekBuckets[$weekKey][$dayIdx] += (int) ($timelineByDate[$dateKey] ?? 0);
    }
    foreach ($weekBuckets as $weekName => $dayValues) {
        $data = [];
        foreach ($daysES as $idx => $lbl) {
            $data[] = ['x' => $lbl, 'y' => (int) ($dayValues[$idx] ?? 0)];
        }
        $timelineHeatmap[] = ['name' => $weekName, 'data' => $data];
    }
    if (empty($timelineHeatmap)) {
        $timelineHeatmap = [['name' => 'S00', 'data' => [['x' => 'Lun', 'y' => 0]]]];
    }

    $healthCurrent = (int) ($client_health_score ?? 0);
    $healthAudit = !empty($healthSeries) ? (int) ($healthSeries[count($healthSeries) - 1]['audit'] ?? 0) : 0;
    $healthTask = !empty($healthSeries) ? (int) ($healthSeries[count($healthSeries) - 1]['task'] ?? 0) : 0;
    $healthNote = !empty($healthSeries) ? (int) ($healthSeries[count($healthSeries) - 1]['note'] ?? 0) : 0;

    // CRMUI-051: bandera real (antes de los fallbacks tipo ['Sin datos'] o
    // series con un 0 de relleno) para decidir si el widget dibuja la
    // gráfica o el estado vacío compartido de una línea.
    $clientHealthHasData = $healthCurrent > 0 || $healthAudit > 0 || $healthTask > 0 || $healthNote > 0;
    $clientActivity30dHasData = (array_sum($chartInteractionTrend) + array_sum($chartTaskTrend)) > 0;
    $clientTasksMixHasData = !empty($taskPriorityCounts);
    $clientTicketsHasData = !empty($ticketStatusCounts);
    $clientKnowledgeMapHasData = !empty($coreNoteCategoryCounts);
    $clientTimelineHasData = array_sum($timelineByDate) > 0;
    $clientTimeInvestmentHasData = !empty($timeByUser);
    $clientNotesTimeHasData = (array_sum($chartNotesTrend) + array_sum($chartTimeTrend)) > 0;
    $clientCalendarHasUpcoming = array_sum($chartCalendarTrend) > 0;
    $clientCampaignHasDeliveries = array_sum($campaignSeries) > 0;

    $chartClientHealthConfig = [
        'type' => 'radialBar',
        'height' => 170,
        'series' => [$healthCurrent, $healthAudit, $healthTask, $healthNote],
        'labels' => ['Global', 'Auditoria', 'Tareas', 'Notas'],
        'plotOptions' => [
            'radialBar' => [
                'hollow' => ['size' => '28%'],
                'dataLabels' => [
                    'name' => ['fontSize' => '10px'],
                    'value' => ['fontSize' => '12px'],
                ],
            ],
        ],
        // Paleta unica por token (assets/js/core-echarts.js): las categorias
        // toman una rampa de un solo matiz y el estado, los tokens semanticos.
        'colors' => ['ramp'],
    ];

    $chartEngagementConfig = [
        'type' => 'area',
        'height' => 170,
        'series' => [
            ['name' => 'Interacciones', 'data' => $chartInteractionTrend],
            ['name' => 'Tareas creadas', 'data' => $chartTaskTrend],
        ],
        'categories' => $chartLabels30,
        'stroke' => ['curve' => 'smooth', 'width' => [3, 2]],
        'fill' => ['opacity' => [0.3, 0.15]],
        'dataLabels' => ['enabled' => false],
        'colors' => ['accent', 'neutral'],
    ];

    $chartTasksRadarConfig = [
        'type' => 'radar',
        'height' => 170,
        'series' => [
            ['name' => 'Prioridades', 'data' => $taskPrioritySeries],
        ],
        'labels' => $taskPriorityLabels,
        'dataLabels' => ['enabled' => true],
        'stroke' => ['width' => 2],
        'fill' => ['opacity' => 0.2],
        'colors' => ['accent'],
    ];

    $chartTicketPolarConfig = [
        'type' => 'polarArea',
        'height' => 170,
        'series' => $ticketStatusSeries,
        'labels' => $ticketStatusLabels,
        'legend' => ['position' => 'bottom'],
        'stroke' => ['colors' => ['#ffffff']],
        'fill' => ['opacity' => 0.85],
        'colors' => ['ramp'],
    ];

    $chartKnowledgeTreemapConfig = [
        'type' => 'treemap',
        'height' => 190,
        'series' => [
            ['name' => 'Categorias', 'data' => $noteTreemapData],
        ],
        'dataLabels' => ['enabled' => true],
        'legend' => ['show' => false],
    ];

    $chartTimelineHeatmapConfig = [
        'type' => 'heatmap',
        'height' => 190,
        'series' => $timelineHeatmap,
        'plotOptions' => ['heatmap' => ['radius' => 4, 'enableShades' => true]],
        'dataLabels' => ['enabled' => false],
        'colors' => ['accent'],
    ];

    $chartTimeBarsConfig = [
        'type' => 'bar',
        'height' => 170,
        'series' => [
            ['name' => 'Horas', 'data' => $timeUserHours],
        ],
        'categories' => $timeUserLabels,
        'plotOptions' => ['bar' => ['horizontal' => true, 'borderRadius' => 4, 'barHeight' => '56%']],
        'dataLabels' => ['enabled' => true],
        'colors' => ['accent'],
    ];

    $chartCalendarLineConfig = [
        'type' => 'line',
        'height' => 170,
        'series' => [
            ['name' => 'Eventos', 'data' => $chartCalendarTrend],
        ],
        'categories' => $chartLabelsCalendar,
        'stroke' => ['curve' => 'smooth', 'width' => 3],
        'dataLabels' => ['enabled' => false],
        'colors' => ['accent'],
    ];

    $chartCampaignsDonutConfig = [
        'type' => 'donut',
        'height' => 170,
        'series' => $campaignSeries,
        'labels' => $campaignLabels,
        'legend' => ['position' => 'bottom'],
        'dataLabels' => ['enabled' => false],
        'plotOptions' => ['pie' => ['donut' => ['size' => '62%']]],
        // Una entrega fallida SI es un fallo, no una categoria: tokens de estado.
        'colors' => ['positive', 'neutral', 'negative'],
    ];

    $chartNotesTimeConfig = [
        'type' => 'line',
        'height' => 170,
        'series' => [
            ['name' => 'Notas', 'data' => $chartNotesTrend],
            ['name' => 'Horas', 'data' => $chartTimeTrend],
        ],
        'categories' => $chartLabels30,
        'stroke' => ['curve' => 'smooth', 'width' => [3, 2]],
        'dataLabels' => ['enabled' => false],
        'colors' => ['accent', 'neutral'],
    ];

    require_once __DIR__ . '/../../../src/Layout/EntityProfileWidgetCatalog.php';
    require_once __DIR__ . '/../../../src/Layout/LayoutEngine.php';
    $layoutContainerId = 'client-profile-layout';
    $layoutEntityType = \App\Layout\EntityProfileWidgetCatalog::ENTITY_CLIENT;
    $layoutItems = \App\Layout\EntityProfileWidgetCatalog::labelsFor($layoutEntityType);
    $layoutWidgetMounts = [];
    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
        $layoutMounts = $gestor_modulos->obtenerMontajes('layout.widgets', isset($current_group_id) ? (int) $current_group_id : null);
        foreach ($layoutMounts as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $widgetScope = strtolower(trim((string) ($mount['scope'] ?? '')));
            if ($widgetScope !== '' && $widgetScope !== 'client_profile' && $widgetScope !== 'all' && $widgetScope !== '*') {
                continue;
            }
            $widgetId = strtolower(trim((string) ($mount['id'] ?? '')));
            if ($widgetId === '' || !preg_match('/^[a-z0-9_\-]+$/', $widgetId)) {
                continue;
            }
            $widgetPath = (string) ($mount['path'] ?? '');
            if ($widgetPath === '' || !is_file($widgetPath)) {
                continue;
            }
            if (!array_key_exists($widgetId, $layoutItems)) {
                $layoutItems[$widgetId] = trim((string) ($mount['title'] ?? $widgetId));
            }
            $layoutWidgetMounts[$widgetId] = $mount;
        }
    }
    // CRMUI-050: scope compartido `entity_profile` (scope_entity_id=0). Un
    // prospecto es un cliente futuro: al convertirlo, su ficha no debe cambiar
    // de forma, así que Cliente y Prospecto comparten una sola composición por
    // usuario en vez de una por entidad. La visibilidad se resuelve en
    // servidor para que un bloque oculto no parpadee tras un swap HTMX.
    $layoutDefaultVisibleIds = \App\Layout\EntityProfileWidgetCatalog::defaultVisibleIdsFor($layoutEntityType);
    foreach (array_keys($layoutWidgetMounts) as $layoutMountWidgetIdDefault) {
        $layoutDefaultVisibleIds[] = $layoutMountWidgetIdDefault;
    }
    $layoutActiveIds = $layoutDefaultVisibleIds;
    if (isset($current_user_id) && (int) $current_user_id > 0) {
        try {
            $layoutActiveIds = (new \App\Layout\LayoutEngine($pdo))->resolveSelection(
                'entity_profile',
                0,
                (int) $current_user_id,
                isset($current_group_id) ? (int) $current_group_id : null,
                array_keys($layoutItems),
                $layoutDefaultVisibleIds,
                0,
                'desktop'
            );
        } catch (\Throwable $e) {
            // El catálogo y los valores por defecto siguen siendo un fallback válido.
        }
    }
    $layoutIsHidden = static function (string $id) use ($layoutActiveIds): string {
        return in_array($id, $layoutActiveIds, true) ? '' : ' hidden';
    };
    // CRMUI-051: la excepción de ancho de un widget vive en el catálogo
    // (EntityProfileWidgetCatalog::spanFor()), nunca improvisada en el
    // markup; la vista sólo traduce ese dato a data-ds-widget-span.
    $layoutSpanAttr = static function (string $id): string {
        $span = \App\Layout\EntityProfileWidgetCatalog::spanFor($id);
        return $span !== null ? ' data-ds-widget-span="' . s($span) . '"' : '';
    };
    ?>
    <?php if (in_array($detalle_tab, ['tareas', 'campanas_email'], true)): ?>
        <?php include __DIR__ . '/../profile_collection_styles.php'; ?>
    <?php endif; ?>
    <div
        class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6"
    >
        <span hidden data-workspace-breadcrumb-label="<?php echo s((string) ($client['name'] ?? 'Cliente')); ?>"></span>
        <?php if ($action_ok === true): ?>
            <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($action_message !== '' ? $action_message : 'Operación ejecutada correctamente.'); ?>">
                <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($action_message !== '' ? $action_message : 'Operación ejecutada correctamente.'); ?></p>
            </div>
        <?php elseif ($action_error): ?>
            <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $action_error); ?>">
                <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
            </div>
        <?php endif; ?>
        <?php ob_start(); ?>
            <button type="button" id="client-open-interaction-modal" data-client-interaction-open="1" class="<?php echo ui_button_classes('primary', 'md'); ?>"><span class="text-base leading-none" aria-hidden="true">+</span> Registrar interacción</button>
            <button type="button" id="client-open-media" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Medios</button>
            <button hx-get="router.php?view=clientes&modo=lista" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver a clientes</button>
        <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
        <?php
            $moduleHeroKey = 'clientes';
            $moduleHeroTitle = 'Ficha Integral';
            $moduleHeroDescription = 'Cliente 360 · ' . (string) ($client['name'] ?? 'Cliente');
            $moduleHeroSectionClass = 'client-profile-hero';
            $moduleHeroOnCanvas = true;
            include __DIR__ . '/../module_hero.php';
            unset($moduleHeroActionsHtml, $moduleHeroKey, $moduleHeroTitle, $moduleHeroDescription, $moduleHeroSectionClass, $moduleHeroOnCanvas);
        ?>
        <button
            type="button"
            id="client-open-activity-slideover"
            data-activity-title="Actividad rápida · <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>"
            data-activity-url="router.php?view=clientes&action=activity_quick&client_id=<?php echo (int) $client_id; ?>"
            data-activity-key="client"
            data-activity-id="<?php echo (int) $client_id; ?>"
            onclick="if (window.crmOpenClientActivityQuick) { window.crmOpenClientActivityQuick(this); } else if (window.crmOpenActivityQuickFromButton) { window.crmOpenActivityQuickFromButton(this); }"
            class="hidden"
        >Actividad rápida</button>
        <section id="client-history-section" class="hidden" aria-hidden="true">
            <button type="button" id="client-history-toggle" class="w-full flex items-center justify-between gap-3 text-left" aria-expanded="true" aria-controls="client-history-content">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Historial de cambios</h3>
                <span class="inline-flex items-center gap-2">
                    <span class="label-mono text-[10px] text-secondary">Snapshots: <?php echo (int) count($clientSnapshots); ?></span>
                    <svg id="client-history-chevron" class="w-4 h-4 text-secondary transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                </span>
            </button>
            <div id="client-history-content" class="mt-3">
                <?php if (empty($clientSnapshots)): ?>
                    <p class="label-mono text-[10px] text-secondary">Sin snapshots todavía.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($clientSnapshots as $snapshot): ?>
                            <?php $diffCount = is_array($snapshot['diff'] ?? null) ? count($snapshot['diff']) : 0; ?>
                            <article class="p-3 rounded-md border border-secondary/15 bg-neutral/30 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                                <p class="label-mono text-[10px] text-primary">
                                    <?php echo s((string) ($snapshot['created_at'] ?? '')); ?>
                                    · <?php echo s((string) ($snapshot['actor_label'] ?? 'sistema')); ?>
                                    · cambios: <?php echo (int) $diffCount; ?>
                                </p>
                                <form
                                    hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=<?php echo urlencode($detalle_tab); ?>&month=<?php echo urlencode($detalle_month_input); ?>&action=revert_snapshot"
                                    hx-target="#main-content"
                                    hx-swap="innerHTML"
                                    hx-confirm="¿Revertir este cliente al estado de este snapshot?"
                                >
                                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                    <input type="hidden" name="snapshot_id" value="<?php echo (int) ($snapshot['id'] ?? 0); ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Revertir</button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <script data-fragment-script>
        (() => {
            const toggle = document.getElementById('client-history-toggle');
            const content = document.getElementById('client-history-content');
            const chevron = document.getElementById('client-history-chevron');
            if (!toggle || !content || !chevron || toggle.dataset.bound === '1') return;
            toggle.dataset.bound = '1';
            const storageKey = 'crm_client_history_collapsed_v1';
            const applyState = (collapsed) => {
                content.classList.toggle('hidden', collapsed);
                chevron.style.transform = collapsed ? 'rotate(-90deg)' : '';
                toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                try {
                    window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
                } catch (_) {}
            };
            let collapsed = false;
            try {
                collapsed = window.localStorage.getItem(storageKey) === '1';
            } catch (_) {}
            applyState(collapsed);
            toggle.addEventListener('click', () => {
                applyState(toggle.getAttribute('aria-expanded') === 'true');
            });
        })();
        </script>

        <section class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <?php
                /*
                 * PISTA HUNDIDA Y SELECCIONADA ELEVADA: forma `segment`.
                 *
                 * Gemela de la barra del 360 de Prospectos, que se arregló en
                 * `88bc2ad`. Aquí seguía en la forma `chip` y SIN GEOMETRÍA
                 * ninguna en el marcado -sin caja, sin radio, sin relleno-, y
                 * `chip` sólo cambia el matiz de la superficie: activa e
                 * inactiva quedaban en dos grises contiguos sobre una fila de
                 * texto suelto. Eso es lo que se reporta como "en clientes las
                 * pestañas no están": están, pero no se ven.
                 *
                 * El criterio está escrito en `assets/css/src/app.css`, junto a
                 * `.ui-selectable--tab`. La pista la pinta el CONTENEDOR y la
                 * geometría vive en el marcado; ambas se copian del patrón de
                 * `views/notas.php` y del 360 de Prospectos, sin inventar una
                 * tercera forma.
                 */
            ?>
            <div class="ui-selectable-track inline-flex min-h-10 max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">
                <?php foreach ($detalle_tabs as $tab_id => $tab_label): ?>
                    <?php $is_active_tab = $detalle_tab === $tab_id; ?>
                    <button
                            hx-get="router.php?view=cliente_ficha&id=<?php echo (int) $client_id; ?>&tab=<?php echo urlencode($tab_id); ?>&month=<?php echo urlencode($detalle_month_input); ?>"
                            hx-push-url="admin.php?view=cliente_ficha&id=<?php echo (int) $client_id; ?>&tab=<?php echo urlencode($tab_id); ?>&month=<?php echo urlencode($detalle_month_input); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        <?php echo ui_selected_attribute($is_active_tab, 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 shrink-0 items-center justify-center rounded-md px-4 font-display text-sm uppercase tracking-tight transition-all"
                    ><?php echo s($tab_label); ?></button>
                <?php endforeach; ?>
            </div>
            <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')): ?>
                <div id="client-360-tabs-hook" class="mt-3 flex items-center gap-2 overflow-x-auto no-scrollbar">
                    <?php $gestor_modulos->do_hook('client_360_tabs', $client_id, $client, $detalle_tab); ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($detalle_tab === 'vista_general'): ?>
        <style>
        #client-profile-sidebar { display: none; }
        #client-context-rail { display: none; }
        @media (min-width: 1280px) {
            #client-profile-shell { display: grid; grid-template-columns: 18rem minmax(0, 1fr) 2.75rem; align-items: start; gap: 1.25rem; transition: grid-template-columns .26s ease; }
            #client-profile-shell.is-context-open { grid-template-columns: 18rem minmax(0, 1fr) minmax(20rem, 25vw); }
            #client-profile-sidebar { display: block !important; position: sticky; top: 1rem; background: linear-gradient(155deg, color-mix(in srgb, var(--color-tertiary) 18%, var(--color-surface)) 0%, color-mix(in srgb, var(--color-tertiary) 6%, var(--color-surface)) 52%, var(--color-surface) 100%) !important; border-color: color-mix(in srgb, var(--color-tertiary) 34%, transparent) !important; box-shadow: inset 4px 0 0 var(--color-tertiary), 0 16px 38px -30px color-mix(in srgb, var(--color-primary) 38%, transparent); }
            #client-context-rail { display: flex; position: sticky; top: 1rem; min-height: 34rem; overflow: hidden; border: 1px solid color-mix(in srgb, var(--color-tertiary) 24%, transparent); border-radius: var(--radius-lg, .5rem); background: var(--color-surface); box-shadow: 0 16px 38px -30px color-mix(in srgb, var(--color-primary) 38%, transparent); }
            #client-context-rail-toggle { flex: 0 0 2.75rem; display: flex; align-items: center; justify-content: center; border: 0; border-right: 1px solid color-mix(in srgb, var(--color-tertiary) 20%, transparent); background: color-mix(in srgb, var(--color-tertiary) 12%, var(--color-surface)); color: var(--color-tertiary); writing-mode: vertical-rl; letter-spacing: .14em; text-transform: uppercase; font: 700 10px var(--font-label, monospace); transition: background-color .18s ease, color .18s ease; }
            #client-context-rail-toggle:hover { background: var(--color-tertiary); color: #fff; }
            #client-context-rail-content { display: none; min-width: 0; flex: 1; max-height: calc(100vh - 7rem); overflow: auto; }
            #client-profile-shell.is-context-open #client-context-rail-content { display: block; }
            #client-profile-shell.is-context-open #client-context-rail-toggle { writing-mode: horizontal-tb; flex-basis: auto; width: 100%; min-height: 2.75rem; border-right: 0; border-bottom: 1px solid color-mix(in srgb, var(--color-tertiary) 20%, transparent); }
            #client-profile-shell.is-context-open #client-context-rail { display: block; }
            #client-profile-base-mobile { display: none !important; }
        }
        </style>
        <div id="client-profile-shell" class="xl:grid xl:grid-cols-[18rem_minmax(0,1fr)] xl:items-start xl:gap-6">
            <aside id="client-profile-sidebar" class="hidden xl:block xl:sticky xl:top-4 rounded-lg border border-tertiary/20 bg-gradient-to-b from-tertiary/10 via-surface to-surface p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <?php
                    $commercialIdentityEntityType = 'client';
                    $commercialIdentityRow = $client;
                    $commercialIdentitySize = 72;
                    $commercialIdentityClass = 'h-14 w-14 shrink-0 rounded-lg border border-tertiary/25 object-cover bg-surface';
                    $commercialIdentityAlt = 'Avatar de ' . (string) ($client['name'] ?? 'cliente');
                    include __DIR__ . '/../commercial_identity_avatar.php';
                    unset($commercialIdentityEntityType, $commercialIdentityRow, $commercialIdentitySize, $commercialIdentityClass, $commercialIdentityAlt);
                    ?>
                    <div class="min-w-0">
                        <p class="label-mono text-[9px] text-tertiary">Perfil de cliente</p>
                        <h3 class="mt-1 truncate font-display text-xl font-bold tracking-tight text-primary uppercase"><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></h3>
                    </div>
                    <span class="shrink-0 rounded-md px-2 py-1 label-mono text-[8px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo $client_type === 'empresa' ? 'Empresa' : 'Persona'; ?></span>
                    <?php $relatedEntityCount = $client_type === 'empresa' ? count($representatives ?? []) : count($represented_companies ?? []); ?>
                    <?php if ($relatedEntityCount > 0): ?>
                        <span class="shrink-0 <?php echo ui_badge_classes('special', 'soft', 'sm'); ?>" title="<?php echo $client_type === 'empresa' ? 'Representantes vinculados' : 'Empresas representadas'; ?>"><?php echo (int) $relatedEntityCount; ?> <?php echo $client_type === 'empresa' ? 'REP.' : 'EMP.'; ?></span>
                    <?php endif; ?>
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2" aria-label="Acciones del perfil">
                    <button type="button" data-client-open-dialog="tags" title="Gestionar etiquetas" aria-label="Gestionar etiquetas" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.59 13.41 11 23l-8.59-8.59A2 2 0 0 1 2 13V4a2 2 0 0 1 2-2h9a2 2 0 0 1 1.41.59l6.18 6.18a2 2 0 0 1 0 2.82Z"/><circle cx="7.5" cy="7.5" r="1"/></svg>
                    </button>
                    <button type="button" data-client-open-dialog="staff" title="Asignar equipo" aria-label="Asignar equipo" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2M19 8v6M16 11h6"/></svg>
                    </button>
                    <button type="button" id="client-sidebar-media" title="Archivos y medios" aria-label="Archivos y medios" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="m8 15 2-2 2 2 3-3 3 3"/></svg>
                    </button>
                </div>
                <div class="mt-3 flex items-center gap-1" data-pines-rating-group="1" data-rating-value="<?php echo (int) $client_profile_rating; ?>" data-rating-entity-type="client" data-rating-entity-id="<?php echo (int) $client_id; ?>">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <button type="button" <?php echo ui_selected_attribute($client_profile_rating >= $i, 'pressed'); ?> class="h-5 w-5 transition-colors" data-star-value="<?php echo $i; ?>" title="Valoración <?php echo $i; ?>">
                            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.176 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81H7.03a1 1 0 00.95-.69l1.07-3.292z"/></svg>
                        </button>
                    <?php endfor; ?>
                </div>
                <div class="mt-5 space-y-3 border-t border-secondary/10 pt-4">
                    <?php if (!empty($client['phone'])): ?>
                        <a href="https://wa.me/<?php echo s((string) preg_replace('/\D+/', '', (string) $client['phone'])); ?>" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-md px-2 py-2 text-sm text-primary hover:bg-emerald-500/10 hover:text-emerald-700">
                            <span class="grid h-7 w-7 place-items-center rounded-md bg-emerald-500/10 text-emerald-700">◔</span><span class="truncate"><?php echo s((string) $client['phone']); ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($client['email'])): ?>
                        <a href="mailto:<?php echo s((string) $client['email']); ?>" class="flex items-center gap-3 rounded-md px-2 py-2 text-sm text-primary hover:bg-blue-500/10 hover:text-blue-700">
                            <span class="grid h-7 w-7 place-items-center rounded-md bg-blue-500/10 text-blue-700">@</span><span class="truncate"><?php echo s((string) $client['email']); ?></span>
                        </a>
                    <?php endif; ?>
                    <div class="flex items-center gap-3 px-2 py-2 text-sm text-secondary"><span class="grid h-7 w-7 place-items-center rounded-md bg-amber-500/10 text-amber-700">#</span><span><?php echo s((string) ($client['dni'] ?: 'Sin DNI / ID')); ?></span></div>
                </div>
                <div class="mt-4 border-t border-secondary/10 pt-4">
                    <p class="label-mono text-[9px] text-secondary mb-2">Etiquetas</p>
                    <?php if (empty($client_tags)): ?>
                        <p class="label-mono text-[9px] text-secondary">Sin etiquetas.</p>
                    <?php else: ?>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach (array_slice($client_tags, 0, 6) as $tag_row): ?>
                                <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=remove_tag" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex">
                                    <input type="hidden" name="assignment_id" value="<?php echo (int) ($tag_row['assignment_id'] ?? 0); ?>">
                                    <button type="submit" title="Quitar etiqueta" class="rounded-md border px-2 py-1 label-mono text-[8px] hover:brightness-90" style="border-color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>66; background-color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>1A; color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>"><?php echo s((string) ($tag_row['name'] ?? 'Tag')); ?> <span aria-hidden="true">×</span></button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-4 border-t border-secondary/10 pt-4">
                    <p class="label-mono text-[9px] text-secondary mb-1">Relación</p>
                    <p class="text-xs text-primary"><?php echo s(trim((string) ($client['source'] ?? $client['origin'] ?? '')) ?: 'Origen sin registrar'); ?></p>
                    <p class="mt-1 text-xs text-secondary"><?php echo s(trim(implode(', ', array_filter([(string) ($client['city'] ?? ''), (string) ($client['province'] ?? '')]))) ?: 'Ubicación sin registrar'); ?></p>
                </div>
                <div class="mt-4 border-t border-secondary/10 pt-4">
                    <p class="label-mono text-[9px] text-secondary mb-2">Equipo asignado</p>
                    <?php if (empty($staff_assignments)): ?>
                        <p class="label-mono text-[9px] text-secondary">Sin responsables.</p>
                    <?php else: ?>
                        <div class="space-y-1.5">
                            <?php foreach (array_slice($staff_assignments, 0, 4) as $staff_row): ?>
                                <div class="flex items-center justify-between gap-2 rounded-md bg-neutral/60 px-2 py-1.5">
                                    <p class="min-w-0 truncate text-xs text-primary"><?php echo s((string) ($staff_row['user_name'] ?? 'Usuario')); ?><span class="text-secondary"> · <?php echo s((string) (($staff_row['role_label'] ?? '') !== '' ? $staff_row['role_label'] : 'Responsable')); ?></span></p>
                                    <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=unassign_staff" hx-target="#main-content" hx-swap="innerHTML" class="shrink-0"><input type="hidden" name="assignment_id" value="<?php echo (int) ($staff_row['id'] ?? 0); ?>"><button type="submit" title="Quitar responsable" class="text-secondary hover:text-red-700" aria-label="Quitar responsable">×</button></form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
        <div id="client-profile-main" class="min-w-0">
        <section id="client-profile-base-mobile" class="xl:hidden bg-surface rounded-lg border border-secondary/10 p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Perfil base</p>
                    <h3 class="text-2xl font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) ($client['name'] ?? '')); ?></h3>
                    <div class="mt-2 flex items-center gap-1" data-pines-rating-group="1" data-rating-value="<?php echo (int) $client_profile_rating; ?>" data-rating-entity-type="client" data-rating-entity-id="<?php echo (int) $client_id; ?>">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <button type="button" <?php echo ui_selected_attribute($client_profile_rating >= $i, 'pressed'); ?> class="w-5 h-5 transition-colors" data-star-value="<?php echo $i; ?>" title="Valoración <?php echo $i; ?>">
                                <svg viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.176 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81H7.03a1 1 0 00.95-.69l1.07-3.292z"/></svg>
                            </button>
                        <?php endfor; ?>
                    </div>
                    <?php if (!empty($client_profile_badges)): ?>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <?php foreach ($client_profile_badges as $badge): ?>
                                <span class="<?php echo s((string) ($badge['class'] ?? ui_badge_classes('neutral', 'dot', 'xs'))); ?>" title="<?php echo s((string) ($badge['tooltip'] ?? '')); ?>">
                                    <?php echo s((string) ($badge['label'] ?? 'Info')); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        hx-get="router.php?view=notas&modo=lista&client_id=<?php echo (int) $client_id; ?>&crear=1"
                        hx-target="#main-content"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >Nueva nota</button>
                    <button
                        hx-get="router.php?view=notas&modo=lista&client_id=<?php echo (int) $client_id; ?>"
                        hx-target="#main-content"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >Ver notas 360</button>
                    <span class="inline-flex items-center gap-2 px-3 py-1 rounded-md label-mono text-[9px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">
                        <?php echo $client_icon; ?>
                        <?php echo $client_type === 'empresa' ? 'Empresa' : 'Persona'; ?>
                    </span>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mt-5">
                <div><p class="label-mono text-[10px] text-secondary">DNI / ID</p><p class="text-sm text-primary"><?php echo s((string) ($client['dni'] ?: '---')); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Correo</p><p class="text-sm text-primary"><?php echo s((string) ($client['email'] ?: '---')); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Teléfono</p><p class="text-sm text-primary"><?php echo s((string) ($client['phone'] ?: '---')); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Ubicación</p><p class="text-sm text-primary"><?php echo s(trim((string) (($client['city'] ?? '') . ' ' . ($client['province'] ?? ''))) ?: '---'); ?></p></div>
            </div>
            <?php
            /*
             * LA FICHA PINTA LO QUE LA ZONA DISENO, Y NO CON SU PROPIA COPIA.
             *
             * Este bloque estaba escrito a mano aqui y la ficha de prospecto no lo
             * tenia: la agrupacion por seccion, el orden y la lectura del valor
             * viven ahora en `views/partials/custom_field_profile_values.php`, que
             * es a la ficha lo que `custom_field_control.php` es al modal. El
             * marcado que sale es el mismo que salia.
             */
            $custom_field_profile_groups = $client_custom_groups;
            $custom_field_profile_values = $client_custom_values;
            include __DIR__ . '/../custom_field_profile_values.php';
            ?>
        </section>

        <div class="flex items-center justify-end gap-2 -mb-1">
            <div class="flex" data-context-guide-slot></div>
            <?php include __DIR__ . '/../core_dashboard_grid_editor_unlimited.php'; ?>
        </div>
        <div id="client-profile-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
        <div data-dashboard-layout-group="panel">
        <section data-layout-item="change_history" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('change_history'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Historial de cambios</p><p class="nxg-widget__meta">Snapshots: <?php echo (int) count($clientSnapshots); ?></p></div>
            <?php if (empty($clientSnapshots)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin snapshots todavía.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($clientSnapshots as $snapshot): ?>
                        <?php $diffCount = is_array($snapshot['diff'] ?? null) ? count($snapshot['diff']) : 0; ?>
                        <article class="flex flex-col gap-2 rounded-md border border-secondary/15 bg-neutral/30 p-3 md:flex-row md:items-center md:justify-between"><p class="label-mono text-[10px] text-primary"><?php echo s((string) ($snapshot['created_at'] ?? '')); ?> · <?php echo s((string) ($snapshot['actor_label'] ?? 'sistema')); ?> · cambios: <?php echo (int) $diffCount; ?></p><form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=revert_snapshot" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Revertir este cliente al estado de este snapshot?"><input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>"><input type="hidden" name="snapshot_id" value="<?php echo (int) ($snapshot['id'] ?? 0); ?>"><button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Revertir</button></form></article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section data-layout-item="mapa_ubicacion" data-ds-surface="card" data-ds-widget-kind="module" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('mapa_ubicacion'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Mapa del cliente</p>
            </div>
            <div
                id="client-map-<?php echo (int) $client_id; ?>"
                class="w-full rounded-md border border-secondary/20 bg-neutral/30"
                style="height: 300px; min-height: 300px;"
                data-client-map="1"
                data-latitude="<?php echo s((string) ($client['latitude'] ?? '')); ?>"
                data-longitude="<?php echo s((string) ($client['longitude'] ?? '')); ?>"
                data-client-name="<?php echo s((string) ($client['name'] ?? 'Cliente')); ?>"
            ></div>
            <p id="client-map-status-<?php echo (int) $client_id; ?>" class="mt-2 label-mono text-[9px] text-secondary">Cargando mapa local...</p>
        </section>

        <section data-layout-item="w_health_risk" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_health_risk'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Salud y riesgo</p>
                <p class="nxg-widget__meta">Promedio: <?php echo (int) $healthAvg; ?></p>
            </div>
            <?php if ($clientHealthHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartClientHealthConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin histórico de salud registrado para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_activity_30d" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_activity_30d'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Actividad comercial 30 días</p>
                <p class="nxg-widget__meta">Interacciones: <?php echo (int) array_sum($interactionTypeSeries); ?></p>
            </div>
            <?php if ($clientActivity30dHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartEngagementConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin interacciones ni tareas en los últimos 30 días.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_tasks_mix" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_tasks_mix'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Mix de tareas</p>
                <p class="nxg-widget__meta">Totales: <?php echo (int) array_sum($taskStatusSeries); ?></p>
            </div>
            <?php if ($clientTasksMixHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartTasksRadarConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin tareas registradas para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_tickets_service" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_tickets_service'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Soporte y tickets</p>
                <p class="nxg-widget__meta">Msgs/ticket: <?php echo number_format($ticketMessageAvg, 1); ?></p>
            </div>
            <?php if ($clientTicketsHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartTicketPolarConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin tickets de soporte para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_knowledge_map" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel"<?php echo $layoutSpanAttr('w_knowledge_map'); ?> class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_knowledge_map'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Mapa de conocimiento</p>
                <p class="nxg-widget__meta">Categorías: <?php echo count($coreNoteCategoryCounts); ?></p>
            </div>
            <?php if ($clientKnowledgeMapHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartKnowledgeTreemapConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin notas categorizadas para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_timeline_heatmap" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel"<?php echo $layoutSpanAttr('w_timeline_heatmap'); ?> class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_timeline_heatmap'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Heatmap actividad 360</p>
                <p class="nxg-widget__meta">Últimas 5 semanas</p>
            </div>
            <?php if ($clientTimelineHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartTimelineHeatmapConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin actividad registrada en las últimas 5 semanas.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_time_investment" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_time_investment'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Inversión de tiempo</p>
                <p class="nxg-widget__meta">Horas acumuladas</p>
            </div>
            <?php if ($clientTimeInvestmentHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartTimeBarsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin registros de tiempo para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_calendar_load" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_calendar_load'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Carga de calendario</p>
                <p class="nxg-widget__meta">Próx. <?php echo (int) $calendarWindowDays; ?> días</p>
            </div>
            <?php if ($clientCalendarHasUpcoming): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartCalendarLineConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin eventos de calendario próximos para este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_campaign_delivery" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_campaign_delivery'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Entregabilidad de campañas</p>
                <p class="nxg-widget__meta">Coincidencia por email</p>
            </div>
            <?php if ($clientCampaignHasDeliveries): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartCampaignsDonutConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin entregas de campañas para el correo de este cliente.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="w_notes_time_correlation" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('w_notes_time_correlation'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Notas vs tiempo</p>
                <p class="nxg-widget__meta">Correlación operativa</p>
            </div>
            <?php if ($clientNotesTimeHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($chartNotesTimeConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: ?>
                <?php
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin notas ni tiempo registrado para correlacionar.', 'class' => 'core-state--compact'];
                include __DIR__ . '/../core_state.php';
                unset($coreState);
                ?>
            <?php endif; ?>
        </section>

        <section data-layout-item="agenda_tareas" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('agenda_tareas'); ?>>
                <div id="client-agenda-content">
                <div class="nxg-widget__head">
                    <p class="nxg-widget__title">Agenda de tareas</p>
                    <p class="nxg-widget__meta">Total: <?php echo (int) ($task_summary['total'] ?? 0); ?></p>
                </div>
                <div class="flex flex-wrap gap-2 mb-4">
                    <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Pendientes: <?php echo (int) ($task_summary['pendientes'] ?? 0); ?></span>
                    <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Completadas: <?php echo (int) ($task_summary['completadas'] ?? 0); ?></span>
                </div>
                <?php if (empty($tasks)): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay tareas vinculadas a este cliente.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($tasks as $task): ?>
                            <?php
                            $task_status = strtolower((string) ($task['status'] ?? 'pendiente'));
                            $task_is_done = in_array($task_status, ['completada', 'realizada'], true);
                            $task_description = trim((string) ($task['description'] ?? ''));
                            $task_source_type = strtolower(trim((string) ($task['source_type'] ?? '')));
                            $task_source_id = (int) ($task['source_id'] ?? 0);
                            $status_class = $task_is_done
                                ? ui_badge_classes('success', 'soft', 'sm')
                                : ui_badge_classes('warning', 'soft', 'sm');
                            ?>
                            <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                                <div class="flex flex-wrap items-center gap-2 mb-1">
                                    <form hx-post="router.php?view=clientes&action=toggle_task_status&client_id=<?php echo (int) $client_id; ?>&detalle=1&detalle_month=<?php echo urlencode($detalle_month_input); ?>" hx-target="#client-agenda-content" hx-select="#client-agenda-content" hx-swap="outerHTML" class="inline-flex items-center">
                                        <input type="hidden" name="id" value="<?php echo (int) ($task['id'] ?? 0); ?>">
                                        <input type="hidden" name="checked" value="0">
                                        <input
                                            type="checkbox"
                                            name="checked"
                                            value="1"
                                            class="<?php echo ui_field_classes('choice'); ?>"
                                            <?php echo $task_is_done ? 'checked' : ''; ?>
                                            onchange="this.form.requestSubmit()"
                                            title="Marcar completada"
                                        >
                                    </form>
                                    <p class="text-sm font-semibold <?php echo $task_is_done ? 'text-secondary line-through' : 'text-primary'; ?>"><?php echo s((string) ($task['title'] ?? '')); ?></p>
                                    <span class="<?php echo $status_class; ?>"><?php echo s((string) ($task['status'] ?? 'pendiente')); ?></span>
                                    <span class="px-2 py-0.5 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Prioridad: <?php echo s((string) ($task['priority'] ?? 'media')); ?></span>
                                    <?php if ($task_source_type === 'interaction' && $task_source_id > 0): ?>
                                        <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Origen: interacción #<?php echo (int) $task_source_id; ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="label-mono text-[9px] <?php echo $task_is_done ? 'text-secondary line-through' : 'text-secondary'; ?>">Vence: <?php echo s((string) (($task['due_at'] ?? '') !== '' ? $task['due_at'] : 'Sin fecha')); ?></p>
                                <?php if ($task_description !== ''): ?>
                                    <p class="text-xs text-secondary whitespace-pre-line mt-1 <?php echo $task_is_done ? 'line-through' : ''; ?>"><?php echo s($task_description); ?></p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </div>
        </section>
        </div>

        <section data-client-profile-support="empresas_representa" class="hidden bg-surface rounded-lg border border-secondary/10 p-5">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-4"><?php echo $client_type === 'empresa' ? 'Representantes' : 'Empresas que representa'; ?></h3>
                <?php if ($client_type === 'empresa'): ?>
                    <?php if (empty($representatives)): ?>
                        <p class="label-mono text-[10px] text-secondary">Sin representantes vinculados.</p>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($representatives as $rep): ?>
                                <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                                    <a
                                        href="admin.php?view=clientes&modo=detalle&id=<?php echo (int) ($rep['id'] ?? 0); ?>"
                                        hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) ($rep['id'] ?? 0); ?>"
                                        hx-target="#main-content"
                                        hx-swap="innerHTML"
                                        class="text-sm font-semibold text-primary hover:text-tertiary transition-colors"
                                    ><?php echo s((string) ($rep['name'] ?? '')); ?></a>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) (($rep['email'] ?? '') !== '' ? $rep['email'] : 'Sin correo')); ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if (empty($represented_companies)): ?>
                        <p class="label-mono text-[10px] text-secondary">No representa empresas actualmente.</p>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($represented_companies as $company): ?>
                                <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                                    <a
                                        href="admin.php?view=clientes&modo=detalle&id=<?php echo (int) ($company['id'] ?? 0); ?>"
                                        hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) ($company['id'] ?? 0); ?>"
                                        hx-target="#main-content"
                                        hx-swap="innerHTML"
                                        class="text-sm font-semibold text-primary hover:text-tertiary transition-colors"
                                    ><?php echo s((string) ($company['name'] ?? '')); ?></a>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) (($company['email'] ?? '') !== '' ? $company['email'] : 'Sin correo')); ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
        </section>

        <div data-dashboard-layout-group="panel">
        <section data-layout-item="hitos_rapidos" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('hitos_rapidos'); ?>>
                <div class="nxg-widget__head">
                    <p class="nxg-widget__title">Hitos rápidos (30 días)</p>
                    <p class="nxg-widget__meta">Vista agenda</p>
                </div>
                <?php if (empty($milestones)): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay hitos próximos para este cliente.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($milestones as $milestone): ?>
                            <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($milestone['detail'] ?? 'Hito')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) date('Y-m-d H:i', (int) ($milestone['ts'] ?? $now_ts))); ?></p>
                                </div>
                                <span class="<?php echo s((string) ($milestone['color_class'] ?? ui_badge_classes('neutral', 'soft', 'sm'))); ?>">
                                    <?php echo s((string) ($milestone['label'] ?? 'Hito')); ?>
                                </span>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

        </section>
        </div>

        <section data-client-profile-support="calendario_operativo" class="hidden bg-surface rounded-lg border border-secondary/10 p-5">
            <?php
            $calendar_scope = 'client';
            $calendar_scope_id = (int) $client_id;
            $calendar_mode = 'week';
            $calendar_month = $detalle_month_input;
            $calendar_week = date('Y-m-d');
            $calendar_sources = '';
            $calendar_title = 'Calendario Operativo';
            include __DIR__ . '/../calendar_widget.php';
            ?>
        </section>

        <section data-client-profile-support="tags" class="hidden bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
                <h3 class="font-display font-semibold text-primary uppercase tracking-tight text-lg">Etiquetas</h3>
                <div id="client-tags-toast" class="hidden rounded-md border px-3 py-2 label-mono text-[10px]"></div>
                <div id="client-tags-list" class="flex flex-wrap gap-2">
                    <?php if (empty($client_tags)): ?>
                        <p class="label-mono text-[10px] text-secondary">Sin etiquetas.</p>
                    <?php else: ?>
                        <?php foreach ($client_tags as $tag_row): ?>
                            <form
                                hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=remove_tag"
                                hx-target="#client-tags-list"
                                hx-select="#client-tags-list"
                                hx-swap="outerHTML"
                                class="inline-flex"
                            >
                                <input type="hidden" name="assignment_id" value="<?php echo (int) ($tag_row['assignment_id'] ?? 0); ?>">
                                <button type="submit" class="px-2 py-1 rounded-md border label-mono text-[9px]" style="border-color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>66; background-color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>1A; color: <?php echo s((string) ($tag_row['color'] ?? '#3B82F6')); ?>">
                                    <?php echo s((string) ($tag_row['name'] ?? 'Tag')); ?> ×
                                </button>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <form
                    id="client-tags-form"
                    hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=assign_tag"
                    hx-target="#client-tags-list"
                    hx-select="#client-tags-list"
                    hx-swap="outerHTML"
                    class="hidden space-y-2"
                >
                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                    <input id="client-tag-id" type="hidden" name="tag_id" value="0">
                    <input id="client-new-tag-name" type="text" name="new_tag_name" list="client-tags-suggestions" placeholder="Buscar o crear etiqueta (Enter)" class="<?php echo ui_field_classes('text'); ?>">
                    <datalist id="client-tags-suggestions">
                        <?php foreach ($all_available_tags as $tag_option): ?>
                            <?php
                            $tagName = trim((string) ($tag_option['name'] ?? ''));
                            if ($tagName === '') {
                                continue;
                            }
                            ?>
                            <option value="<?php echo s($tagName); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <input id="client-new-tag-color" type="hidden" name="new_tag_color" value="#3B82F6">
                </form>
            </section>

        <section id="client-staff-block" data-client-profile-support="staff_asignado" class="hidden bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
                <div id="client-staff-content" class="space-y-4">
                <h3 class="font-display font-semibold text-primary uppercase tracking-tight text-lg">Staff Asignado</h3>
                <?php if (empty($staff_assignments)): ?>
                    <p class="label-mono text-[10px] text-secondary">Sin staff asignado.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($staff_assignments as $staff_row): ?>
                            <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($staff_row['user_name'] ?? 'Usuario')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) (($staff_row['role_label'] ?? '') !== '' ? $staff_row['role_label'] : 'Sin rol definido')); ?></p>
                                </div>
                                <form
                                    hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=unassign_staff"
                                    hx-target="#client-staff-content"
                                    hx-select="#client-staff-content"
                                    hx-swap="outerHTML"
                                >
                                    <input type="hidden" name="assignment_id" value="<?php echo (int) ($staff_row['id'] ?? 0); ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Quitar</button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form
                    id="client-staff-form"
                    hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=assign_staff"
                    hx-target="#client-staff-content"
                    hx-select="#client-staff-content"
                    hx-swap="outerHTML"
                    class="hidden space-y-2"
                >
                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                    <select name="user_id" required onchange="this.form.requestSubmit()" data-core-select data-core-select-placeholder="Seleccionar usuario" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Seleccionar usuario</option>
                        <?php foreach ($all_users as $user_option): ?>
                            <option value="<?php echo (int) ($user_option['id'] ?? 0); ?>"><?php echo s((string) ($user_option['name'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="role_label" placeholder="Rol del usuario para este cliente" class="<?php echo ui_field_classes('text'); ?>">
                </form>
                </div>
        </section>

        <section class="hidden bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
                <div id="client-notes-content" class="space-y-4">
                <h3 class="font-display font-semibold text-primary uppercase tracking-tight text-lg">Notas</h3>
                <?php if (empty($client_notes)): ?>
                    <p class="label-mono text-[10px] text-secondary">Sin notas registradas.</p>
                <?php else: ?>
                    <div class="space-y-2 max-h-[320px] overflow-auto pr-1">
                        <?php foreach ($client_notes as $note_row): ?>
                            <?php
                            $noteAvatar = user_avatar_choice(
                                (string) ($note_row['avatar_style'] ?? ''),
                                (string) ($note_row['avatar_seed'] ?? ''),
                                (string) ($note_row['user_email'] ?? $note_row['user_name'] ?? 'system')
                            );
                            $noteAvatarUrl = user_avatar_url($noteAvatar['style'], $noteAvatar['seed'], 40);
                            ?>
                            <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40 space-y-2">
                                <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) ($note_row['note'] ?? '')); ?></p>
                                <?php if ((int) ($note_row['media_id'] ?? 0) > 0): ?>
                                    <p class="label-mono text-[9px] text-secondary">Archivo adjunto vinculado.</p>
                                <?php endif; ?>
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <img src="<?php echo s($noteAvatarUrl); ?>" alt="<?php echo s((string) (($note_row['user_name'] ?? '') !== '' ? $note_row['user_name'] : 'Sistema')); ?>" class="w-6 h-6 rounded-xs border border-secondary/20 bg-surface object-cover shrink-0">
                                        <p class="label-mono text-[9px] text-secondary truncate">
                                            <?php echo s((string) (($note_row['user_name'] ?? '') !== '' ? $note_row['user_name'] : 'Sistema')); ?>
                                            · <?php echo s((string) ($note_row['created_at'] ?? '')); ?>
                                        </p>
                                    </div>
                                    <form
                                        hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=delete_note"
                                        hx-target="#client-notes-content"
                                        hx-select="#client-notes-content"
                                        hx-swap="outerHTML"
                                    >
                                        <input type="hidden" name="note_id" value="<?php echo (int) ($note_row['id'] ?? 0); ?>">
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Eliminar</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form
                    id="client-note-form"
                    hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=add_note"
                    hx-target="#client-notes-content"
                    hx-select="#client-notes-content"
                    hx-swap="outerHTML"
                    class="hidden space-y-2"
                >
                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                    <textarea name="note" rows="4" required placeholder="Añadir nota privada de seguimiento..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                    <div class="flex justify-end">
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Guardar</button>
                    </div>
                </form>
                <template id="client-activity-slideover-template">
                    <div class="space-y-4">
                        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Notas comerciales</h4>
                            <?php if (empty($client_notes)): ?>
                                <p class="label-mono text-[10px] text-secondary">Sin notas registradas.</p>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <?php foreach (array_slice($client_notes, 0, 6) as $note_row): ?>
                                        <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                                            <p class="text-xs text-primary whitespace-pre-line"><?php echo s((string) ($note_row['note'] ?? '')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary mt-1">
                                                <?php echo s((string) (($note_row['user_name'] ?? '') !== '' ? $note_row['user_name'] : 'Sistema')); ?>
                                                · <?php echo s((string) ($note_row['created_at'] ?? '')); ?>
                                            </p>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Últimas interacciones</h4>
                            <?php if (empty($client_interactions)): ?>
                                <p class="label-mono text-[10px] text-secondary">Sin interacciones registradas.</p>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <?php foreach (array_slice($client_interactions, 0, 6) as $row): ?>
                                        <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                                            <div class="flex items-center gap-1 mb-1">
                                                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>"><?php echo s((string) ($row['interaction_type'] ?? 'general')); ?></span>
                                                <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo s((string) ($row['outcome'] ?? 'pendiente')); ?></span>
                                            </div>
                                            <p class="text-xs text-primary whitespace-pre-line"><?php echo s((string) ($row['summary'] ?? '')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($row['created_at'] ?? '')); ?></p>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Seguimientos pendientes</h4>
                            <?php if (empty($client_followups)): ?>
                                <p class="label-mono text-[10px] text-secondary">No hay seguimientos con fecha.</p>
                            <?php else: ?>
                                <ul class="space-y-2">
                                    <?php foreach (array_slice($client_followups, 0, 6) as $fu): ?>
                                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                                            <p class="text-xs text-primary"><?php echo s((string) ($fu['next_step'] ?? $fu['summary'] ?? 'Seguimiento')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($fu['next_step_at'] ?? '')); ?></p>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </section>
                        <div class="flex flex-wrap gap-2">
                            <button
                                hx-get="router.php?view=notas&modo=lista&client_id=<?php echo (int) $client_id; ?>&crear=1"
                                hx-target="#main-content"
                                class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                            >Nueva nota</button>
                            <button
                                hx-get="router.php?view=notas&modo=lista&client_id=<?php echo (int) $client_id; ?>"
                                hx-target="#main-content"
                                class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                            >Ver notas</button>
                        </div>
                    </div>
                </template>
                <script>
                (() => {
                    const activityBtn = document.getElementById('client-open-activity-slideover');
                    const openMediaBtn = document.getElementById('client-open-media');
                    const sidebarMediaBtn = document.getElementById('client-sidebar-media');
                    const tagsForm = document.getElementById('client-tags-form');
                    const staffForm = document.getElementById('client-staff-form');
                    const clientId = <?php echo (int) $client_id; ?>;
                    const clientName = <?php echo json_encode((string) ($client['name'] ?? 'Cliente'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                    openMediaBtn?.addEventListener('click', () => {
                        if (typeof window.coreOpenMediaPicker === 'function') {
                            window.coreOpenMediaPicker({
                                entityType: 'client',
                                entityId: <?php echo (int) $client_id; ?>,
                                contextTitle: 'Cliente #<?php echo (int) $client_id; ?>',
                                targetInputId: '',
                                targetLabelId: ''
                            });
                            return;
                        }
                        window.crmNotify ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error') : null;
                    });
                    sidebarMediaBtn?.addEventListener('click', () => openMediaBtn?.click());
                    const loadQuickActivityHtml = async () => {
                        const rsp = await fetch('router.php?view=clientes&action=activity_quick&client_id=' + encodeURIComponent(String(clientId)), {
                            method: 'GET',
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        const html = await rsp.text();
                        if (!rsp.ok) {
                            throw new Error('No se pudo cargar la actividad rápida.');
                        }
                        return html;
                    };
                    const openQuickActivity = async (button) => {
                        if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
                        const btn = button instanceof HTMLButtonElement ? button : null;
                        if (btn && btn.disabled) return;
                        const prev = btn ? btn.innerHTML : '';
                        if (btn) {
                            btn.disabled = true;
                            btn.textContent = 'Cargando...';
                        }
                        window.CorePines.openSlideover({
                            title: 'Actividad rápida · ' + String(clientName || 'Cliente'),
                            html: '<div class="p-3 label-mono text-[10px] text-secondary">Cargando actividad...</div>'
                        });
                        const slideoverRoot = document.getElementById('core-pines-slideover-root');
                        if (slideoverRoot instanceof HTMLElement) {
                            slideoverRoot.dataset.clientActivityOpen = '1';
                            slideoverRoot.dataset.clientActivityId = String(clientId);
                        }
                        try {
                            const html = await loadQuickActivityHtml();
                            const bodyNode = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                            if (bodyNode instanceof HTMLElement) {
                                bodyNode.innerHTML = html;
                                if (window.htmx && typeof window.htmx.process === 'function') {
                                    window.htmx.process(bodyNode);
                                }
                            }
                        } catch (error) {
                            const bodyNode = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                            if (bodyNode instanceof HTMLElement) {
                                bodyNode.innerHTML = '<div class="rounded-md border border-red-500/30 bg-red-500/10 p-3"><p class="label-mono text-[10px] text-red-700">No se pudo cargar la actividad rápida.</p></div>';
                            }
                        } finally {
                            if (btn) {
                                btn.innerHTML = prev;
                                btn.disabled = false;
                            }
                        }
                    };
                    const refreshQuickActivityIfOpen = async () => {
                        const slideoverRoot = document.getElementById('core-pines-slideover-root');
                        if (!(slideoverRoot instanceof HTMLElement)) return;
                        if (slideoverRoot.classList.contains('hidden')) return;
                        if (slideoverRoot.dataset.clientActivityOpen !== '1') return;
                        if (slideoverRoot.dataset.clientActivityId !== String(clientId)) return;
                        try {
                            const html = await loadQuickActivityHtml();
                            const bodyNode = slideoverRoot.querySelector('[data-core-pines-slideover-body="1"]');
                            if (bodyNode instanceof HTMLElement) {
                                bodyNode.innerHTML = html;
                                if (window.htmx && typeof window.htmx.process === 'function') {
                                    window.htmx.process(bodyNode);
                                }
                            }
                        } catch (_) {}
                    };
                    window.crmOpenClientActivityQuick = function (node) {
                        const btn = node instanceof HTMLButtonElement ? node : activityBtn;
                        void openQuickActivity(btn || activityBtn);
                    };
                    activityBtn?.addEventListener('click', () => { void openQuickActivity(activityBtn); });
                    if (!window.__clientQuickActivityRefreshBound) {
                        window.__clientQuickActivityRefreshBound = true;
                        document.body?.addEventListener('htmx:afterRequest', (event) => {
                            const detail = event?.detail || {};
                            const xhr = detail.xhr || null;
                            const ok = detail.successful !== false && xhr && xhr.status >= 200 && xhr.status < 300;
                            if (!ok) return;
                            const requestConfig = detail.requestConfig || {};
                            const path = String(requestConfig.path || '');
                            if (path.indexOf('view=clientes') === -1) return;
                            const hotActions = [
                                'action=add_note',
                                'action=delete_note',
                                'action=add_interaction',
                                'action=delete_interaction',
                                'action=interaction_to_task',
                                'action=complete_interaction_followup',
                                'action=postpone_interaction'
                            ];
                            const shouldRefresh = hotActions.some((token) => path.indexOf(token) !== -1);
                            if (!shouldRefresh) return;
                            void refreshQuickActivityIfOpen();
                        });
                    }
                    if (tagsForm instanceof HTMLFormElement) {
                        const tagsToast = document.getElementById('client-tags-toast');
                        const showTagsToast = (message, isError = false) => {
                            if (!(tagsToast instanceof HTMLElement)) return;
                            tagsToast.textContent = message;
                            tagsToast.classList.remove('hidden', 'border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700', 'border-red-500/30', 'bg-red-500/10', 'text-red-700');
                            if (isError) {
                                tagsToast.classList.add('border-red-500/30', 'bg-red-500/10', 'text-red-700');
                            } else {
                                tagsToast.classList.add('border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700');
                            }
                            window.setTimeout(() => tagsToast.classList.add('hidden'), 1800);
                        };

                        if (!window.__clientTagsToastBound) {
                            window.__clientTagsToastBound = true;
                            document.body?.addEventListener('htmx:responseError', (event) => {
                                const elt = event?.detail?.elt;
                                if (!(elt instanceof Element)) return;
                                if (!elt.closest('#client-tags-form') && !elt.closest('#client-tags-list')) return;
                                showTagsToast('No se pudo actualizar la etiqueta.', true);
                            });
                        }

                        tagsForm.addEventListener('htmx:afterRequest', (event) => {
                            const ok = !!event?.detail?.successful;
                            showTagsToast(ok ? 'Etiqueta aplicada.' : 'No se pudo actualizar la etiqueta.', !ok);
                        });

                        const tagIdInput = document.getElementById('client-tag-id');
                        const tagInput = document.getElementById('client-new-tag-name');
                        const tagColorInput = document.getElementById('client-new-tag-color');
                        const knownTags = <?php
                            $clientKnownTags = [];
                            foreach ($all_available_tags as $tagOptionRow) {
                                $name = trim((string) ($tagOptionRow['name'] ?? ''));
                                $id = (int) ($tagOptionRow['id'] ?? 0);
                                if ($name === '' || $id <= 0) {
                                    continue;
                                }
                                $clientKnownTags[] = [
                                    'id' => $id,
                                    'name' => $name,
                                    'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($tagOptionRow['color'] ?? '')) ? (string) $tagOptionRow['color'] : '#3B82F6',
                                ];
                            }
                            echo json_encode($clientKnownTags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        ?>;
                        const normalize = (value) => String(value || '').trim().toLowerCase();
                        const resolveKnownTag = (value) => {
                            const q = normalize(value);
                            if (q === '') return null;
                            return knownTags.find((row) => normalize(row.name) === q) || null;
                        };
                        const prepareAndSubmitTag = () => {
                            if (!(tagInput instanceof HTMLInputElement) || !(tagIdInput instanceof HTMLInputElement)) return;
                            const raw = String(tagInput.value || '').trim();
                            if (raw === '') return;
                            const match = resolveKnownTag(raw);
                            if (match) {
                                tagIdInput.value = String(match.id || 0);
                                tagInput.value = '';
                                if (tagColorInput instanceof HTMLInputElement) {
                                    tagColorInput.value = String(match.color || '#3B82F6');
                                }
                            } else {
                                tagIdInput.value = '0';
                                if (tagColorInput instanceof HTMLInputElement && String(tagColorInput.value || '').trim() === '') {
                                    tagColorInput.value = '#3B82F6';
                                }
                            }
                            tagsForm.requestSubmit();
                        };
                        if (tagInput instanceof HTMLInputElement) {
                            tagInput.addEventListener('keydown', (event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    prepareAndSubmitTag();
                                }
                            });
                            tagInput.addEventListener('blur', () => {
                                if (tagInput.value.trim() !== '') prepareAndSubmitTag();
                            });
                        }
                    }

                    if (staffForm instanceof HTMLFormElement) {
                        const userSelect = staffForm.querySelector('select[name="user_id"]');
                        const roleInput = staffForm.querySelector('input[name="role_label"]');
                        const submitIfUser = () => {
                            if (userSelect instanceof HTMLSelectElement && String(userSelect.value || '').trim() !== '') {
                                staffForm.requestSubmit();
                            }
                        };
                        if (userSelect instanceof HTMLSelectElement) {
                            userSelect.addEventListener('change', submitIfUser);
                        }
                        if (roleInput instanceof HTMLInputElement) {
                            roleInput.addEventListener('blur', submitIfUser);
                            roleInput.addEventListener('keydown', (event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    submitIfUser();
                                }
                            });
                        }
                    }
                })();
                </script>
                </div>
        </section>

        <section data-client-profile-support="interactions" class="hidden bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div id="client-interactions-content" data-auto-animate="1" class="space-y-4">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Registro de Interacciones</h3>
            <?php if (isset($client_action_result) && is_array($client_action_result) && (($client_action_result['result_type'] ?? '') === 'interaction_to_task')): ?>
                <?php if (($client_action_result['ok'] ?? false) === true): ?>
                    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
                        <p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($client_action_result['message'] ?? 'Interacción convertida en tarea.')); ?></p>
                    </div>
                <?php else: ?>
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
                        <p class="label-mono text-[10px] text-red-700"><?php echo s((string) ($client_action_result['error'] ?? 'No se pudo convertir la interacción en tarea.')); ?></p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-5 gap-2" id="client-interactions-filters">
                <select data-filter="type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Tipo: todos</option>
                    <option value="llamada">Llamada</option>
                    <option value="email">Email</option>
                    <option value="reunion">Reunión</option>
                    <option value="visita">Visita</option>
                    <option value="chat">Chat</option>
                    <option value="otro">Otro</option>
                </select>
                <select data-filter="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Resultado: todos</option>
                    <option value="contactado">Contactado</option>
                    <option value="sin_respuesta">Sin respuesta</option>
                    <option value="positivo">Positivo</option>
                    <option value="neutral">Neutral</option>
                    <option value="negativo">Negativo</option>
                    <option value="pendiente">Pendiente</option>
                </select>
                <input data-filter="search" type="text" placeholder="Buscar en resumen..." class="<?php echo ui_field_classes('text'); ?>">
                <input data-filter="from" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                <input data-filter="to" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                <input type="checkbox" data-filter="pending" class="<?php echo ui_field_classes('choice'); ?>">
                Solo pendientes
            </label>
            <?php if (empty($client_interactions)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin interacciones registradas.</p>
            <?php else: ?>
                <div class="space-y-2 max-h-[340px] overflow-auto pr-1" id="client-interactions-list">
                    <?php foreach ($client_interactions as $row): ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40 space-y-2" data-interaction-item="1" data-type="<?php echo s((string) ($row['interaction_type'] ?? '')); ?>" data-outcome="<?php echo s((string) ($row['outcome'] ?? '')); ?>" data-search="<?php echo s(mb_strtolower((string) (($row['summary'] ?? '') . ' ' . ($row['next_step'] ?? '')), 'UTF-8')); ?>" data-date="<?php echo s(substr((string) ($row['created_at'] ?? ''), 0, 10)); ?>" data-pending="<?php echo ((string) ($row['outcome'] ?? '') === 'pendiente' || trim((string) ($row['next_step'] ?? '')) !== '') ? '1' : '0'; ?>">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>"><?php echo s((string) ($row['interaction_type'] ?? 'general')); ?></span>
                                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo s((string) ($row['outcome'] ?? 'pendiente')); ?></span>
                                </div>
                                <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=delete_interaction" hx-target="#client-interactions-content" hx-select="#client-interactions-content" hx-swap="outerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Eliminar</button>
                                </form>
                            </div>
                            <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) ($row['summary'] ?? '')); ?></p>
                            <?php if (trim((string) ($row['next_step'] ?? '')) !== ''): ?>
                                <p class="label-mono text-[9px] text-secondary">Siguiente paso: <?php echo s((string) ($row['next_step'] ?? '')); ?></p>
                            <?php endif; ?>
                            <p class="label-mono text-[9px] text-secondary">
                                <?php echo s((string) (($row['user_name'] ?? '') !== '' ? $row['user_name'] : 'Sistema')); ?>
                                · <?php echo s((string) ($row['created_at'] ?? '')); ?>
                                <?php if (!empty($row['next_step_at'])): ?>
                                    · Próxima fecha: <?php echo s((string) $row['next_step_at']); ?>
                                <?php endif; ?>
                            </p>
                            <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=interaction_to_task" hx-target="#client-interactions-content" hx-select="#client-interactions-content" hx-swap="outerHTML">
                                <input type="hidden" name="interaction_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                <button type="submit" class="px-3 py-1 rounded-md border border-tertiary/30 text-tertiary label-mono text-[9px] hover:bg-tertiary/10 transition-all">Convertir en tarea</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=add_interaction" hx-target="#client-interactions-content" hx-select="#client-interactions-content" hx-swap="outerHTML" class="hidden grid-cols-1 md:grid-cols-2 gap-3">
                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Tipo</label>
                    <select name="interaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="llamada">Llamada</option>
                        <option value="email">Email</option>
                        <option value="reunion">Reunión</option>
                        <option value="visita">Visita</option>
                        <option value="chat">Chat</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Resultado</label>
                    <select name="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="contactado">Contactado</option>
                        <option value="sin_respuesta">Sin respuesta</option>
                        <option value="positivo">Positivo</option>
                        <option value="neutral">Neutral</option>
                        <option value="negativo">Negativo</option>
                        <option value="pendiente">Pendiente</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <div class="mb-1 flex crm-mobile-row items-center justify-between gap-2">
                        <label class="label-mono text-[10px] text-secondary block">Resumen</label>
                    </div>
                    <textarea name="summary" rows="3" required placeholder="Detalle de la conversación..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Siguiente paso</label>
                    <input type="text" name="next_step" placeholder="Ej: enviar propuesta, llamar de nuevo..." class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Fecha siguiente paso (opcional)</label>
                    <input type="text" name="next_step_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Próximo paso" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Origen</label>
                    <select name="source" data-core-select data-core-select-search="false" data-core-select-placeholder="Origen" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="manual">Manual</option>
                        <option value="ai">IA</option>
                        <option value="sistema">Sistema</option>
                    </select>
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar interacción</button>
                </div>
            </form>
            <script>
            (() => {
                const root = document.getElementById('client-interactions-filters');
                const list = document.getElementById('client-interactions-list');
                if (!root || !list) return;
                const typeEl = root.querySelector('[data-filter="type"]');
                const outcomeEl = root.querySelector('[data-filter="outcome"]');
                const searchEl = root.querySelector('[data-filter="search"]');
                const fromEl = root.querySelector('[data-filter="from"]');
                const toEl = root.querySelector('[data-filter="to"]');
                const pendingEl = root.querySelector('[data-filter="pending"]');
                const items = Array.from(list.querySelectorAll('[data-interaction-item="1"]'));
                const apply = () => {
                    const t = String(typeEl?.value || '').trim().toLowerCase();
                    const o = String(outcomeEl?.value || '').trim().toLowerCase();
                    const q = String(searchEl?.value || '').trim().toLowerCase();
                    const from = String(fromEl?.value || '').trim();
                    const to = String(toEl?.value || '').trim();
                    const onlyPending = !!pendingEl?.checked;
                    items.forEach((it) => {
                        const itType = String(it.getAttribute('data-type') || '').toLowerCase();
                        const itOutcome = String(it.getAttribute('data-outcome') || '').toLowerCase();
                        const itSearch = String(it.getAttribute('data-search') || '').toLowerCase();
                        const itDate = String(it.getAttribute('data-date') || '').trim();
                        const itPending = String(it.getAttribute('data-pending') || '0') === '1';
                        const matchDateFrom = from === '' || (itDate !== '' && itDate >= from);
                        const matchDateTo = to === '' || (itDate !== '' && itDate <= to);
                        const matchPending = !onlyPending || itPending;
                        const visible = (t === '' || itType === t) && (o === '' || itOutcome === o) && (q === '' || itSearch.includes(q)) && matchDateFrom && matchDateTo && matchPending;
                        it.classList.toggle('hidden', !visible);
                    });
                };
                [typeEl, outcomeEl, searchEl, fromEl, toEl, pendingEl].forEach((el) => {
                    if (!el) return;
                    el.addEventListener('input', apply);
                    el.addEventListener('change', apply);
                });
                if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
                    window.requestAnimationFrame(() => window.CoreSelect.mount(root));
                }
                apply();
            })();
            </script>
            </div>
        </section>

        <div data-dashboard-layout-group="panel">
        <section data-layout-item="followups" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('followups'); ?>>
            <div id="client-followups-content" class="space-y-3">
            <div class="nxg-widget__head"><p class="nxg-widget__title">Próximos seguimientos</p></div>
            <?php if (empty($client_followups)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay seguimientos con fecha.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($client_followups as $fu): ?>
                        <?php
                        $ts = strtotime((string) ($fu['next_step_at'] ?? ''));
                        $now = time();
                        $dayDiff = $ts !== false ? floor(($ts - $now) / 86400) : 9999;
                        $chipClass = ui_badge_classes('info', 'soft', 'sm');
                        $chipLabel = 'Próximo';
                        if ($ts !== false && $ts < $now) {
                            $chipClass = ui_badge_classes('danger', 'soft', 'sm');
                            $chipLabel = 'Vencido';
                        } elseif ($dayDiff === 0.0) {
                            $chipClass = ui_badge_classes('warning', 'soft', 'sm');
                            $chipLabel = 'Hoy';
                        }
                        ?>
                        <article class="p-2 rounded-md border border-secondary/15 bg-surface/70 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="<?php echo s($chipClass); ?>"><?php echo s($chipLabel); ?></span>
                                <span class="label-mono text-[9px] text-secondary"><?php echo s((string) ($fu['next_step_at'] ?? '')); ?></span>
                            </div>
                            <p class="text-xs text-primary"><?php echo s((string) ($fu['next_step'] ?? $fu['summary'] ?? 'Seguimiento')); ?></p>
                            <div class="flex flex-wrap gap-1">
                                <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=complete_interaction_followup" hx-target="#client-followups-content" hx-select="#client-followups-content" hx-swap="outerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                    <button type="submit" class="px-2 py-1 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[9px] hover:bg-emerald-500/10">Hecho</button>
                                </form>
                                <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=postpone_interaction" hx-target="#client-followups-content" hx-select="#client-followups-content" hx-swap="outerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                    <input type="hidden" name="days" value="1">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">+1d</button>
                                </form>
                                <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=postpone_interaction" hx-target="#client-followups-content" hx-select="#client-followups-content" hx-swap="outerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                    <input type="hidden" name="days" value="3">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">+3d</button>
                                </form>
                            </div>
                            <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=interaction_to_task" hx-target="#client-followups-content" hx-select="#client-followups-content" hx-swap="outerHTML">
                                <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                                <button type="submit" class="px-2 py-1 rounded-md border border-tertiary/30 text-tertiary label-mono text-[9px] hover:bg-tertiary/10 transition-all">Pasar a tarea</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            </div>
        </section>

        <section data-layout-item="conversions" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('conversions'); ?>>
            <div class="nxg-widget__head">
                <p class="nxg-widget__title">Hitos de conversión (Prospectos)</p>
                <p class="nxg-widget__meta">Últimos 10</p>
            </div>
            <?php if (empty($prospect_conversions)): ?>
                <p class="label-mono text-[10px] text-secondary">Este cliente no tiene conversiones de prospecto registradas.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                    <?php foreach ($prospect_conversions as $conv): ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($conv['name'] ?? 'Prospecto')); ?></p>
                            <p class="label-mono text-[9px] text-secondary mb-1">Origen: <?php echo s((string) (($conv['source'] ?? '') !== '' ? $conv['source'] : 'No especificado')); ?></p>
                            <span class="<?php echo ui_badge_classes('violet', 'soft', 'sm'); ?>">Convertido: <?php echo s((string) (($conv['converted_at'] ?? '') !== '' ? $conv['converted_at'] : 'Sin fecha')); ?></span>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        </div>

        <div data-dashboard-layout-group="external">
        <?php foreach ($layoutWidgetMounts as $layoutMountWidgetId => $layoutMountWidget): ?>
            <?php
            $module_mount = $layoutMountWidget;
            $module_mount_point = 'layout.widgets';
            $module_mount_client = $client;
            $module_mount_client_id = $client_id;
            $module_mount_target = '#main-content';
            $module_mount_swap = 'innerHTML';
            $module_mount_path = (string) ($layoutMountWidget['path'] ?? '');
            if ($module_mount_path === '' || !is_file($module_mount_path)) {
                continue;
            }
            ?>
            <div
                data-layout-item="<?php echo s($layoutMountWidgetId); ?>"
                data-ds-surface="card" data-ds-widget-kind="module"
                data-ds-layout-profile="external"
                class="min-w-0"<?php echo $layoutIsHidden($layoutMountWidgetId); ?>
            >
                <?php include $module_mount_path; ?>
            </div>
        <?php endforeach; ?>
        </div>
        </div>
        </div>
        <script data-fragment-script="client-profile-selection-v1">
        (() => {
            const id = 'client-profile-layout';
            const mount = () => window.CoreDashboardGrid.mountSelection({
                containerId: id,
                scope: 'entity_profile',
                scopeEntityId: 0,
                layoutVersion: 1,
                allowReplace: true,
                labels: <?php echo json_encode($layoutItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                defaultVisibleIds: <?php echo json_encode($layoutActiveIds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            });
            if (!document.getElementById(id)) return;
            window.CRMAssetLoader
                ? window.CRMAssetLoader.load('dashboardGrid').then(mount).catch((error) => {
                    console.error('[Cliente profile grid]', error);
                })
                : mount();
        })();
        </script>
        <aside id="client-context-rail" aria-label="Datos adicionales del cliente">
            <button type="button" id="client-context-rail-toggle" aria-expanded="false" aria-controls="client-context-rail-content">Datos adicionales</button>
            <div id="client-context-rail-content">
                <div class="flex items-center justify-between gap-2 border-b border-secondary/10 px-4 py-3">
                    <div><p class="label-mono text-[9px] text-tertiary">Contexto CRM</p><h3 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Datos adicionales</h3></div>
                    <button type="button" id="client-context-rail-refresh" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Actualizar</button>
                </div>
                <div id="client-context-rail-body" class="p-3"><p class="label-mono text-[10px] text-secondary">Abre el panel para consultar información relacionada.</p></div>
            </div>
        </aside>
        <script data-fragment-script="client-context-rail">
        (() => {
            const shell = document.getElementById('client-profile-shell');
            const rail = document.getElementById('client-context-rail');
            const toggle = document.getElementById('client-context-rail-toggle');
            const refresh = document.getElementById('client-context-rail-refresh');
            const body = document.getElementById('client-context-rail-body');
            if (!(shell instanceof HTMLElement) || !(rail instanceof HTMLElement) || !(toggle instanceof HTMLButtonElement) || !(body instanceof HTMLElement) || rail.dataset.bound === '1') return;
            rail.dataset.bound = '1';
            const load = async (force = false) => {
                if (!force && rail.dataset.loaded === '1') return;
                body.innerHTML = '<p class="label-mono text-[10px] text-secondary">Cargando contexto…</p>';
                try {
                    const response = await fetch('router.php?view=clientes&action=activity_quick&client_id=<?php echo (int) $client_id; ?>', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!response.ok) throw new Error('No se pudo cargar el contexto.');
                    body.innerHTML = await response.text();
                    rail.dataset.loaded = '1';
                    if (window.htmx && typeof window.htmx.process === 'function') window.htmx.process(body);
                } catch (_) {
                    body.innerHTML = '<div class="rounded-md border border-red-500/30 bg-red-500/10 p-3"><p class="label-mono text-[10px] text-red-700">No se pudo cargar el contexto.</p></div>';
                }
            };
            const resizeCharts = () => {
                [0, 90, 190, 320].forEach((delay) => window.setTimeout(() => {
                    if (window.CRMECharts && typeof window.CRMECharts.resizeAll === 'function') {
                        window.CRMECharts.resizeAll();
                    }
                }, delay));
            };
            toggle.addEventListener('click', () => {
                const open = !shell.classList.contains('is-context-open');
                shell.classList.toggle('is-context-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                resizeCharts();
                if (open) void load();
            });
            shell.addEventListener('transitionend', (event) => {
                if (event.propertyName === 'grid-template-columns') resizeCharts();
            });
            refresh?.addEventListener('click', () => void load(true));
            document.body?.addEventListener('htmx:afterRequest', (event) => {
                if (!shell.classList.contains('is-context-open')) return;
                const path = String(event?.detail?.requestConfig?.path || '');
                if (path.includes('view=clientes') && /(add_interaction|add_note|assign_tag|remove_tag|assign_staff|unassign_staff)/.test(path)) void load(true);
            });
        })();
        </script>
        </div>

        <?php elseif ($detalle_tab === 'tareas'): ?>
            <?php
            $profile_pagination_page = $profile_page;
            $profile_pagination_pages = max(1, (int) ceil(max(1, (int) ($task_summary['total'] ?? 0)) / $profile_page_size));
            $profile_pagination_total = (int) ($task_summary['total'] ?? 0);
            $profile_pagination_items = count($tasks);
            $profile_pagination_per_page = $profile_page_size;
            $profile_pagination_label = 'tareas';
            $profile_pagination_base_url = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=tareas&month=' . urlencode($detalle_month_input);
            $profile_pagination_target = '#client-tab-tareas-content';
            $profile_pagination_select = '#client-tab-tareas-content';
            $profile_pagination_swap = 'outerHTML';
            ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                <div id="client-tab-tareas-content">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Tareas Vinculadas</h3>
                    <span class="label-mono text-[10px] text-secondary">Total: <?php echo (int) ($task_summary['total'] ?? 0); ?></span>
                </div>
                <div class="flex flex-wrap gap-2 mb-4">
                    <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Pendientes: <?php echo (int) ($task_summary['pendientes'] ?? 0); ?></span>
                    <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Completadas: <?php echo (int) ($task_summary['completadas'] ?? 0); ?></span>
                </div>
                <?php if (empty($tasks)): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay tareas vinculadas a este cliente.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($tasks as $task): ?>
                            <?php
                            $task_status = strtolower((string) ($task['status'] ?? 'pendiente'));
                            $task_is_done = in_array($task_status, ['completada', 'realizada'], true);
                            $task_due_at = trim((string) ($task['due_at'] ?? ''));
                            $task_due_ts = $task_due_at !== '' ? strtotime($task_due_at) : false;
                            $task_is_overdue = !$task_is_done && $task_due_ts !== false && $task_due_ts < strtotime('today');
                            $task_is_today = !$task_is_done && $task_due_ts !== false && date('Y-m-d', $task_due_ts) === date('Y-m-d');
                            $task_color = profile_collection_color('task', $task_is_today ? 'hoy' : $task_status, $task_is_overdue);
                            $status_class = $task_is_done
                                ? ui_badge_classes('success', 'soft', 'sm')
                                : ($task_is_overdue
                                    ? ui_badge_classes('danger', 'soft', 'sm')
                                    : ($task_is_today
                                        ? ui_badge_classes('warning', 'soft', 'sm')
                                        : ui_badge_classes('info', 'soft', 'sm')));
                            ?>
                            <article class="profile-collection-card rounded-md border p-3 pl-5" style="--profile-collection-color:<?php echo s($task_color); ?>">
                                <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                                    <div class="flex min-w-0 items-start gap-3">
                                    <form hx-post="router.php?view=clientes&action=toggle_task_status&client_id=<?php echo (int) $client_id; ?>&detalle=1&detalle_month=<?php echo urlencode($detalle_month_input); ?>&tab=tareas&profile_page=<?php echo (int) $profile_page; ?>" hx-target="#client-tab-tareas-content" hx-select="#client-tab-tareas-content" hx-swap="outerHTML" class="inline-flex items-center">
                                        <input type="hidden" name="id" value="<?php echo (int) ($task['id'] ?? 0); ?>">
                                        <input type="hidden" name="checked" value="0">
                                        <input
                                            type="checkbox"
                                            name="checked"
                                            value="1"
                                            class="<?php echo ui_field_classes('choice'); ?>"
                                            <?php echo $task_is_done ? 'checked' : ''; ?>
                                            onchange="this.form.requestSubmit()"
                                            title="Marcar completada"
                                        >
                                    </form>
                                    <div class="min-w-0">
                                        <p class="profile-collection-title text-sm font-semibold <?php echo $task_is_done ? 'text-secondary line-through' : ''; ?>"><?php echo s((string) ($task['title'] ?? '')); ?></p>
                                        <p class="label-mono text-[9px] <?php echo $task_is_done ? 'text-secondary line-through' : 'text-secondary'; ?>">Vence: <?php echo s($task_due_at !== '' ? $task_due_at : 'Sin fecha'); ?></p>
                                    </div>
                                    </div>
                                    <div class="flex shrink-0 flex-wrap items-center gap-2 md:justify-end">
                                        <span class="<?php echo $status_class; ?>"><?php echo s((string) ($task['status'] ?? 'pendiente')); ?></span>
                                        <span class="rounded-md px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Prioridad: <?php echo s((string) ($task['priority'] ?? 'media')); ?></span>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php include __DIR__ . '/../profile_pagination.php'; ?>
                <?php unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url, $profile_pagination_target, $profile_pagination_select, $profile_pagination_swap); ?>
                </div>
            </section>
        <?php elseif ($detalle_tab === 'notas'): ?>
            <?php
            $profile_activity_as_tab = true;
            $profile_activity_mode = 'notes';
            $profile_activity_entity_type = 'client';
            $profile_activity_entity_id = (int) $client_id;
            $profile_activity_entity_name = (string) ($client['name'] ?? 'Cliente');
            $profile_activity_notes = $client_profile_activity_notes;
            $profile_activity_interactions = [];
            $profile_activity_items = $profileActivityService->buildTimeline($client_profile_activity_notes, [], 25);
            $profile_activity_page = $profile_page;
            $profile_activity_page_size = $profile_page_size;
            $profile_activity_notes_total = $client_profile_activity_notes_total;
            $profile_activity_interactions_total = 0;
            $profile_activity_pagination_url = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=notas&month=' . urlencode($detalle_month_input);
            $profile_activity_note_url = 'router.php?view=notas&modo=lista&client_id=' . (int) $client_id . '&crear=1';
            $profile_activity_interaction_target = '';
            include __DIR__ . '/../profile_activity_hub.php';
            unset($profile_activity_as_tab, $profile_activity_mode, $profile_activity_page, $profile_activity_page_size, $profile_activity_notes_total, $profile_activity_interactions_total, $profile_activity_pagination_url);
            ?>
        <?php elseif ($detalle_tab === 'interacciones'): ?>
            <?php
            $profile_activity_as_tab = true;
            $profile_activity_mode = 'interactions';
            $profile_activity_entity_type = 'client';
            $profile_activity_entity_id = (int) $client_id;
            $profile_activity_entity_name = (string) ($client['name'] ?? 'Cliente');
            $profile_activity_notes = [];
            $profile_activity_interactions = $client_profile_activity_interactions;
            $profile_activity_items = $profileActivityService->buildTimeline([], $client_profile_activity_interactions, 25);
            $profile_activity_page = $profile_page;
            $profile_activity_page_size = $profile_page_size;
            $profile_activity_notes_total = 0;
            $profile_activity_interactions_total = $client_profile_activity_interactions_total;
            $profile_activity_pagination_url = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=interacciones&month=' . urlencode($detalle_month_input);
            $profile_activity_note_url = 'router.php?view=notas&modo=lista&client_id=' . (int) $client_id . '&crear=1';
            $profile_activity_interaction_target = 'client-open-interaction-modal';
            include __DIR__ . '/../profile_activity_hub.php';
            unset($profile_activity_as_tab, $profile_activity_mode, $profile_activity_page, $profile_activity_page_size, $profile_activity_notes_total, $profile_activity_interactions_total, $profile_activity_pagination_url);
            ?>
        <?php elseif ($detalle_tab === 'campanas_email'): ?>
            <?php $campaign_pages = max(1, (int) ceil(max(1, $client_email_campaigns_total) / $profile_page_size)); ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Campañas Incluyentes</h3>
                    <span class="label-mono text-[10px] text-secondary">Coincidencia por filtros</span>
                </div>
                <p class="label-mono text-[9px] text-secondary mb-4">Estas campañas se muestran porque sus filtros de provincia/ciudad coinciden con este cliente. No implica confirmación de envío individual.</p>
                <?php if (empty($client_email_campaigns)): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay campañas que incluyan a este cliente por filtros actuales.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($client_email_campaigns as $campaign): ?>
                            <?php
                            $campaign_status = strtolower((string) ($campaign['status'] ?? 'draft'));
                            $campaign_status_class = ui_badge_classes('neutral', 'soft', 'sm');
                            if ($campaign_status === 'scheduled') {
                                $campaign_status_class = ui_badge_classes('info', 'soft', 'sm');
                            } elseif ($campaign_status === 'sent') {
                                $campaign_status_class = ui_badge_classes('success', 'soft', 'sm');
                            }
                            ?>
                            <?php $campaign_color = profile_collection_color('campaign', $campaign_status); ?>
                            <article class="profile-collection-card rounded-md border p-3 pl-5" style="--profile-collection-color:<?php echo s($campaign_color); ?>">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="profile-collection-title text-sm font-semibold"><?php echo s((string) ($campaign['subject'] ?? 'Campaña')); ?></p>
                                    <span class="profile-collection-badge <?php echo $campaign_status_class; ?>"><?php echo s((string) ($campaign['status'] ?? 'draft')); ?></span>
                                </div>
                                <p class="label-mono text-[9px] text-secondary mt-1">Programada: <?php echo s((string) (($campaign['scheduled_at'] ?? '') !== '' ? $campaign['scheduled_at'] : 'No programada')); ?></p>
                                <p class="label-mono text-[9px] text-secondary">Creada: <?php echo s((string) ($campaign['created_at'] ?? '')); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php
                    $profile_pagination_page = $profile_page;
                    $profile_pagination_pages = $campaign_pages;
                    $profile_pagination_total = $client_email_campaigns_total;
                    $profile_pagination_items = count($client_email_campaigns);
                    $profile_pagination_per_page = $profile_page_size;
                    $profile_pagination_label = 'campañas';
                    $profile_pagination_base_url = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=campanas_email&month=' . urlencode($detalle_month_input);
                    include __DIR__ . '/../profile_pagination.php';
                    unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url);
                    ?>
                <?php endif; ?>
            </section>
        <?php elseif ($detalle_tab === 'correos'): ?>
            <?php
            $mailThreadsPanelEntityType = 'client';
            $mailThreadsPanelEntityId = (int) $client_id;
            $mailThreadsPanelTitle = 'Correos del cliente';
            $mailThreadsPanelDescription = 'Hilos ya enlazados a este cliente dentro del dominio operativo de correo del CRM.';
            $mailThreadsPanelActionBase = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=correos&month=' . urlencode($detalle_month_input);
            $mailThreadsPanelLimit = 8;
            include __DIR__ . '/../entity_mail_threads_panel.php';
            ?>
        <?php elseif ($detalle_tab === 'documentos_comerciales' && $entityDocumentsHasAny): ?>
            <?php
            $entityDocumentsEntityType = 'client';
            $entityDocumentsEntityId = (int) $client_id;
            $entityDocumentsGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $entityDocumentsMailActionBase = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=documentos_comerciales&month=' . urlencode($detalle_month_input);
            include __DIR__ . '/../entity_documents_panel.php';
            ?>
        <?php elseif (isset($detalle_tab_mounts[$detalle_tab]) && !empty($detalle_tab_mounts[$detalle_tab])): ?>
            <section class="space-y-4">
                <?php foreach ($detalle_tab_mounts[$detalle_tab] as $mount): ?>
                    <?php
                    $module_mount = $mount;
                    $module_mount_point = 'client.profile.panels';
                    $module_mount_tab_id = $detalle_tab;
                    $module_mount_client = $client;
                    $module_mount_client_id = $client_id;
                    $module_mount_profile_pagination_url = 'router.php?view=clientes&modo=detalle&id=' . (int) $client_id . '&tab=' . urlencode($detalle_tab) . '&month=' . urlencode($detalle_month_input);
                    $module_mount_target = '#main-content';
                    $module_mount_swap = 'innerHTML';
                    $module_mount_path = (string) ($mount['path'] ?? '');
                    if ($module_mount_path === '' || !is_file($module_mount_path)) {
                        continue;
                    }
                    include $module_mount_path;
                    ?>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-8">
                <div class="max-w-2xl">
                    <p class="label-mono text-secondary mb-2"><?php echo s($detalle_tabs[$detalle_tab] ?? 'Módulo'); ?></p>
                    <h3 class="text-2xl font-display font-bold tracking-tight text-primary uppercase mb-3">Sección en construcción</h3>
                    <p class="text-sm text-secondary">Esta pestaña del 360 ya está preparada en navegación y estilo. En el siguiente paso conectamos sus datos operativos reales (<?php echo s($detalle_tabs[$detalle_tab] ?? 'módulo'); ?>).</p>
                </div>
            </section>
        <?php endif; ?>
        <dialog id="client-interaction-modal" class="w-[min(34rem,calc(100vw-2rem))] rounded-lg border border-secondary/20 bg-surface p-0 text-primary shadow-2xl backdrop:bg-black/45">
            <div class="border-b border-secondary/10 bg-tertiary/5 px-5 py-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[9px] text-tertiary">Nueva actividad</p>
                    <h3 class="font-display font-bold uppercase tracking-tight">Registrar interacción</h3>
                </div>
                <button type="button" data-client-interaction-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cerrar</button>
            </div>
            <?php
            $clientInteractionModalTab = in_array($detalle_tab, ['vista_general', 'interacciones'], true) ? $detalle_tab : 'vista_general';
            $clientInteractionModalTarget = $clientInteractionModalTab === 'interacciones' ? '#main-content' : '#client-interactions-content';
            ?>
            <form id="client-interaction-modal-form" hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=<?php echo urlencode($clientInteractionModalTab); ?>&month=<?php echo urlencode($detalle_month_input); ?>&action=add_interaction" hx-target="<?php echo s($clientInteractionModalTarget); ?>" <?php echo $clientInteractionModalTab === 'interacciones' ? '' : 'hx-select="#client-interactions-content" hx-swap="outerHTML"'; ?> class="space-y-4 p-5">
                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="label-mono text-[9px] text-secondary">Tipo</span><select name="interaction_type" class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="llamada">Llamada</option><option value="email">Email</option><option value="reunion">Reunión</option><option value="visita">Visita</option><option value="chat">Chat</option><option value="otro">Otro</option></select></label>
                    <label class="block"><span class="label-mono text-[9px] text-secondary">Resultado</span><select name="outcome" class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="contactado">Contactado</option><option value="sin_respuesta">Sin respuesta</option><option value="positivo">Positivo</option><option value="neutral">Neutral</option><option value="negativo">Negativo</option><option value="pendiente">Pendiente</option></select></label>
                </div>
                <label class="block"><span class="label-mono text-[9px] text-secondary">Resumen</span><textarea name="summary" rows="4" required autofocus placeholder="Qué ha ocurrido y qué se ha acordado…" class="mt-1 <?php echo ui_field_classes('textarea'); ?>"></textarea></label>
                <label class="block"><span class="label-mono text-[9px] text-secondary">Siguiente paso <span class="normal-case">(opcional)</span></span><input type="text" name="next_step" placeholder="Ej.: enviar propuesta" class="mt-1 <?php echo ui_field_classes('text'); ?>"></label>
                <input type="hidden" name="source" value="manual">
                <div class="flex justify-end gap-2 pt-1"><button type="button" data-client-interaction-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cancelar</button><button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar interacción</button></div>
            </form>
        </dialog>
        <dialog id="client-tags-modal" class="w-[min(28rem,calc(100vw-2rem))] rounded-lg border border-secondary/20 bg-surface p-0 text-primary shadow-2xl backdrop:bg-black/45">
            <div class="flex items-center justify-between gap-3 border-b border-secondary/10 bg-blue-500/5 px-5 py-4"><div><p class="label-mono text-[9px] text-blue-700">Clasificación</p><h3 class="font-display font-bold uppercase tracking-tight">Gestionar etiquetas</h3></div><button type="button" data-client-dialog-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cerrar</button></div>
            <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=assign_tag" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4 p-5">
                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>"><input type="hidden" name="tag_id" value="0"><input type="hidden" name="new_tag_color" value="#3B82F6">
                <label class="block"><span class="label-mono text-[9px] text-secondary">Buscar o crear etiqueta</span><input type="text" name="new_tag_name" list="client-tags-modal-suggestions" required placeholder="Ej.: cliente prioritario" class="mt-1 <?php echo ui_field_classes('text'); ?>"></label>
                <datalist id="client-tags-modal-suggestions"><?php foreach ($all_available_tags as $tag_option): ?><?php $tagName = trim((string) ($tag_option['name'] ?? '')); if ($tagName !== ''): ?><option value="<?php echo s($tagName); ?>"></option><?php endif; ?><?php endforeach; ?></datalist>
                <div class="flex justify-end gap-2"><button type="button" data-client-dialog-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cancelar</button><button type="submit" class="rounded-md bg-blue-600 px-4 py-2 label-mono text-[9px] text-white">Aplicar</button></div>
            </form>
        </dialog>
        <dialog id="client-staff-modal" class="w-[min(28rem,calc(100vw-2rem))] rounded-lg border border-secondary/20 bg-surface p-0 text-primary shadow-2xl backdrop:bg-black/45">
            <div class="flex items-center justify-between gap-3 border-b border-secondary/10 bg-emerald-500/5 px-5 py-4"><div><p class="label-mono text-[9px] text-emerald-700">Responsables</p><h3 class="font-display font-bold uppercase tracking-tight">Asignar equipo</h3></div><button type="button" data-client-dialog-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cerrar</button></div>
            <form hx-post="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client_id; ?>&tab=vista_general&month=<?php echo urlencode($detalle_month_input); ?>&action=assign_staff" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4 p-5">
                <input type="hidden" name="client_id" value="<?php echo (int) $client_id; ?>">
                <label class="block"><span class="label-mono text-[9px] text-secondary">Usuario</span><select name="user_id" required class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Seleccionar usuario</option><?php foreach ($all_users as $user_option): ?><option value="<?php echo (int) ($user_option['id'] ?? 0); ?>"><?php echo s((string) ($user_option['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
                <label class="block"><span class="label-mono text-[9px] text-secondary">Rol <span class="normal-case">(opcional)</span></span><input type="text" name="role_label" placeholder="Ej.: cuenta principal" class="mt-1 <?php echo ui_field_classes('text'); ?>"></label>
                <div class="flex justify-end gap-2"><button type="button" data-client-dialog-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cancelar</button><button type="submit" class="rounded-md bg-emerald-600 px-4 py-2 label-mono text-[9px] text-white">Asignar</button></div>
            </form>
        </dialog>
        <script data-fragment-script="client-interaction-modal">
        (() => {
            const dialog = document.getElementById('client-interaction-modal');
            const form = document.getElementById('client-interaction-modal-form');
            if (!(dialog instanceof HTMLDialogElement) || !(form instanceof HTMLFormElement) || dialog.dataset.bound === '1') return;
            dialog.dataset.bound = '1';
            const openInteractionDialog = () => {
                const currentDialog = document.getElementById('client-interaction-modal');
                if (!(currentDialog instanceof HTMLDialogElement) || currentDialog.open) return;
                if (typeof currentDialog.showModal === 'function') {
                    currentDialog.showModal();
                    return;
                }
                currentDialog.setAttribute('open', '');
            };
            const closeDialog = (target) => {
                if (!(target instanceof HTMLDialogElement)) return;
                if (typeof target.close === 'function') {
                    target.close();
                    return;
                }
                target.removeAttribute('open');
            };
            if (document.body.dataset.clientProfileDialogsBound !== '1') {
                document.body.dataset.clientProfileDialogsBound = '1';
                document.addEventListener('click', (event) => {
                    const element = event.target instanceof Element ? event.target : null;
                    const interactionTrigger = element?.closest('[data-client-interaction-open="1"], #client-open-interaction-modal');
                    if (interactionTrigger) {
                        event.preventDefault();
                        openInteractionDialog();
                        return;
                    }
                    const dialogTrigger = element?.closest('[data-client-open-dialog]');
                    if (dialogTrigger) {
                        event.preventDefault();
                        const target = document.getElementById('client-' + String(dialogTrigger.dataset.clientOpenDialog || '') + '-modal');
                        if (target instanceof HTMLDialogElement && !target.open) target.showModal();
                        return;
                    }
                    const closeTrigger = element?.closest('[data-client-interaction-close="1"], [data-client-dialog-close="1"]');
                    if (closeTrigger) closeDialog(closeTrigger.closest('dialog'));
                });
            }
            form.addEventListener('htmx:afterRequest', (event) => {
                if (event.detail?.successful) {
                    form.reset();
                    closeDialog(dialog);
                }
            });
        })();
        </script>
    </div>
    <script data-fragment-script="client-map-widget">
    (() => {
        const markerIcon = window.L && typeof window.L.icon === 'function'
            ? window.L.icon({
                iconUrl: <?php echo json_encode(app_path('assets/vendor/leaflet/marker-icon.png'), JSON_UNESCAPED_SLASHES); ?>,
                iconRetinaUrl: <?php echo json_encode(app_path('assets/vendor/leaflet/marker-icon-2x.png'), JSON_UNESCAPED_SLASHES); ?>,
                shadowUrl: <?php echo json_encode(app_path('assets/vendor/leaflet/marker-shadow.png'), JSON_UNESCAPED_SLASHES); ?>,
                iconSize: [25, 41],
                iconAnchor: [12, 41],
                popupAnchor: [1, -34],
                shadowSize: [41, 41]
            })
            : null;

        const waitForLeaflet = (attempt = 0) => new Promise((resolve) => {
            if (window.L && typeof window.L.map === 'function') return resolve(true);
            if (attempt >= 30) return resolve(false);
            window.setTimeout(() => resolve(waitForLeaflet(attempt + 1)), 120);
        });

        const initMapNode = async (mapNode) => {
            if (!(mapNode instanceof HTMLElement) || mapNode.dataset.mapReady === '1') return;
            if (mapNode.dataset.mapInitInProgress === '1') return;
            mapNode.dataset.mapInitInProgress = '1';

            const nodeId = String(mapNode.id || '');
            const suffix = nodeId.startsWith('client-map-') ? nodeId.slice('client-map-'.length) : '';
            const statusNode = suffix ? document.getElementById('client-map-status-' + suffix) : null;
            const setStatus = (text, isError = false) => {
                if (!statusNode) return;
                statusNode.textContent = text;
                statusNode.classList.toggle('text-red-700', !!isError);
                statusNode.classList.toggle('text-secondary', !isError);
            };

            const leafletOk = await waitForLeaflet();
            if (!leafletOk) {
                setStatus('Leaflet no disponible.', true);
                mapNode.dataset.mapInitInProgress = '0';
                return;
            }

            const lat = parseFloat(String(mapNode.dataset.latitude || ''));
            const lon = parseFloat(String(mapNode.dataset.longitude || ''));
            if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
                setStatus('Cliente sin coordenadas (lat/lng).', true);
                mapNode.dataset.mapInitInProgress = '0';
                return;
            }

            if (mapNode.clientWidth < 60 || mapNode.clientHeight < 60) {
                mapNode.dataset.mapInitInProgress = '0';
                window.setTimeout(() => initMapNode(mapNode), 180);
                return;
            }

            if (typeof mapNode._leaflet_id !== 'undefined') {
                mapNode.dataset.mapReady = '1';
                mapNode.dataset.mapInitInProgress = '0';
                return;
            }

            const map = L.map(mapNode, {
                zoomControl: true,
                scrollWheelZoom: false
            }).setView([lat, lon], 15);

            // Keep Leaflet layers below CRM modals (many use z-50).
            const panes = map.getPanes ? map.getPanes() : null;
            if (panes && typeof panes === 'object') {
                if (panes.mapPane) panes.mapPane.style.zIndex = '1';
                if (panes.tilePane) panes.tilePane.style.zIndex = '2';
                if (panes.overlayPane) panes.overlayPane.style.zIndex = '3';
                if (panes.shadowPane) panes.shadowPane.style.zIndex = '4';
                if (panes.markerPane) panes.markerPane.style.zIndex = '5';
                if (panes.tooltipPane) panes.tooltipPane.style.zIndex = '6';
                if (panes.popupPane) panes.popupPane.style.zIndex = '7';
            }
            const controls = mapNode.querySelector('.leaflet-control-container');
            if (controls instanceof HTMLElement) {
                controls.style.zIndex = '8';
            }

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);

            L.marker([lat, lon], markerIcon ? { icon: markerIcon } : undefined)
                .addTo(map)
                .bindPopup(String(mapNode.dataset.clientName || 'Cliente'));

            mapNode.dataset.mapReady = '1';
            mapNode.dataset.mapInitInProgress = '0';
            setStatus('Ubicación centrada automáticamente.');
            [120, 350, 800].forEach((ms) => window.setTimeout(() => map.invalidateSize(), ms));
            window.addEventListener('resize', () => map.invalidateSize(), { passive: true });
        };

        const initClientMapsIn = (root) => {
            const scope = root instanceof Element ? root : document;
            const mapNodes = Array.from(scope.querySelectorAll('[data-client-map="1"]'));
            mapNodes.forEach((node) => initMapNode(node));
        };

        const initClientChartsIn = (root) => {
            const scope = root instanceof Element ? root : document;
            if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
                window.CRMECharts.autoMount(scope);
            }
            [60, 220, 520].forEach((delay) => window.setTimeout(() => {
                window.CRMECharts?.resizeAll?.();
            }, delay));
        };

        initClientMapsIn(document);
        initClientChartsIn(document);

        if (!window.__clientMapSwapListenerBound) {
            window.__clientMapSwapListenerBound = true;
            document.body?.addEventListener('htmx:afterSwap', (event) => {
                const target = event?.target;
                if (!(target instanceof Element)) return;
                if (target.matches('#main-content') || target.querySelector('[data-client-map="1"]')) {
                    initClientMapsIn(target);
                }
                if (target.matches('#main-content') || target.querySelector('[data-crm-chart="echarts"]')) {
                    initClientChartsIn(target);
                }
            });
        }
    })();
    </script>

    <?php include __DIR__ . '/../media_picker_modal.php'; ?>
    <?php
    

