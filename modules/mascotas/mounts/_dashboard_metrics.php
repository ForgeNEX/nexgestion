<?php
/** @var PDO $pdo */

if (!function_exists('clientes_peludos_dashboard_metrics')) {
    function clientes_peludos_dashboard_metrics(PDO $pdo): array
    {
        $out = [
            'total_pets' => 0,
            'active_pets' => 0,
            'inactive_pets' => 0,
            'treatment_pets' => 0,
            'medical_alerts' => 0,
            'status_labels' => ['Sin datos'],
            'status_series' => [1],
            'breed_labels' => ['Sin raza'],
            'breed_series' => [0],
            'trend_labels' => ['-'],
            'trend_series' => [0],
        ];

        try {
            $stmt = $pdo->query("
                SELECT
                    COUNT(*) AS total_pets,
                    SUM(CASE WHEN LOWER(TRIM(status)) = 'activo' THEN 1 ELSE 0 END) AS active_pets,
                    SUM(CASE WHEN LOWER(TRIM(status)) IN ('inactivo', 'inactive') THEN 1 ELSE 0 END) AS inactive_pets,
                    SUM(CASE WHEN LOWER(TRIM(status)) IN ('en_tratamiento', 'tratamiento') THEN 1 ELSE 0 END) AS treatment_pets,
                    SUM(CASE WHEN medical_alert IS NOT NULL AND TRIM(medical_alert) <> '' THEN 1 ELSE 0 END) AS medical_alerts
                FROM mod_clientes_peludos_pets
            ");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if (is_array($row)) {
                $out['total_pets'] = (int) ($row['total_pets'] ?? 0);
                $out['active_pets'] = (int) ($row['active_pets'] ?? 0);
                $out['inactive_pets'] = (int) ($row['inactive_pets'] ?? 0);
                $out['treatment_pets'] = (int) ($row['treatment_pets'] ?? 0);
                $out['medical_alerts'] = (int) ($row['medical_alerts'] ?? 0);
            }

            $statusLabels = ['Activos', 'En tratamiento', 'Inactivos'];
            $statusSeries = [
                (int) $out['active_pets'],
                (int) $out['treatment_pets'],
                (int) $out['inactive_pets'],
            ];
            if (array_sum($statusSeries) > 0) {
                $out['status_labels'] = $statusLabels;
                $out['status_series'] = $statusSeries;
            }

            $breedStmt = $pdo->query("
                SELECT
                    CASE
                        WHEN breed IS NULL OR TRIM(breed) = '' THEN 'Sin raza'
                        ELSE TRIM(breed)
                    END AS breed_name,
                    COUNT(*) AS total
                FROM mod_clientes_peludos_pets
                GROUP BY breed_name
                ORDER BY total DESC
                LIMIT 5
            ");
            $breedRows = $breedStmt ? $breedStmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if (is_array($breedRows) && !empty($breedRows)) {
                $out['breed_labels'] = [];
                $out['breed_series'] = [];
                foreach ($breedRows as $rowBreed) {
                    $out['breed_labels'][] = (string) ($rowBreed['breed_name'] ?? 'Sin raza');
                    $out['breed_series'][] = (int) ($rowBreed['total'] ?? 0);
                }
            }

            $windowDays = 14;
            $trendMap = [];
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $dateThreshold = $driver === 'sqlite'
                ? "date('now', '-{$windowDays} days')"
                : "DATE_SUB(CURDATE(), INTERVAL {$windowDays} DAY)";
            $trendStmt = $pdo->query("
                SELECT DATE(created_at) AS d, COUNT(*) AS total
                FROM mod_clientes_peludos_pets
                WHERE created_at >= {$dateThreshold}
                GROUP BY DATE(created_at)
                ORDER BY d ASC
            ");
            $trendRows = $trendStmt ? $trendStmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if (is_array($trendRows)) {
                foreach ($trendRows as $trendRow) {
                    $key = (string) ($trendRow['d'] ?? '');
                    if ($key !== '') {
                        $trendMap[$key] = (int) ($trendRow['total'] ?? 0);
                    }
                }
            }
            $out['trend_labels'] = [];
            $out['trend_series'] = [];
            $cursor = new DateTimeImmutable('-' . $windowDays . ' days');
            for ($i = 0; $i <= $windowDays; $i++) {
                $key = $cursor->format('Y-m-d');
                $out['trend_labels'][] = $cursor->format('d/m');
                $out['trend_series'][] = (int) ($trendMap[$key] ?? 0);
                $cursor = $cursor->modify('+1 day');
            }
        } catch (Throwable $e) {
            return $out;
        }

        return $out;
    }
}
