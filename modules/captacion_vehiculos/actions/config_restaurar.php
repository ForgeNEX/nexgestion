<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · config_restaurar.
 *
 * Devuelve la configuración del módulo a como venía de fábrica: borra la
 * configuración personalizada (campos, bloques, pestañas, opciones, checklist y
 * ajustes) y vuelve a sembrar los maestros ejecutando los INSERT del fichero de
 * instalación del motor en uso (db/install.mysql.sql o db/install.sqlite.sql).
 * Los campos de sistema los repone cv_campos_sync() a partir de su definición
 * maestra.
 *
 * NO toca datos de negocio: captaciones, contactos, notas, fotos, documentos
 * subidos, auditoría ni perfiles guardados quedan intactos. Los valores de los
 * campos personalizados (cv_valores) sí se eliminan, porque sus definiciones
 * desaparecen.
 *
 * Exige confirmación explícita (`confirmar=1`).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo = $GLOBALS['pdo'];

if (empty($_POST['confirmar'])) {
    return cv_action_respond([
        'ok'                    => false,
        'type'                  => 'warning',
        'requiere_confirmacion' => true,
        'msg'                   => 'Se borrará toda la configuración personalizada (campos, bloques, pestañas, desplegables, '
                                 . 'checklist y ajustes) y se volverán a sembrar los valores de fábrica. Las captaciones y su '
                                 . 'historial NO se tocan.',
    ]);
}

// 1) Fotografía de lo que había, para el registro de configuración.
$antes = [];
foreach (['cv_campos', 'cv_bloques', 'cv_pestanas', 'cv_opciones', 'cv_doc_items', 'cv_settings'] as $t) {
    try { $antes[$t] = (int)$pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn(); }
    catch (Throwable $e) { $antes[$t] = 0; }
}

// 2) Fichero de instalación del motor en uso.
$sqlFile = dirname(__DIR__) . '/db/' . (cv_is_mysql($pdo) ? 'install.mysql.sql' : 'install.sqlite.sql');
if (!is_file($sqlFile)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se encuentra el fichero de instalación del módulo (' . basename($sqlFile) . '), así que no se pueden reponer los maestros.']);
}
$sql = (string)file_get_contents($sqlFile);
// Fuera los comentarios de línea: si se quedan pegados a la sentencia siguiente,
// el troceo por «;» produce fragmentos que empiezan por «--» y se descartarían.
$sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;

$inserts = [];
$clavesAjuste = [];
foreach (explode(';', $sql) as $chunk) {
    $chunk = trim($chunk);
    if ($chunk === '') continue;
    if (stripos($chunk, 'INSERT') !== 0) continue;   // CREATE TABLE/INDEX: las tablas ya existen
    $inserts[] = $chunk;
    // De la siembra de cv_settings se extraen SOLO las claves de fábrica: son
    // las únicas que se borran de esa tabla (hay marcas internas —semilla del
    // preview, secreto de tokens de duplicado, borradores— que no son
    // configuración del usuario y no deben desaparecer).
    if (stripos($chunk, 'cv_settings') !== false && preg_match_all("/\(\s*'([^']+)'\s*,/", $chunk, $m)) {
        foreach ($m[1] as $k) $clavesAjuste[] = $k;
    }
}
$clavesAjuste = array_values(array_unique($clavesAjuste));
if (!$inserts) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El fichero de instalación no contiene sentencias de siembra: se ha cancelado la restauración para no dejar el módulo sin maestros.']);
}

// 3) Borrado de la configuración personalizada y siembra.
$errores = [];
try {
    $pdo->beginTransaction();
    foreach (['cv_valores', 'cv_campos', 'cv_bloques', 'cv_pestanas', 'cv_opciones', 'cv_doc_items'] as $t) {
        try { $pdo->exec('DELETE FROM ' . $t); }
        catch (Throwable $e) { $errores[] = $t . ': ' . $e->getMessage(); }
    }
    if ($clavesAjuste) {
        try {
            $pdo->prepare('DELETE FROM cv_settings WHERE clave IN (' . implode(',', array_fill(0, count($clavesAjuste), '?')) . ')')
                ->execute($clavesAjuste);
        } catch (Throwable $e) { $errores[] = 'cv_settings: ' . $e->getMessage(); }
    }
    foreach ($inserts as $stmt) {
        try { $pdo->exec($stmt); }
        catch (Throwable $e) { $errores[] = substr(preg_replace('/\s+/', ' ', $stmt) ?? '', 0, 60) . '… ' . $e->getMessage(); }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo restaurar la configuración: ' . $e->getMessage()]);
}

// 4) Los campos de sistema se reponen desde su definición maestra. No se delega
//    en cv_campos_sync(): esa función lleva un guard estático «ya lo hice» que
//    en esta misma petición ya se ha consumido (la vista lee cv_campos()), así
//    que dejaría la tabla vacía hasta la siguiente petición.
cv_campos_reset();
try {
    $ins = $pdo->prepare('INSERT INTO cv_campos
        (bloque, clave, etiqueta, tipo, obligatorio, valor_defecto, ayuda, validaciones, lista, relacion,
         formula, orden, oculto, en_tabla, filtrable, exportable, es_sistema, protegido, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $sel = $pdo->prepare('SELECT COUNT(*) FROM cv_campos WHERE clave = ?');
    foreach (cv_campos_sistema() as $clave => $d) {
        $sel->execute([$clave]);
        if ((int)$sel->fetchColumn() > 0) continue;
        $ins->execute([
            $d['bloque'], $clave, $d['etiqueta'], $d['tipo'], $d['obligatorio'], null, $d['ayuda'], null,
            $d['lista'], $d['relacion'], null, $d['orden'], 0, $d['en_tabla'], $d['filtrable'],
            $d['exportable'], 1, $d['protegido'], cv_now(),
        ]);
    }
} catch (Throwable $e) {
    $errores[] = 'cv_campos: ' . $e->getMessage();
}
cv_campos_reset();

$despues = [];
foreach (['cv_campos', 'cv_bloques', 'cv_pestanas', 'cv_opciones', 'cv_doc_items', 'cv_settings'] as $t) {
    try { $despues[$t] = (int)$pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn(); }
    catch (Throwable $e) { $despues[$t] = 0; }
}

cv_cfg_log('ajuste', 'configuracion', 'restaurar',
    'Restauración de fábrica · ' . count($inserts) . ' sentencia(s) de siembra' . ($errores ? ' · con incidencias' : ''),
    json_encode($antes), json_encode($despues));

if ($errores) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La restauración terminó con incidencias: ' . implode(' | ', array_slice($errores, 0, 3))
               . (count($errores) > 3 ? ' (+' . (count($errores) - 3) . ' más)' : '') . '. Revisa la configuración antes de seguir.']);
}

return cv_action_respond([
    'ok'      => true,
    'antes'   => $antes,
    'despues' => $despues,
    'msg'     => 'Configuración restaurada de fábrica: ' . $despues['cv_campos'] . ' campos, ' . $despues['cv_bloques']
               . ' bloques, ' . $despues['cv_pestanas'] . ' pestañas, ' . $despues['cv_opciones'] . ' opciones, '
               . $despues['cv_doc_items'] . ' documentos y ' . $despues['cv_settings'] . ' ajustes.',
]);
