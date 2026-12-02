<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/modules/peluqueria_canina/actions/_schema.php';

peluqueria_canina_ensure_schema($pdo);

$token = trim((string) ($_GET['t'] ?? $_POST['t'] ?? ''));
$error = '';
$ok = '';
$pet = null;

if ($token === '' || !preg_match('/^[a-f0-9]{20,80}$/', $token)) {
    $error = 'Enlace público inválido.';
} else {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'mark_out') {
            $up = $pdo->prepare("
                UPDATE peluqueria_canina_perros
                SET en_peluqueria = 0,
                    estado = 'finalizado',
                    updated_at = CURRENT_TIMESTAMP
                WHERE public_token = :token
            ");
            $up->execute([':token' => $token]);
            if ($up->rowCount() > 0) {
                $ok = 'Salida marcada correctamente.';
            }
        }

        $st = $pdo->prepare("
            SELECT p.*, c.name AS client_name, c.phone AS client_phone, c.email AS client_email
            FROM peluqueria_canina_perros p
            LEFT JOIN clients c ON c.id = p.cliente_id
            WHERE p.public_token = :token
            LIMIT 1
        ");
        $st->execute([':token' => $token]);
        $pet = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$pet) {
            $error = 'Mascota no encontrada para este enlace.';
        }
    } catch (Throwable $e) {
        $error = 'No se pudo cargar el perfil público.';
    }
}

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Peluquería Canina · Perfil</title>
    <style>
        body{font-family:Arial,sans-serif;background:#f5f6fb;margin:0;padding:20px;color:#1a1c22}
        .card{max-width:780px;margin:0 auto;background:#fff;border:1px solid #ddd;border-radius:12px;padding:18px}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        .label{font-size:12px;color:#667}
        .value{font-size:15px;font-weight:600}
        .full{grid-column:1 / -1}
        .btn{padding:10px 14px;border-radius:8px;border:1px solid #d55;background:#fff;color:#b11;font-weight:700;cursor:pointer}
        .ok{background:#e9f9ef;border:1px solid #9fd3af;padding:10px;border-radius:8px;margin-bottom:10px}
        .err{background:#fdecec;border:1px solid #e4a4a4;padding:10px;border-radius:8px;margin-bottom:10px}
        @media (max-width:720px){.grid{grid-template-columns:1fr}}
    </style>
</head>
<body>
    <div class="card">
        <h2>Perfil Público de Mascota</h2>
        <?php if ($ok !== ''): ?><div class="ok"><?php echo e($ok); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="err"><?php echo e($error); ?></div><?php endif; ?>
        <?php if ($pet): ?>
            <div class="grid">
                <div><div class="label">Mascota</div><div class="value"><?php echo e((string) ($pet['nombre'] ?? '')); ?></div></div>
                <div><div class="label">Estado</div><div class="value"><?php echo e((string) ((((int) ($pet['en_peluqueria'] ?? 0) === 1) ? ($pet['estado'] ?? 'en proceso') : 'fuera'))); ?></div></div>
                <div><div class="label">Tamaño</div><div class="value"><?php echo e((string) ($pet['tamano'] ?? '')); ?></div></div>
                <div><div class="label">Tipo de pelo</div><div class="value"><?php echo e((string) ($pet['tipo_pelo'] ?? '')); ?></div></div>
                <div class="full"><div class="label">Alergias</div><div class="value"><?php echo e((string) ($pet['alergias'] ?? 'Sin registro')); ?></div></div>
                <div class="full"><div class="label">Preferencias</div><div class="value"><?php echo e((string) ($pet['preferencias'] ?? 'Sin registro')); ?></div></div>
                <div><div class="label">Dueño</div><div class="value"><?php echo e((string) ($pet['client_name'] ?? '')); ?></div></div>
                <div><div class="label">Teléfono</div><div class="value"><?php $ph=(string)($pet['client_phone']??''); if($ph!==''){?><a href="tel:<?php echo e($ph); ?>"><?php echo e($ph); ?></a><?php } else { echo 'Sin teléfono'; } ?></div></div>
            </div>

            <?php if ((int) ($pet['en_peluqueria'] ?? 0) === 1): ?>
                <form method="post" style="margin-top:16px;">
                    <input type="hidden" name="t" value="<?php echo e($token); ?>">
                    <input type="hidden" name="action" value="mark_out">
                    <button type="submit" class="btn">Marcar salida</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
