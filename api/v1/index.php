<?php
declare(strict_types=1);
// Compatibilidad: cualquier acceso directo a /api/v1 debe delegar en el
// entrypoint REST oficial del core, no en router.php/public_alias.
require __DIR__ . '/../index.php';
