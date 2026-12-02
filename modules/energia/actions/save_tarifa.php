<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_tarifas.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_table_exists($pdo, 'mod_energia_tarifas')) {
    return ['ok' => false, 'error' => 'Actualiza el módulo Energía para habilitar el catálogo de tarifas.'];
}

$id = (int) ($_POST['id'] ?? 0);
$carrierId = (int) ($_POST['comercializadora_id'] ?? 0);
$name = trim((string) ($_POST['nombre'] ?? ''));
$supplyType = strtolower(trim((string) ($_POST['tipo_suministro'] ?? 'electricidad')));
if (!in_array($supplyType, energia_tariff_service_keys(), true)) {
    $supplyType = 'electricidad';
}
$code = trim((string) ($_POST['codigo_tarifa'] ?? ''));
$periods = max(1, min(6, (int) ($_POST['num_periodos'] ?? 1)));
$clientType = strtolower(trim((string) ($_POST['tipo_cliente'] ?? 'ambos')));
$permanence = max(0, min(240, (int) ($_POST['permanencia_meses'] ?? 0)));
$active = isset($_POST['activa']) ? 1 : 0;
$autoRenew = isset($_POST['renovacion_automatica']) ? 1 : 0;
$starts = trim((string) ($_POST['vigente_desde'] ?? '')) ?: null;
$ends = trim((string) ($_POST['vigente_hasta'] ?? '')) ?: null;
$description = trim((string) ($_POST['descripcion'] ?? '')) ?: null;
$notes = trim((string) ($_POST['notas'] ?? '')) ?: null;
$prices = trim((string) ($_POST['precios_json'] ?? ''));
$conditions = trim((string) ($_POST['condiciones_json'] ?? ''));
$supportsLegacyFields = energia_table_has_column($pdo, 'mod_energia_tarifas', 'pp1');
$legacyValues = [];
$electricityFields = ['pp1', 'pp2', 'pp3', 'pp4', 'pp5', 'pp6', 'pe1', 'pe2', 'pe3', 'pe4', 'pe5', 'pe6'];
$gasFields = ['gas_termino_fijo', 'gas_tv1', 'gas_tv2', 'gas_tv3', 'gas_terminalizacion'];
$sharedEnergyFields = ['terminalizacion', 'tipo_liquidacion_mwh', 'precio_termino_energia', 'precio_termino_potencia'];
foreach ($electricityFields as $field) {
    $legacyValues[$field] = $supplyType === 'electricidad' ? round((float) ($_POST[$field] ?? 0), 6) : 0;
}
foreach ($gasFields as $field) {
    $legacyValues[$field] = $supplyType === 'gas' ? round((float) ($_POST[$field] ?? 0), 6) : 0;
}
foreach ($sharedEnergyFields as $field) {
    $legacyValues[$field] = in_array($supplyType, ['electricidad', 'gas'], true) ? round((float) ($_POST[$field] ?? 0), 6) : 0;
}
foreach (['cuota_fija_anual', 'valor'] as $field) {
    $legacyValues[$field] = round((float) ($_POST[$field] ?? 0), 6);
}
$isEnergySupply = in_array($supplyType, ['electricidad', 'gas'], true);
$legacyValues['indexada_mercado'] = $isEnergySupply && isset($_POST['indexada_mercado']) ? 1 : 0;
$legacyValues['discriminacion_horaria'] = $isEnergySupply && isset($_POST['discriminacion_horaria']) ? 1 : 0;
$legacyValues['gas_residencial'] = $supplyType === 'gas' && isset($_POST['gas_residencial']) ? 1 : 0;
$legacyValues['gas_indexada_pmd'] = $supplyType === 'gas' && isset($_POST['gas_indexada_pmd']) ? 1 : 0;
$legacyValues['tipo_tarifa'] = $isEnergySupply
    ? strtolower(trim((string) ($_POST['tipo_tarifa'] ?? $supplyType)))
    : $supplyType;
if ($isEnergySupply && !in_array($legacyValues['tipo_tarifa'], ['electricidad', 'gas', 'dual'], true)) {
    $legacyValues['tipo_tarifa'] = $supplyType;
}

if ($carrierId <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Comercializadora y nombre son obligatorios.'];
}
if (!in_array($clientType, ['residencial', 'empresa', 'ambos'], true)) {
    $clientType = 'ambos';
}
$normalizeJson = static function (string $raw): ?string {
    if ($raw === '') return null;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) throw new InvalidArgumentException('El JSON debe contener un objeto o lista válida.');
    return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};
try {
    $pricesJson = $normalizeJson($prices);
    $conditionsJson = $normalizeJson($conditions);
    $values = [
        'comercializadora_id' => $carrierId,
        'nombre' => $name,
        'tipo_suministro' => $supplyType,
        'codigo_tarifa' => $code !== '' ? $code : null,
        'num_periodos' => $periods,
        'precios_json' => $pricesJson,
        'condiciones_json' => $conditionsJson,
        'tipo_cliente' => $clientType,
        'renovacion_automatica' => $autoRenew,
        'permanencia_meses' => $permanence,
        'activa' => $active,
        'vigente_desde' => $starts,
        'vigente_hasta' => $ends,
        'notas' => $notes,
        'descripcion' => $description,
    ];
    if ($supportsLegacyFields) {
        $values += $legacyValues;
    }
    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE mod_energia_tarifas SET ' . implode(', ', array_map(static fn(string $column): string => $column . '=?', array_keys($values))) . ' WHERE id=?');
        $stmt->execute([...array_values($values), $id]);
        return ['ok' => true, 'message' => 'Tarifa actualizada.'];
    }
    $columns = array_keys($values);
    $stmt = $pdo->prepare('INSERT INTO mod_energia_tarifas (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
    $stmt->execute(array_values($values));
    return ['ok' => true, 'message' => 'Tarifa creada.'];
} catch (InvalidArgumentException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('[energia] save_tarifa: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la tarifa.'];
}
