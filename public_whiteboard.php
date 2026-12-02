<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$token = trim((string) ($_GET['t'] ?? ''));
$error = '';
$board = null;

if ($token === '' || !preg_match('/^[a-zA-Z0-9_-]{24,128}$/', $token)) {
    $error = 'Enlace inválido.';
} else {
    try {
        $stmt = $pdo->prepare("
            SELECT w.id, w.title, w.scene_json
            FROM core_whiteboard_public_links l
            INNER JOIN core_whiteboards w ON w.id = l.whiteboard_id
            WHERE l.token = :token
              AND l.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([':token' => $token]);
        $board = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$board) {
            $error = 'El enlace ha caducado o fue revocado.';
        }
    } catch (Throwable $e) {
        $error = 'No se pudo cargar el tablero.';
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars((string) ($board['title'] ?? 'Tablero'), ENT_QUOTES, 'UTF-8'); ?> · Vista pública</title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/js/whiteboards-excalidraw.bundle.css?v=9')); ?>">
    <style>
        html,body{margin:0;padding:0;height:100%;background:#f5f6fb;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
        .top{height:52px;display:flex;align-items:center;justify-content:space-between;padding:0 14px;border-bottom:1px solid rgba(148,163,184,.28);background:#fff}
        .title{font-size:14px;font-weight:700;color:#0f172a}
        .badge{font-size:11px;color:#475569;border:1px solid rgba(148,163,184,.35);border-radius:999px;padding:5px 10px;background:#fff}
        .root{position:fixed;left:0;right:0;top:53px;bottom:0}
        .err{margin:16px;padding:12px 14px;border-radius:10px;background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
    </style>
</head>
<body>
    <div class="top">
        <div class="title"><?php echo htmlspecialchars((string) ($board['title'] ?? 'Tablero'), ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="badge">Solo lectura</div>
    </div>
    <?php if ($error !== ''): ?>
        <div class="err"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php else: ?>
        <div id="wb-public-root" class="root"></div>
        <script>
            window.EXCALIDRAW_ASSET_PATH = <?php echo json_encode(app_path('assets/js/')); ?>;
            window.__WB_LIBRARIES__ = [];
            window.__WB_PUBLIC_SCENE__ = <?php echo json_encode((string) ($board['scene_json'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            window.__WB_PUBLIC_TITLE__ = <?php echo json_encode((string) ($board['title'] ?? '')); ?>;
        </script>
        <script src="<?php echo s(app_asset_url('assets/js/whiteboards-excalidraw.bundle.js?v=9')); ?>"></script>
        <script>
            (function(){
                var raw = window.__WB_PUBLIC_SCENE__ || '';
                var parsed = null;
                try { parsed = raw ? JSON.parse(raw) : null; } catch (_) { parsed = null; }
                if (window.WhiteboardsExcalidraw) {
                    window.WhiteboardsExcalidraw.mount(document.getElementById('wb-public-root'), {
                        initialScene: parsed,
                        initialTitle: window.__WB_PUBLIC_TITLE__ || '',
                        initialBoardId: 0,
                        viewOnly: true,
                        onExit: function(){},
                        onSave: async function(){ return { ok: true, id: 0 }; }
                    });
                }
            })();
        </script>
    <?php endif; ?>
</body>
</html>
