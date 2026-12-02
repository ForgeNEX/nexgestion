<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['page_id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
if ($pageId <= 0) {
    return ['ok' => false, 'error' => 'Página inválida para adjuntos.'];
}
if (!isset($_FILES['attachments'])) {
    return ['ok' => false, 'error' => 'No se recibió ningún adjunto.'];
}

$files = $_FILES['attachments'];
$storedCount = 0;
$errors = [];

$normalizeFiles = [];
if (is_array($files['name'] ?? null)) {
    $names = $files['name'];
    $tmpNames = $files['tmp_name'] ?? [];
    $sizes = $files['size'] ?? [];
    $errorsRaw = $files['error'] ?? [];
    for ($i = 0, $len = count($names); $i < $len; $i++) {
        $normalizeFiles[] = [
            'name' => $names[$i] ?? '',
            'tmp_name' => $tmpNames[$i] ?? '',
            'size' => $sizes[$i] ?? 0,
            'error' => $errorsRaw[$i] ?? UPLOAD_ERR_NO_FILE,
        ];
    }
} else {
    $normalizeFiles[] = $files;
}

foreach ($normalizeFiles as $file) {
    $result = knowledge_store_uploaded_attachment($pdo, dirname(__DIR__, 2), $pageId, $file, $currentUserId);
    if ($result['ok'] ?? false) {
        $storedCount++;
    } else {
        $errors[] = (string) ($result['error'] ?? 'Error de adjunto.');
    }
}

if ($storedCount <= 0) {
    return ['ok' => false, 'error' => $errors[0] ?? 'No se pudo subir ningún adjunto.'];
}

return [
    'ok' => true,
    'error' => $errors === [] ? null : implode(' ', array_unique($errors)),
];

