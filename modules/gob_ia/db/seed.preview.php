<?php
/**
 * NEX Obras · gob_ia — seed de PREVIEW (SQLite del harness). Idempotente
 * (guard seed.gobi). Panel por defecto + mercado + sentimientos demo; los
 * riesgos los calcula el motor real sobre los datos de la suite.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_paneles') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobi') !== null) return;

    $pdo->prepare("INSERT INTO gob_paneles (user_id, nombre, widgets_json) VALUES (1, ?, ?)")
        ->execute(['Panel de dirección', json_encode(['obras_activas', 'desviacion_media', 'presupuestos_abiertos', 'tesoreria_neta'])]);

    $stM = $pdo->prepare('INSERT INTO gob_mercado (region, zona, precio_m2, tendencia_pct, demanda, fecha) VALUES (?,?,?,?,?,?)');
    $stM->execute(['Andalucía', 'Sevilla capital', 610, 4.2, 'alta', '2026-07-01']);
    $stM->execute(['Andalucía', 'Aljarafe', 540, 1.8, 'media', '2026-07-01']);

    $stS = $pdo->prepare('INSERT INTO gob_sentimientos (entity_type, client_id, texto, sentimiento, tema, fecha) VALUES (?,?,?,?,?,?)');
    $cliA = (int)gob_setting_get('seed.cliente_a_id', 0) ?: null;
    $stS->execute(['email', $cliA, 'La comunidad valora el cumplimiento del cronograma de fachada.', 'positivo', 'plazos', '2026-07-18']);
    $stS->execute(['interaccion', $cliA, 'Queja por polvo en portal durante la semana de demolición.', 'negativo', 'limpieza', '2026-07-10']);

    // Riesgos: motor real sobre los datos existentes de la suite
    gobi_riesgos_calcular($pdo);

    gob_setting_set('seed.gobi', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_ia seed] ' . $e->getMessage());
}
