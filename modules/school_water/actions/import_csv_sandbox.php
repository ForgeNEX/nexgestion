<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/WaterOperations.php';

use App\Modules\SchoolWater\WaterOperations;

$guard = school_water_action_bootstrap(__FILE__, ['water_cribado.ejecutar'], ['POST']);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$upload = $_FILES['csv_file'] ?? null;
if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($upload['size'] ?? 0) > 2_000_000) {
    return ['ok' => false, 'error' => 'Selecciona un CSV válido de hasta 2 MB.'];
}
$filePath = (string) ($upload['tmp_name'] ?? '');
if (strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv' || !is_uploaded_file($filePath)) {
    return ['ok' => false, 'error' => 'El archivo debe ser un CSV subido mediante el formulario.'];
}

$handle = fopen($filePath, 'rb');
if ($handle === false) return ['ok' => false, 'error' => 'No se pudo leer el CSV.'];
$imported = 0;
$skipped = 0;
try {
    $pdo->beginTransaction();
    fgetcsv($handle, 2000, ',');
    $insert = $pdo->prepare('INSERT INTO mod_water_students (first_name, last_name, category, age_years, requested_days_json, is_active, created_at, updated_at) VALUES (:first_name, :last_name, :category, :age, :days, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    while (($data = fgetcsv($handle, 2000, ',')) !== false) {
        // Formato mínimo y no clínico: Nombre, Apellidos, Edad, Categoría, Días (L,M,X,J,V,S).
        $firstName = trim((string) ($data[0] ?? ''));
        $lastName = trim((string) ($data[1] ?? ''));
        $ageRaw = strtolower(trim((string) ($data[2] ?? '')));
        $category = strtolower(trim((string) ($data[3] ?? '')));
        $daysRaw = strtoupper(trim((string) ($data[4] ?? '')));
        $extraText = trim(implode(' ', array_slice($data, 5)));
        if ($firstName === '' || $lastName === '' || !WaterOperations::isAllowedOperationalCategory($category) || $extraText !== '') {
            $skipped++;
            continue;
        }
        $age = null;
        if (str_contains($ageRaw, 'mes')) { $age = 0; $category = 'bebe'; }
        elseif (ctype_digit($ageRaw)) $age = max(0, min(120, (int) $ageRaw));
        $days = array_values(array_unique(array_intersect(['L', 'M', 'X', 'J', 'V', 'S'], array_map('trim', explode(',', $daysRaw)))));
        $insert->execute([
            ':first_name' => mb_substr($firstName, 0, 120, 'UTF-8'), ':last_name' => mb_substr($lastName, 0, 160, 'UTF-8'),
            ':category' => $category !== '' ? $category : 'nino', ':age' => $age,
            ':days' => json_encode($days, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        $imported++;
    }
    fclose($handle);
    $pdo->commit();
    return ['ok' => true, 'message' => 'CSV no clínico procesado. Importados: ' . $imported . '. Omitidos: ' . $skipped . '.'];
} catch (Throwable $e) {
    fclose($handle);
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('school_water import csv error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo procesar el CSV.'];
}
