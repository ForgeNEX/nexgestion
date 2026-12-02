<?php
/**
 * GOOGLE BUSINESS · Acción listing_import_commit — paso final del wizard:
 * inserta las filas validadas por listing_import_preview (`rows` = JSON).
 * Revalida cuenta y duplicados contra la BD (protección de carrera) y dentro
 * del propio lote. Inserta con timestamps de PHP, deja traza gb_historial_log
 * (tipo 'sistema'), refresca gb_completitud_refresh de cada ficha y, si la
 * cuenta es manual, crea la tarea «Crear ficha en Google» (regla dura §11).
 * Devuelve gb_action_respond({ok, insertadas, omitidas, msg}).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('gb_import_norm')) {
    function gb_import_norm(string $s): string {
        $s = strtr($s, ['Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
                        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return strtolower(trim($s));
    }
}

$rows = json_decode((string)($_POST['rows'] ?? ''), true);
if (!is_array($rows) || $rows === []) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibieron filas validadas para importar.']);
}

// Cuentas vivas y fichas existentes (revalidación anti-carrera)
$cuentas = [];
foreach ($pdo->query('SELECT id, nombre, metodo FROM gb_cuentas WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
    $cuentas[(int)$c['id']] = $c;
}
$enBd = [];
foreach ($pdo->query('SELECT cuenta_id, nombre FROM gb_listings WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $l) {
    $enBd[(int)$l['cuenta_id'] . '|' . gb_import_norm((string)$l['nombre'])] = true;
}
$estadosCat = gb_estados_listing();

$now = date('Y-m-d H:i:s');
$ins = $pdo->prepare('INSERT INTO gb_listings
        (cuenta_id, cliente_id, nombre, direccion, telefono, categoria_principal, categorias_secundarias,
         web, descripcion, atributos, zona_servicio, verificado, estado, completitud, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?)');

$insertadas = 0; $omitidas = 0; $vistas = []; $tareasManual = 0;
foreach ($rows as $r) {
    if (!is_array($r)) { $omitidas++; continue; }
    $cuentaId = (int)($r['cuenta_id'] ?? 0);
    $nombre   = trim((string)($r['nombre'] ?? ''));
    $clave    = $cuentaId . '|' . gb_import_norm($nombre);
    if ($nombre === '' || !isset($cuentas[$cuentaId]) || isset($enBd[$clave]) || isset($vistas[$clave])) {
        $omitidas++;
        continue;
    }
    $vistas[$clave] = true;

    $estado = (string)($r['estado'] ?? 'activa');
    if (!isset($estadosCat[$estado])) $estado = 'activa';
    $clienteId = (int)($r['cliente_id'] ?? 0) ?: null;
    if ($clienteId !== null) {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE id = ?');
            $st->execute([$clienteId]);
            if (!(int)$st->fetchColumn()) $clienteId = null;
        } catch (Throwable $e) { $clienteId = null; }
    }

    try {
        $ins->execute([
            $cuentaId,
            $clienteId,
            $nombre,
            trim((string)($r['direccion'] ?? '')) ?: null,
            trim((string)($r['telefono'] ?? '')) ?: null,
            trim((string)($r['categoria_principal'] ?? '')) ?: null,
            '[]',
            trim((string)($r['web'] ?? '')) ?: null,
            trim((string)($r['descripcion'] ?? '')) ?: null,
            '[]',
            trim((string)($r['zona_servicio'] ?? '')) ?: null,
            !empty($r['verificado']) ? 1 : 0,
            $estado,
            $now,
            $now,
        ]);
    } catch (Throwable $e) {
        $omitidas++;
        continue;
    }
    $lid = (int)$pdo->lastInsertId();
    $enBd[$clave] = true;
    gb_historial_log($lid, 'sistema', 'Importación', null,
        'Alta por importación CSV (fila ' . (int)($r['fila'] ?? 0) . ', negocio «' . $nombre . '»)');
    gb_completitud_refresh($lid);
    if (($cuentas[$cuentaId]['metodo'] ?? '') === 'manual') {
        gb_tarea_crear($lid, 'Crear ficha en Google · ' . $nombre,
            "La ficha se importó al CRM desde CSV pero la cuenta es de modo manual:\n- Crear la ficha en Google Business Profile con sus datos NAP\n- Completar horarios, fotos y descripción",
            'cambio', $cuentaId);
        $tareasManual++;
    }
    $insertadas++;
}

$msg = 'Importación completada: ' . $insertadas . ' ficha' . ($insertadas === 1 ? '' : 's') . ' insertada' . ($insertadas === 1 ? '' : 's')
     . ($omitidas > 0 ? ' · ' . $omitidas . ' omitida' . ($omitidas === 1 ? '' : 's') . ' (duplicadas o datos inválidos)' : '')
     . ($tareasManual > 0 ? ' · ' . $tareasManual . ' añadida' . ($tareasManual === 1 ? '' : 's') . ' a tareas pendientes (cuenta manual)' : '') . '.';

return gb_action_respond([
    'ok'         => $insertadas > 0,
    'type'       => $insertadas > 0 ? 'success' : 'error',
    'insertadas' => $insertadas,
    'omitidas'   => $omitidas,
    'msg'        => $msg,
]);
