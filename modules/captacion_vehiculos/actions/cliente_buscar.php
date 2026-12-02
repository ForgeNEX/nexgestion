<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · cliente_buscar.
 *
 * Autocompletado de contactos del CRM para vincular el propietario de una
 * captación con la ficha de Clientes (BUILD_SPEC §3.5). Busca por nombre,
 * teléfono (comparando SIEMPRE con cv_norm_tel, así «+34 600 11 22 33» y
 * «600112233» son el mismo número) o email, y devuelve hasta 10 resultados.
 *
 * Se adapta a las columnas REALES de `clients`: el esquema del core cambia
 * entre instalaciones, así que primero se inspeccionan y solo se consultan las
 * que existen.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.ver'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

// Las columnas reales de `clients` (y su tipo) las resuelve cv_clients_schema()
// de dominio.php: una sola lectura del esquema para todo el módulo.

$q = trim((string)($_GET['q'] ?? ($_POST['q'] ?? '')));
if ($q === '' || mb_strlen($q) < 2) {
    return cv_action_respond(['ok' => true, 'results' => [], 'total' => 0]);
}

$colName  = cv_clients_col(['name', 'nombre', 'razon_social', 'full_name']);
$colEmail = cv_clients_col(['email', 'correo', 'mail']);
$colNif   = cv_clients_col(['nif', 'cif', 'dni', 'tax_id']);
$colsTel  = cv_clients_cols_tel();

if ($colName === null) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La tabla de Clientes del CRM no tiene una columna de nombre reconocible.']);
}

$qTel  = cv_norm_tel($q);
$like  = '%' . $q . '%';
$where = []; $params = [];
$where[] = $colName . ' LIKE ?'; $params[] = $like;
if ($colEmail !== null) { $where[] = $colEmail . ' LIKE ?'; $params[] = $like; }
if ($colNif   !== null) { $where[] = $colNif   . ' LIKE ?'; $params[] = $like; }
foreach ($colsTel as $ct) { $where[] = $ct . ' LIKE ?'; $params[] = '%' . preg_replace('/\D+/', '', $q) . '%'; }

try {
    $st = $pdo->prepare('SELECT * FROM clients WHERE ' . implode(' OR ', $where) . ' ORDER BY ' . $colName . ' LIMIT 200');
    $st->execute($params);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo consultar la tabla de Clientes del CRM.']);
}

// El LIKE por dígitos no encuentra los teléfonos guardados con separadores
// («600 145 872»): si lo tecleado es un número, se pregunta también al buscador
// por teléfono normalizado, que sí los caza.
if (strlen($qTel) >= 6) {
    $porTel = cv_cliente_por_telefono($q);
    if ($porTel && (int)($porTel['id'] ?? 0) > 0) {
        $ya = false;
        foreach ($filas as $f) { if ((int)($f['id'] ?? 0) === (int)$porTel['id']) { $ya = true; break; } }
        if (!$ya) array_unshift($filas, $porTel);
    }
}

// El LIKE de teléfono es solo un prefiltro barato: la coincidencia buena se
// decide con los números normalizados (sin prefijos, espacios ni guiones).
$out = [];
foreach ($filas as $f) {
    $tel = ''; $telMatch = false;
    foreach ($colsTel as $ct) {
        $v = (string)($f[$ct] ?? '');
        if ($v === '') continue;
        if ($tel === '') $tel = $v;
        if ($qTel !== '' && strlen($qTel) >= 6 && cv_norm_tel($v) === $qTel) { $telMatch = true; $tel = $v; }
    }
    // El nombre puede venir partido en nombre + apellidos según la instalación.
    $nombre = cv_client_nombre_fila($f);
    if ($nombre === '') $nombre = (string)($f[$colName] ?? '');
    $email  = $colEmail !== null ? (string)($f[$colEmail] ?? '') : '';
    $nif    = $colNif   !== null ? (string)($f[$colNif] ?? '')   : '';
    $coincide = $telMatch
        || stripos($nombre, $q) !== false
        || ($email !== '' && stripos($email, $q) !== false)
        || ($nif !== '' && stripos($nif, $q) !== false);
    if (!$coincide) continue;
    $out[] = [
        'id'       => (int)($f['id'] ?? 0),
        'nombre'   => $nombre,
        'telefono' => $tel,
        'email'    => $email,
        'nif'      => $nif,
        'exacto'   => $telMatch,
        // Ficha del cliente (no el listado): fuente única en cv_cliente_url().
        'url'         => cv_cliente_url((int)($f['id'] ?? 0)),
        'cliente_url' => cv_cliente_url((int)($f['id'] ?? 0)),
    ];
    if (count($out) >= 10 && !$telMatch) break;
}

// Los teléfonos idénticos primero: son la coincidencia fuerte.
usort($out, fn($a, $b) => ($b['exacto'] <=> $a['exacto']) ?: strcasecmp($a['nombre'], $b['nombre']));
$out = array_slice($out, 0, 10);

return cv_action_respond(['ok' => true, 'results' => $out, 'total' => count($out)]);
