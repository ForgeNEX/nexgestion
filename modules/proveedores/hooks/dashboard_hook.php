<?php
return static function (array $stats = [], array $activeWidgetIds = [], array $widgetCatalog = []): void {
    $pdo = null;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } else {
        // El core puede vivir dos o tres niveles por encima según despliegue
        foreach ([dirname(__DIR__, 2) . '/db.php', dirname(__DIR__, 3) . '/db.php'] as $dbPath) {
            if (is_file($dbPath)) {
                require_once $dbPath;
                if (isset($pdo) && $pdo instanceof PDO) {
                    $GLOBALS['pdo'] = $pdo;
                }
                break;
            }
        }
    }
    if (!($pdo instanceof PDO)) {
        return;
    }

    $activos = 0;
    $incidencias = 0;
    try {
        $st = $pdo->query("SELECT COUNT(*) FROM prov_proveedores WHERE estado = 'activo'");
        $activos = (int)($st ? $st->fetchColumn() : 0);
        // Abiertas = no terminadas (abierta/en_gestion/escalada); compatible con ENUM legacy
        $st = $pdo->query("SELECT COUNT(*) FROM prov_incidencias WHERE estado NOT IN ('resuelta','cerrada')");
        $incidencias = (int)($st ? $st->fetchColumn() : 0);
    } catch (Throwable $e) {}

    echo '<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3 flex items-center gap-4">';
    echo '<span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary"><i data-lucide="truck" class="w-4 h-4"></i></span>';
    echo '<div>';
    echo '<p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Proveedores activos</p>';
    echo '<p class="text-xl font-display font-bold text-primary">' . $activos . '</p>';
    if ($incidencias > 0) {
        echo '<p class="label-mono text-[9px] text-red-600">' . $incidencias . ' incidencia(s) abierta(s)</p>';
    }
    echo '</div>';
    echo '</div>';
};
