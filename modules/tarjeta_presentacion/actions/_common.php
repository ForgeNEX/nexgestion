<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';

function tp_slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? substr($value, 0, 110) : 'tarjeta';
}

function tp_public_base_url(): string
{
    $scheme = ((string) ($_SERVER['HTTPS'] ?? '') !== '' && (string) ($_SERVER['HTTPS'] ?? '') !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['PHP_SELF'] ?? '/'))), '/');
    return $scheme . '://' . $host . ($base !== '' ? $base : '');
}

function tp_resolve_public_card_url(PDO $pdo, string $slug): string
{
    $slug = trim($slug);
    $base = tp_public_base_url();
    if ($slug === '') {
        return $base . app_public_url('tarjeta');
    }
    try {
        $stmt = $pdo->prepare("
            SELECT alias_path
            FROM public_route_aliases
            WHERE module_slug = 'tarjeta_presentacion' AND endpoint_id = 'public_card' AND is_enabled = 1
            LIMIT 1
        ");
        $stmt->execute();
        $alias = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($alias !== '') {
            return $base . app_public_url($alias, ['slug' => $slug]);
        }
    } catch (Throwable $e) {
    }
    return $base . app_public_url('tarjeta', ['slug' => $slug]);
}

function tp_qr_url(string $targetUrl): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/?size=280x280&data=' . rawurlencode($targetUrl);
}

function tp_upload_image(array $file, string $prefix): ?string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $name = (string) ($file['name'] ?? '');
    if ($tmp === '' || $name === '') {
        return null;
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        return null;
    }
    $targetDir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'tarjetas';
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0775, true);
    }
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!@move_uploaded_file($tmp, $dest)) {
        return null;
    }
    return 'uploads/tarjetas/' . $filename;
}
