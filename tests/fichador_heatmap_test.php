<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec((string) file_get_contents($root . '/src/Fichador/db/install.sqlite.sql'));
require_once $root . '/src/Fichador/actions/_report_heatmap.php';

$pdo->exec("INSERT INTO time_clock_daily_summary (user_id, work_date, worked_minutes) VALUES (7, '2026-07-01', 420)");
$pdo->exec("INSERT INTO time_clock_entries (user_id, clock_type, clocked_at) VALUES (7, 'in', '2026-07-03 09:00:00'), (8, 'in', '2026-07-05 09:00:00')");
$pdo->exec("INSERT INTO time_clock_absences (user_id, absence_type, start_date, end_date, status) VALUES
    (7, 'ausencia', '2026-07-03', '2026-07-04', 'approved'),
    (7, 'permiso', '2026-08-01', '2026-08-02', 'pending'),
    (7, 'vacaciones', '2026-09-01', '2026-09-03', 'rejected'),
    (7, 'ausencia', '2026-12-31', '2027-01-02', 'approved')");

$map = fichador_report_heatmap($pdo, 7, '2026-07');
if ($map['start'] !== '2026-07-01' || $map['end'] !== '2026-12-31'
    || $map['worked'] !== 2 || $map['absent'] !== 5 || $map['mixed'] !== 1
    || $map['days']['2026-07-01'] !== 1
    || $map['days']['2026-07-03'] !== 4
    || $map['days']['2026-07-04'] !== 3
    || $map['days']['2026-08-01'] !== 2
    || $map['days']['2026-12-31'] !== 3
    || isset($map['days']['2026-09-01']) || isset($map['days']['2027-01-01']) || isset($map['days']['2026-07-05'])) {
    throw new RuntimeException('El mapa de calor no respeta trabajos, ausencias, usuario y rango.');
}

fwrite(STDOUT, "Fichador heatmap assertions passed.\n");
