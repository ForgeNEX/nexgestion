<?php
/**
 * Endpoint público de demostración.
 * Se sirve via alias configurado en Configuracion > Modulos.
 */

if (!($GLOBALS['pdo'] ?? null) instanceof PDO && !isset($pdo)) {
    require_once dirname(__DIR__, 3) . '/db.php';
}
if (!function_exists('s') || !function_exists('app_require_same_origin_for_public_write')) {
    require_once dirname(__DIR__, 3) . '/helpers.php';
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}
$message = '';
$error = '';

if ($method === 'POST') {
    app_require_same_origin_for_public_write('html');
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $note = trim((string) ($_POST['note'] ?? ''));

    if ($name === '' || $email === '') {
        $error = 'Nombre y correo son obligatorios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Correo invalido.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO mod_prueba_public_cta (name, email, note, created_at) VALUES (:name, :email, :note, CURRENT_TIMESTAMP)');
            $stmt->execute([
                ':name' => mb_substr($name, 0, 120),
                ':email' => mb_substr(strtolower($email), 0, 190),
                ':note' => $note !== '' ? mb_substr($note, 0, 1200) : null,
            ]);
            $message = 'Solicitud recibida correctamente.';
        } catch (Throwable $e) {
            error_log('clientes_peludos landing error: ' . $e->getMessage());
            $error = 'No se pudo guardar la solicitud.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Demo Clientes Peludos</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 0; background: #f5f6f8; color: #1f2937; }
    .wrap { max-width: 860px; margin: 0 auto; padding: 28px 16px; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; }
    .hero { margin-bottom: 18px; }
    .hero h1 { margin: 0 0 8px; font-size: 34px; }
    .hero p { margin: 0; color: #4b5563; }
    label { display:block; font-size: 13px; margin: 10px 0 6px; color: #6b7280; }
    input, textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 8px; padding: 10px; font-size: 14px; box-sizing: border-box; }
    button { margin-top: 12px; background: #2563eb; color: #fff; border: 0; border-radius: 8px; padding: 10px 14px; cursor: pointer; }
    .ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; border-radius: 8px; padding: 10px; margin-bottom: 12px; }
    .err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 8px; padding: 10px; margin-bottom: 12px; }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="card">
      <div class="hero">
        <h1>Landing Pública de Demo</h1>
        <p>Este endpoint prueba <code>public_endpoints</code> + alias + guardado CTA en tabla de modulo.</p>
      </div>

      <?php if ($message !== ''): ?><div class="ok"><?php echo s($message); ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="err"><?php echo s($error); ?></div><?php endif; ?>

      <form method="post">
        <label>Nombre</label>
        <input type="text" name="name" required maxlength="120">
        <label>Correo</label>
        <input type="email" name="email" required maxlength="190">
        <label>Mensaje (opcional)</label>
        <textarea name="note" rows="4" maxlength="1200"></textarea>
        <button type="submit">Enviar CTA</button>
      </form>
    </div>
  </div>
</body>
</html>
