<?php
/**
 * NEX Obras · gob_base — seed de PREVIEW (solo SQLite del harness /workspace).
 * Idempotente: guard por clave 'seed.base' en gob_settings.
 *
 * Contrato de la suite: este seed asegura los clientes core demo y publica sus
 * ids en gob_settings (seed.cliente_a_id / _b_ / _c_) para que los seeds de los
 * módulos hermanos referencien SIEMPRE los mismos clientes.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.base') !== null) return; // ya sembrado

    // ── Empresa demo (membretes, PDF, portal) ───────────────────────────────
    $empresa = [
        'gob_empresa_nombre'    => ['Construcciones Dehesa SL', 'empresa'],
        'gob_empresa_cif'       => ['B91723044', 'empresa'],
        'gob_empresa_direccion' => ['Pol. Ind. La Dehesa, nave 12 · 41500 Alcalá de Guadaíra (Sevilla)', 'empresa'],
        'gob_empresa_telefono'  => ['954 100 200', 'empresa'],
        'gob_empresa_email'     => ['oficina@construccionesdehesa.es', 'empresa'],
        'gob_condiciones_comerciales' => ["Presupuesto válido 30 días. Forma de pago: 40% a la firma, 40% por certificaciones, 20% a la entrega.", 'empresa'],
        'gob_textos_legales'    => ['Inscrita en el R.M. de Sevilla. IVA no incluido salvo indicación expresa. Garantías conforme a la LOE 38/1999.', 'empresa'],
        // Parámetros del motor (los leen presupuestos/obras vía gob_setting_get)
        'gob_gg_pct_def'        => ['13', 'parametros'],
        'gob_bi_pct_def'        => ['6', 'parametros'],
        'gob_indirectos_pct_def'=> ['3', 'parametros'],
        'gob_umbral_desviacion' => ['10', 'parametros'],
        'gob_iva_def'           => ['21', 'parametros'],
        'gob_dias_alerta'       => ['30', 'parametros'],
    ];
    foreach ($empresa as $clave => [$valor, $grupo]) {
        if (gob_setting_get($clave) === null) gob_setting_set($clave, $valor, $grupo);
    }

    // ── Clientes core demo (compartidos por TODA la suite) ──────────────────
    gob_clients_ensure_columns();
    $clientes = [
        'a' => ['Comunidad de Propietarios Edificio Guadalquivir', 'H41998877', 'Sevilla capital', 'administracion@cpguadalquivir.es', '954 220 110'],
        'b' => ['Promociones Aljarafe 2030 SL', 'B90455123', 'Aljarafe', 'obras@aljarafe2030.es', '955 760 430'],
        'c' => ['María Luisa Ortega Ramos', '28744561K', 'Dos Hermanas', 'ml.ortega@gmail.com', '600 111 222'],
    ];
    foreach ($clientes as $k => [$nombre, $nif, $zona, $email, $tel]) {
        $st = $pdo->prepare('SELECT id FROM clients WHERE nif = ? OR name = ? LIMIT 1');
        $st->execute([$nif, $nombre]);
        $id = (int)$st->fetchColumn();
        if (!$id) {
            $cols = ['name' => $nombre, 'nif' => $nif, 'zona' => $zona];
            foreach (['email' => $email, 'phone' => $tel] as $c => $v) {
                if (gob_column_exists($pdo, 'clients', $c)) $cols[$c] = $v;
            }
            $pdo->prepare('INSERT INTO clients (' . implode(',', array_keys($cols)) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')
                ->execute(array_values($cols));
            $id = (int)$pdo->lastInsertId();
        }
        gob_setting_set('seed.cliente_' . $k . '_id', (string)$id, 'seed');
    }

    // ── Notificaciones demo ─────────────────────────────────────────────────
    $pdo->prepare('INSERT INTO gob_notificaciones (user_id, tipo, titulo, mensaje, link) VALUES (1, ?, ?, ?, ?)')
        ->execute(['info', 'Suite NEX Obras instalada', 'El módulo base está configurado. Instala el resto de módulos de la suite para activar sus paneles.', 'router.php?view=gobc_config']);

    gob_setting_set('seed.base', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_base seed] ' . $e->getMessage());
}
