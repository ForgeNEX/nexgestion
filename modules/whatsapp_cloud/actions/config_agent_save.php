<?php
/**
 * whatsapp · Alta / edición de un agente del módulo (upsert portable sobre wa_agentes).
 * POST usuario_id, rol (admin|agente|lectura), ve_todas (0/1), activo (0/1).
 * Nunca deja el módulo sin ningún administrador activo.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_configuracion.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

try {
    $totalAgentes = (int) $pdo->query('SELECT COUNT(*) FROM wa_agentes')->fetchColumn();
} catch (Throwable $e) { $totalAgentes = 0; }
$agenteActual = wa_current_agent($pdo, wa_current_user_id());
if ($totalAgentes > 0 && $agenteActual['rol'] !== 'admin') {
    return ['ok' => false, 'error' => 'Solo los administradores del módulo pueden gestionar agentes.'];
}

$usuarioId = (int) ($_POST['usuario_id'] ?? 0);
$rol = strtolower(trim((string) ($_POST['rol'] ?? 'agente')));
$veTodas = (string) ($_POST['ve_todas'] ?? '0') === '1' ? 1 : 0;
$activo = (string) ($_POST['activo'] ?? '1') === '0' ? 0 : 1;

if ($usuarioId <= 0) { return ['ok' => false, 'error' => 'Selecciona un usuario.']; }
if (!in_array($rol, ['admin', 'agente', 'lectura'], true)) {
    return ['ok' => false, 'error' => 'Rol no válido. Usa Administrador, Agente o Solo lectura.'];
}
// Primer arranque: el único alta permitido es el propio usuario como administrador.
if ($totalAgentes === 0 && $agenteActual['rol'] !== 'admin') {
    $yo = wa_current_user_id();
    if ($usuarioId !== $yo || $rol !== 'admin' || $activo !== 1) {
        return ['ok' => false, 'error' => 'Primer arranque: regístrate a ti mismo como administrador antes de añadir otros agentes.'];
    }
}
// Los administradores siempre ven todas las conversaciones.
if ($rol === 'admin') { $veTodas = 1; }

// Comprobar que el usuario existe en el core (si la tabla users está disponible).
$nombreUsuario = null;
try {
    $st = $pdo->prepare('SELECT name FROM users WHERE id = ?');
    $st->execute([$usuarioId]);
    $fila = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fila) { return ['ok' => false, 'error' => 'El usuario indicado no existe.']; }
    $nombreUsuario = (string) ($fila['name'] ?? '');
} catch (Throwable $e) {
    $nombreUsuario = null; // sin tabla users accesible: no se bloquea el alta.
}

try {
    $pdo->beginTransaction();

    $st = $pdo->prepare('SELECT id FROM wa_agentes WHERE usuario_id = ?');
    $st->execute([$usuarioId]);
    $existente = (int) $st->fetchColumn();
    $creado = false;
    if ($existente > 0) {
        $pdo->prepare('UPDATE wa_agentes SET rol = ?, ve_todas = ?, activo = ? WHERE id = ?')
            ->execute([$rol, $veTodas, $activo, $existente]);
    } else {
        $pdo->prepare('INSERT INTO wa_agentes (usuario_id, rol, ve_todas, activo, creado_en) VALUES (?, ?, ?, ?, ?)')
            ->execute([$usuarioId, $rol, $veTodas, $activo, date('Y-m-d H:i:s')]);
        $creado = true;
    }

    $adminsActivos = (int) $pdo->query("SELECT COUNT(*) FROM wa_agentes WHERE rol = 'admin' AND activo = 1")->fetchColumn();
    if ($adminsActivos === 0) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se puede guardar: el módulo se quedaría sin ningún administrador activo. Nombra antes a otro administrador.'];
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo guardar el agente: ' . $e->getMessage()];
}

$etiquetaRol = ['admin' => 'Administrador', 'agente' => 'Agente', 'lectura' => 'Solo lectura'][$rol];
$quien = $nombreUsuario !== null && $nombreUsuario !== '' ? $nombreUsuario : ('usuario #' . $usuarioId);
return [
    'ok' => true,
    'mensaje' => ($creado ? 'Agente añadido: ' : 'Agente actualizado: ') . $quien . ' (' . $etiquetaRol . ').',
    'usuario_id' => $usuarioId,
    'rol' => $rol,
    've_todas' => $veTodas,
    'activo' => $activo,
    'creado' => $creado,
];
