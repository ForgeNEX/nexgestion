<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/proposals/public/view.php
/** @var PDO $pdo */

if (!($GLOBALS['pdo'] ?? null) instanceof PDO && !isset($pdo)) {
    require_once dirname(__DIR__, 3) . '/db.php';
}
if (!function_exists('app_require_same_origin_for_public_write') || !function_exists('app_path')) {
    require_once dirname(__DIR__, 3) . '/helpers.php';
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$id = $_GET['id'] ?? '';
if (empty($id)) {
    die("Enlace inválido o propuesta no encontrada.");
}

$stmt = $pdo->prepare("SELECT * FROM proposals WHERE proposal_id = ?");
$stmt->execute([$id]);
$prop = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$prop) {
    die("Propuesta no encontrada en el sistema.");
}

// Lógica de Aceptación / Rechazo
if ($method === 'POST' && isset($_POST['action'])) {
    app_require_same_origin_for_public_write('html');
    $newStatus = $_POST['action'] === 'accept' ? 'accepted' : ($_POST['action'] === 'reject' ? 'rejected' : $prop['status']);
    
    if ($newStatus !== $prop['status']) {
        $stmtUpd = $pdo->prepare("UPDATE proposals SET status = ? WHERE proposal_id = ?");
        $stmtUpd->execute([$newStatus, $id]);
        $prop['status'] = $newStatus;
        
        // Aquí podrías disparar notificaciones internas en el futuro si lo necesitas.
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Propuesta - <?php echo htmlspecialchars($prop['proposal_id']); ?></title>
    <link rel="stylesheet" href="<?php echo app_path('assets/css/compiled.css'); ?>">
    <style>
        /* Asegurar que el contenido interno se muestre bien */
        .proposal-wrapper img { max-width: 100%; height: auto; }
    </style>
</head>
<body class="bg-slate-100 min-h-screen flex flex-col items-center">
    
    <?php if ($prop['status'] === 'sent' || $prop['status'] === 'reviewing'): ?>
    <div class="fixed top-0 left-0 right-0 bg-white shadow-lg border-b border-gray-200 z-50 p-4 flex justify-between items-center max-w-5xl mx-auto rounded-b-xl">
        <div>
            <div class="text-xs text-gray-500 font-mono uppercase tracking-widest">Estado</div>
            <div class="text-sm text-indigo-700 font-bold">Pendiente de resolución</div>
        </div>
        <form method="POST" class="flex gap-3">
            <button type="submit" name="action" value="reject" class="px-5 py-2.5 border-2 border-red-500 text-red-600 rounded-md hover:bg-red-50 font-bold text-sm transition" onclick="return confirm('¿Confirmas que deseas rechazar esta propuesta?')">Rechazar</button>
            <button type="submit" name="action" value="accept" class="px-5 py-2.5 bg-green-600 text-white rounded-md hover:bg-green-700 font-bold text-sm shadow transition">Aceptar Propuesta</button>
        </form>
    </div>
    <div class="pt-28 pb-12 w-full flex justify-center">
    <?php else: ?>
    <div class="pt-12 pb-12 w-full flex justify-center flex-col items-center gap-6">
        <?php if ($prop['status'] === 'accepted'): ?>
            <div class="bg-green-100 text-green-800 border-2 border-green-400 px-8 py-4 rounded-xl font-bold flex items-center gap-3 shadow-md">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                Esta propuesta fue aprobada. ¡Gracias por confiar en nosotros!
            </div>
        <?php elseif ($prop['status'] === 'rejected'): ?>
            <div class="bg-red-100 text-red-800 border-2 border-red-400 px-8 py-4 rounded-xl font-bold flex items-center gap-3 shadow-md">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                Esta propuesta ha sido declinada.
            </div>
        <?php endif; ?>
    <?php endif; ?>
    
        <div class="bg-white shadow-2xl overflow-hidden max-w-[800px] w-full border border-gray-300 proposal-wrapper">
            <?php echo $prop['content_html']; ?>
        </div>
    </div>
    
</body>
</html>
