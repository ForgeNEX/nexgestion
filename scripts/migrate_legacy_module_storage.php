<?php
/**
 * Copia datos heredados de modules/<slug>/{storage,uploads} a uploads/media.
 *
 * Ejecutar ANTES de actualizar una imagen/release que pueda reemplazar
 * modules/. Por seguridad el modo por defecto solo informa; use --apply para
 * copiar. Es idempotente y no borra los originales.
 */

$root = dirname(__DIR__);
$apply = in_array('--apply', $argv, true);
$modulesDir = $root . '/modules';
$copied = 0;
$errors = [];

/** @return bool */
$copyTree = static function (string $source, string $target) use (&$copyTree, &$copied, &$errors, $apply): bool {
    if (!is_dir($source)) {
        return true;
    }
    if (!$apply) {
        echo '[dry-run] ' . $source . ' -> ' . $target . "\n";
        return true;
    }
    if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
        $errors[] = 'No se pudo crear ' . $target;
        return false;
    }
    $items = scandir($source);
    if ($items === false) {
        $errors[] = 'No se pudo leer ' . $source;
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $from = $source . DIRECTORY_SEPARATOR . $item;
        $to = $target . DIRECTORY_SEPARATOR . $item;
        if (is_dir($from)) {
            if (!$copyTree($from, $to)) return false;
        } elseif (!is_file($to)) {
            if (!@copy($from, $to)) {
                $errors[] = 'No se pudo copiar ' . $from;
                return false;
            }
            $copied++;
        }
    }
    return true;
};

foreach (glob($modulesDir . '/*', GLOB_ONLYDIR) ?: [] as $modulePath) {
    $slug = basename($modulePath);
    if (!preg_match('/^[a-z][a-z0-9_]{1,79}$/', $slug)) continue;
    $targetBase = $root . '/uploads/media/' . $slug;
    $copyTree($modulePath . '/storage', $targetBase);
    $copyTree($modulePath . '/uploads', $targetBase . '/uploads');
}

if ($errors !== []) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo $apply ? "Migración completada: {$copied} archivo(s) copiado(s).\n" : "Dry-run correcto. Ejecuta con --apply antes de actualizar el core.\n";
