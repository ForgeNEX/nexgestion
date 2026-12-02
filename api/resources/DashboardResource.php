<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;

class DashboardResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function show(): never
    {
        Auth::requireScope($this->apiKey, 'dashboard:read');

        $section = strtolower(trim((string) ($_GET['section'] ?? '')));
        $stats = $this->loadStats();

        $payload = match ($section) {
            'summary' => [
                'total_users' => (int) ($stats['total_users'] ?? 0),
                'total_groups' => (int) ($stats['total_groups'] ?? 0),
                'total_clients' => (int) ($stats['total_clients'] ?? 0),
                'total_prospects' => (int) ($stats['total_prospects'] ?? 0),
                'pending_tasks' => (int) ($stats['pending_tasks'] ?? 0),
                'tasks_overdue' => (int) ($stats['tasks_overdue'] ?? 0),
                'tasks_today' => (int) ($stats['tasks_today'] ?? 0),
                'prospects_new_7d' => (int) ($stats['prospects_new_7d'] ?? 0),
                'conversions_month' => (int) ($stats['conversions_month'] ?? 0),
                'conversion_rate_total' => (float) ($stats['conversion_rate_total'] ?? 0.0),
                'conversion_rate_30d' => (float) ($stats['conversion_rate_30d'] ?? 0.0),
            ],
            'tasks' => [
                'pending_tasks' => (int) ($stats['pending_tasks'] ?? 0),
                'tasks_overdue' => (int) ($stats['tasks_overdue'] ?? 0),
                'tasks_today' => (int) ($stats['tasks_today'] ?? 0),
                'upcoming_tasks' => $stats['upcoming_tasks'] ?? [],
                'recent_tasks' => $stats['recent_tasks'] ?? [],
                'user_workload' => $stats['user_workload'] ?? [],
            ],
            'leads' => [
                'prospects_new_7d' => (int) ($stats['prospects_new_7d'] ?? 0),
                'conversions_month' => (int) ($stats['conversions_month'] ?? 0),
                'funnel_total' => $stats['funnel_total'] ?? [],
                'funnel_30d' => $stats['funnel_30d'] ?? [],
                'recent_leads' => $stats['recent_leads'] ?? [],
            ],
            'health' => $stats['health_ops'] ?? [],
            'response' => [
                'lead_response_avg_hours_30d' => (float) ($stats['lead_response_avg_hours_30d'] ?? 0.0),
                'lead_response_samples_30d' => (int) ($stats['lead_response_samples_30d'] ?? 0),
                'lead_response_daily_30d' => $stats['lead_response_daily_30d'] ?? [],
            ],
            'clients' => [
                'client_types' => $stats['client_types'] ?? [],
                'top_clients_interactions' => $stats['top_clients_interactions'] ?? [],
                'conversion_attribution' => $stats['conversion_attribution'] ?? [],
            ],
            default => $stats,
        };

        Response::ok([
            'section' => $section !== '' ? $section : 'all',
            'stats' => $payload,
        ], 'Dashboard operativo');
    }

    private function loadStats(): array
    {
        $pdo = $this->pdo;
        $result = require __DIR__ . '/../../actions/dashboard/stats.php';
        return is_array($result) ? $result : [];
    }
}
