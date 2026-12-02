<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_trabajo_detalle.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$jobId = max(0, (int) ($_POST['job_id'] ?? 0));
if ($jobId <= 0) {
    return ['ok' => false, 'error' => 'Trabajo técnico no válido.'];
}

global $pdo;

$job = null;
$components = [];
$machines = [];
$materials = [];

try {
    $stmt = $pdo->prepare('SELECT * FROM mod_print_jobs WHERE id = ?');
    $stmt->execute([$jobId]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $stmt = $pdo->prepare('SELECT * FROM mod_print_job_components WHERE job_id = ? ORDER BY id ASC');
    $stmt->execute([$jobId]);
    $components = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $machines = $pdo->query("SELECT * FROM mod_print_machines WHERE status = 'active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $materials = $pdo->query("SELECT * FROM mod_print_materials WHERE material_type = 'paper' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    
    $inksRaw = $pdo->query("SELECT * FROM mod_print_inks")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $machineInksRaw = $pdo->query("SELECT * FROM mod_print_machine_inks")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudieron cargar los datos técnicos para recalcular.'];
}

if (!$job) {
    return ['ok' => false, 'error' => 'Trabajo técnico no encontrado.'];
}

if ($components === []) {
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'Añade al menos un componente antes de recalcular.'];
}

if ($machines === [] || $materials === []) {
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'Necesitas al menos una máquina activa y un material tipo papel para calcular.'];
}

$materialById = [];
foreach ($materials as $material) {
    $materialById[(int) $material['id']] = $material;
}

$machineById = [];
foreach ($machines as $machine) {
    $machineById[(int) $machine['id']] = $machine;
}

$inksById = [];
foreach ($inksRaw as $ink) {
    $inksById[(int) $ink['id']] = $ink;
}

$machineInks = [];
foreach ($machineInksRaw as $mi) {
    $machineInks[(int) $mi['machine_id']][] = $mi;
}

$componentSnapshots = [];
$jobTotals = [
    'total_cost' => 0.0,
    'paper_cost' => 0.0,
    'machine_cost' => 0.0,
    'ink_cost' => 0.0,
    'components' => 0,
];

$normalizeCostPerSheet = static function (array $material): float {
    $cost = (float) ($material['cost_unit'] ?? 0);
    $unit = strtolower((string) ($material['unit_code'] ?? 'sheet'));
    if ($unit === 'resma') {
        return $cost / 500;
    }
    if ($unit === 'millar') {
        return $cost / 1000;
    }
    return $cost;
};

$buildCandidate = static function (array $component, array $machine, array $material, array $job, callable $costPerSheetFn) use ($machineInks, $inksById): ?array {
    $width = (float) ($component['width_mm'] ?? 0);
    $height = (float) ($component['height_mm'] ?? 0);
    $quantity = max(1, (int) (($component['quantity'] ?? 0) > 0 ? $component['quantity'] : ($job['quantity'] ?? 0)));
    if ($width <= 0 || $height <= 0 || $quantity <= 0) {
        return null;
    }

    $sheetWidth = (float) ($material['width_mm'] ?? 0);
    $sheetHeight = (float) ($material['height_mm'] ?? 0);
    $machineWidth = (float) ($machine['max_width_mm'] ?? 0);
    $machineHeight = (float) ($machine['max_height_mm'] ?? 0);

    if ($sheetWidth <= 0 || $sheetHeight <= 0 || $machineWidth <= 0 || $machineHeight <= 0) {
        return null;
    }

    $sheetFitsMachine = (
        ($sheetWidth <= $machineWidth && $sheetHeight <= $machineHeight) ||
        ($sheetHeight <= $machineWidth && $sheetWidth <= $machineHeight)
    );
    if (!$sheetFitsMachine) {
        return null;
    }

    $colsA = (int) floor($sheetWidth / $width);
    $rowsA = (int) floor($sheetHeight / $height);
    $upsA = $colsA * $rowsA;

    $colsB = (int) floor($sheetWidth / $height);
    $rowsB = (int) floor($sheetHeight / $width);
    $upsB = $colsB * $rowsB;

    $ups = max($upsA, $upsB);
    if ($ups <= 0) {
        return null;
    }

    $orientation = $upsA >= $upsB ? 'portrait_piece' : 'landscape_piece';
    $cols = $upsA >= $upsB ? $colsA : $colsB;
    $rows = $upsA >= $upsB ? $rowsA : $rowsB;

    $baseSheets = (int) ceil($quantity / $ups);
    $spoilage = max(10, (int) ceil($baseSheets * 0.03));
    $totalSheets = $baseSheets + $spoilage;
    $sheetCost = $costPerSheetFn($material);
    $paperCost = $totalSheets * $sheetCost;

    $speed = (float) ($machine['speed_units_hour'] ?? 0);
    if ($speed <= 0) {
        $speed = 1000;
    }
    $runHours = $totalSheets / $speed;
    $machineCost = ((float) ($machine['cost_hour'] ?? 0) * $runHours) + (float) ($machine['setup_cost'] ?? 0);
    
    // Cálculo de tintas
    $colorsSpec = strtolower(trim((string)($component['colors_spec'] ?? '')));
    $numColors = 1;
    if (strpos($colorsSpec, '+') !== false) {
        $parts = explode('+', $colorsSpec);
        $numColors = (int)$parts[0] + (int)($parts[1] ?? 0);
    } else {
        $numColors = (int) $colorsSpec > 0 ? (int) $colorsSpec : 1;
    }
    
    $inkCost = 0.0;
    $machineId = (int) $machine['id'];
    if (isset($machineInks[$machineId])) {
        foreach ($machineInks[$machineId] as $mInk) {
            $inkId = (int) $mInk['ink_id'];
            if (isset($inksById[$inkId])) {
                $rate = (float) $mInk['consumption_rate'];
                $unitCost = (float) $inksById[$inkId]['cost_unit'];
                $inkCost += ($totalSheets * $numColors * $rate * $unitCost);
            }
        }
    }

    $totalCost = $paperCost + $machineCost + $inkCost;

    return [
        'machine_id' => (int) $machine['id'],
        'machine_name' => (string) ($machine['name'] ?? ''),
        'material_id' => (int) $material['id'],
        'material_name' => (string) ($material['name'] ?? ''),
        'ups' => $ups,
        'base_sheets' => $baseSheets,
        'spoilage_sheets' => $spoilage,
        'total_sheets' => $totalSheets,
        'paper_cost' => round($paperCost, 4),
        'machine_cost' => round($machineCost, 4),
        'ink_cost' => round($inkCost, 4),
        'run_hours' => round($runHours, 4),
        'total_cost' => round($totalCost, 4),
        'layout' => [
            'sheet_width' => $sheetWidth,
            'sheet_height' => $sheetHeight,
            'piece_width' => $width,
            'piece_height' => $height,
            'cols' => $cols,
            'rows' => $rows,
            'orientation' => $orientation
        ]
    ];
};

try {
    $pdo->beginTransaction();

    foreach ($components as $component) {
        $candidates = [];

        if ((int) ($component['material_id'] ?? 0) > 0 && (int) ($component['machine_id'] ?? 0) > 0) {
            $material = $materialById[(int) $component['material_id']] ?? null;
            $machine = $machineById[(int) $component['machine_id']] ?? null;
            if ($material && $machine) {
                $candidate = $buildCandidate($component, $machine, $material, $job, $normalizeCostPerSheet);
                if ($candidate) {
                    $candidates[] = $candidate;
                }
            }
        } else {
            foreach ($machines as $machine) {
                foreach ($materials as $material) {
                    $candidate = $buildCandidate($component, $machine, $material, $job, $normalizeCostPerSheet);
                    if ($candidate) {
                        $candidates[] = $candidate;
                    }
                }
            }
        }

        if ($candidates === []) {
            $snapshot = [
                'status' => 'incomplete',
                'message' => 'No fue posible calcular este componente con las máquinas/materiales actuales.',
            ];
        } else {
            usort($candidates, static fn (array $a, array $b): int => $a['total_cost'] <=> $b['total_cost']);
            $best = $candidates[0];
            $snapshot = [
                'status' => 'calculated',
                'recommended' => $best,
                'alternatives' => array_slice($candidates, 0, 3),
            ];

            $jobTotals['components']++;
            $jobTotals['paper_cost'] += (float) $best['paper_cost'];
            $jobTotals['machine_cost'] += (float) $best['machine_cost'];
            $jobTotals['ink_cost'] += (float) ($best['ink_cost'] ?? 0);
            $jobTotals['total_cost'] += (float) $best['total_cost'];
        }

        $componentSnapshots[] = [
            'component_id' => (int) $component['id'],
            'name' => (string) ($component['name'] ?? ''),
            'snapshot' => $snapshot,
        ];

        $stmt = $pdo->prepare('UPDATE mod_print_job_components SET setup_json = ? WHERE id = ?');
        $stmt->execute([
            json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (int) $component['id'],
        ]);
    }

    $jobSnapshot = [
        'status' => 'calculated',
        'calculated_at' => gmdate('c'),
        'totals' => [
            'components' => (int) $jobTotals['components'],
            'paper_cost' => round($jobTotals['paper_cost'], 4),
            'machine_cost' => round($jobTotals['machine_cost'], 4),
            'ink_cost' => round($jobTotals['ink_cost'], 4),
            'total_cost' => round($jobTotals['total_cost'], 4),
        ],
        'components' => $componentSnapshots,
    ];

    $stmt = $pdo->prepare('UPDATE mod_print_jobs SET status = ?, cost_snapshot_json = ? WHERE id = ?');
    $stmt->execute([
        'estimating',
        json_encode($jobSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $jobId,
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'No se pudo recalcular el trabajo técnico.'];
}

$_GET['id'] = $jobId;

return ['ok' => true, 'message' => 'Cálculo técnico actualizado.'];
