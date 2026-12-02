<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_panel.gestionar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
coaching_ensure_phase_three_schema($pdo);
try {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM coaching_engagements')->fetchColumn();
    if ($count > 0) {
        return ['ok' => false, 'error' => 'Ya existen expedientes. El ejemplo solo se carga en un módulo vacío.'];
    }
    $pdo->beginTransaction();
    $engagement = $pdo->prepare(
        'INSERT INTO coaching_engagements (title, coaching_type, status, objective, coach_user_id, progress_percent, start_date, target_date, next_review_date, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
    );
    $engagement->execute([
        'Impulso personal · claridad y acción', 'personal', 'active',
        'Convertir una visión personal en hábitos y acciones sostenibles.',
        coaching_current_user_id(), 54, date('Y-m-d', strtotime('-18 days')),
        date('Y-m-d', strtotime('+72 days')), date('Y-m-d', strtotime('+7 days')),
        coaching_current_user_id(),
    ]);
    $personalId = (int) $pdo->lastInsertId();
    $engagement->execute([
        'Aceleración de negocio · foco comercial', 'empresarial', 'active',
        'Alinear al equipo con una prioridad comercial y un sistema de ejecución.',
        coaching_current_user_id(), 32, date('Y-m-d', strtotime('-9 days')),
        date('Y-m-d', strtotime('+82 days')), date('Y-m-d', strtotime('+12 days')),
        coaching_current_user_id(),
    ]);
    $businessId = (int) $pdo->lastInsertId();
    $goal = $pdo->prepare(
        'INSERT INTO coaching_goals (engagement_id, title, description, metric_label, progress_percent, status, due_date, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
    );
    $goal->execute([$personalId, 'Definir una prioridad no negociable', 'Una decisión clara para orientar la semana.', 'Claridad percibida', 70, 'active', date('Y-m-d', strtotime('+10 days')), coaching_current_user_id()]);
    $personalGoalId = (int) $pdo->lastInsertId();
    $goal->execute([$personalId, 'Crear una rutina de revisión semanal', 'Revisar avances, bloqueos y siguiente acción.', 'Semanas cumplidas', 38, 'blocked', date('Y-m-d', strtotime('+21 days')), coaching_current_user_id()]);
    $blockedGoalId = (int) $pdo->lastInsertId();
    $goal->execute([$businessId, 'Alinear la oferta principal', 'Concentrar el esfuerzo comercial en una propuesta clara.', 'Alineación del equipo', 45, 'active', date('Y-m-d', strtotime('+18 days')), coaching_current_user_id()]);
    $businessGoalId = (int) $pdo->lastInsertId();
    $goal->execute([$businessId, 'Implantar una cadencia de seguimiento', 'Revisión semanal de acciones y resultados.', 'Cadencia cumplida', 20, 'active', date('Y-m-d', strtotime('+28 days')), coaching_current_user_id()]);
    $session = $pdo->prepare(
        'INSERT INTO coaching_sessions (engagement_id, title, start_at, end_at, status, notes, created_by_user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
    );
    $session->execute([$personalId, 'Sesión de claridad y compromiso', date('Y-m-d H:i:s', strtotime('+2 days 10:00')), date('Y-m-d H:i:s', strtotime('+2 days 11:00')), 'scheduled', 'Preparar revisión de la prioridad y el primer hábito.', coaching_current_user_id()]);
    $personalSessionId = (int) $pdo->lastInsertId();
    $session->execute([$businessId, 'Revisión de foco comercial', date('Y-m-d H:i:s', strtotime('+5 days 16:00')), date('Y-m-d H:i:s', strtotime('+5 days 17:00')), 'scheduled', 'Traer datos de la última semana y bloqueos del equipo.', coaching_current_user_id()]);
    $businessSessionId = (int) $pdo->lastInsertId();
    $action = $pdo->prepare('INSERT INTO coaching_actions (engagement_id, goal_id, session_id, title, description, status, priority, due_at, owner_user_id, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $action->execute([$personalId, $personalGoalId, $personalSessionId, 'Reservar 30 minutos de revisión semanal', 'Convertir la prioridad en una cita recurrente con uno mismo.', 'pending', 'high', date('Y-m-d H:i:s', strtotime('+4 days')), coaching_current_user_id(), coaching_current_user_id()]);
    $action->execute([$personalId, $blockedGoalId, null, 'Desbloquear la rutina de revisión', 'Traer a la próxima conversación el obstáculo principal.', 'blocked', 'medium', date('Y-m-d H:i:s', strtotime('+8 days')), coaching_current_user_id(), coaching_current_user_id()]);
    $action->execute([$businessId, $businessGoalId, $businessSessionId, 'Enviar una propuesta alineada al equipo', 'Validar que todos puedan explicar la oferta principal en una frase.', 'in_progress', 'high', date('Y-m-d H:i:s', strtotime('+6 days')), coaching_current_user_id(), coaching_current_user_id()]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Datos de ejemplo cargados.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('coaching demo_seed: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar los datos de ejemplo.'];
}
