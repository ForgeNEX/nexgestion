<?php
require_once __DIR__ . '/_guard.php';
$guard = elearning_action_bootstrap(__FILE__, ['elearning_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$price = (float) ($_POST['price'] ?? 0.00);
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($title === '') {
    return ['ok' => false, 'error' => 'El título del curso es obligatorio.'];
}

try {
    // Insertamos asignando el autor al usuario que ha iniciado sesión
    $stmt = $pdo->prepare('INSERT INTO mod_elearning_courses (author_id, title, description, price, created_at) VALUES (:author_id, :title, :description, :price, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':author_id' => $userId > 0 ? $userId : null,
        ':title' => mb_substr($title, 0, 190),
        ':description' => $description !== '' ? $description : null,
        ':price' => $price,
    ]);
    return ['ok' => true, 'message' => 'Curso publicado correctamente.'];
} catch (Throwable $e) {
    error_log('elearning create_course error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error en base de datos al crear el curso.'];
}