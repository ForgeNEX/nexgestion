<?php

declare(strict_types=1);

/**
 * Todo módulo instalado encaja en el carril y el panel del shell sin que el
 * core tenga que adivinar nada.
 *
 * El reparto del sidebar es automático -lo decide
 * src/UI/ClickupSidebarCatalog::buildContextSections() a partir del
 * manifiesto- así que un módulo no «se integra»: o declara lo que hace falta,
 * o el core le pone un valor de reserva y el resultado sale genérico. Esto
 * mide justo esos cuatro puntos, que es lo que separa «aparece» de «aparece
 * bien»:
 *
 *  1. `icon` a nivel de módulo. Es el icono del pin del carril y gana sobre el
 *     de sus vistas (obtenerIconosModulos()). Sin él, el pin cae en el
 *     icon_key de la primera entrada y, si tampoco, en MODULE_GROUP_ICON.
 *  2. Que ese icono RESUELVA de verdad en App\UI\LineMdSidebarIcons. Una clave
 *     inventada no rompe nada -assignUniqueAreaIcons() reparte un glifo libre
 *     del fondo de reserva- pero el pin deja de decir lo que el módulo es.
 *  3. `title` y `order` en cada entrada de menú. Sin `order` la entrada cae en
 *     el 999 por defecto y se ordena alfabéticamente contra el resto, que es
 *     como se cuela al final de su propio grupo.
 *  4. Que el fichero de cada montaje `sidebar.main` exista. El shell descarta
 *     en silencio el montaje cuya ruta no resuelve (views/sidebar_clickup.php,
 *     filtro is_file): un mount roto no avisa, simplemente no aparece.
 *
 * No mide cuántos pines caben. El tope es
 * ClickupSidebarCatalog::RAIL_GROUP_LIMIT y el desbordamiento a «Más» es
 * estructural, no un defecto del módulo.
 */

require_once dirname(__DIR__) . '/src/UI/LineMdSidebarIcons.php';

use App\UI\LineMdSidebarIcons;

$base = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures++;
        echo "[FAIL] {$message}\n";
        return;
    }
    echo "[PASS] {$message}\n";
};

$manifests = glob($base . '/modules/*/manifest.json') ?: [];
$assert($manifests !== [], 'Hay manifiestos de módulo que revisar: ' . count($manifests) . '.');

$sinIcono = [];
$iconoNoResuelve = [];
$sinTitulo = [];
$sinOrden = [];
$mountRoto = [];
$mountNoIntegrado = [];
$conMount = 0;
$entradas = 0;

foreach ($manifests as $manifestPath) {
    $slug = basename(dirname($manifestPath));
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($manifest)) {
        $sinIcono[] = $slug . ' (manifiesto ilegible)';
        continue;
    }

    $icon = strtolower(trim((string) ($manifest['icon'] ?? '')));
    if ($icon === '') {
        $sinIcono[] = $slug;
    } else {
        $resolved = LineMdSidebarIcons::forView($icon);
        if (!is_string($resolved) || trim($resolved) === '') {
            $iconoNoResuelve[] = $slug . ' -> "' . $icon . '"';
        }
    }

    foreach ((array) ($manifest['views'] ?? []) as $view) {
        if (!is_array($view) || empty($view['menu'])) {
            continue;
        }
        $entradas++;
        $viewId = (string) ($view['id'] ?? '?');
        if (trim((string) ($view['title'] ?? '')) === '') {
            $sinTitulo[] = $slug . '/' . $viewId;
        }
        if (!isset($view['order'])) {
            $sinOrden[] = $slug . '/' . $viewId;
        }
    }

    foreach ((array) ($manifest['mounts'] ?? []) as $mount) {
        if (!is_array($mount) || (string) ($mount['point'] ?? '') !== 'sidebar.main') {
            continue;
        }
        $conMount++;
        $file = ltrim(trim((string) ($mount['file'] ?? '')), '/');
        $dir = dirname($manifestPath);
        // El manifiesto declara la ruta relativa al módulo; el cargador la
        // resuelve contra la raíz del módulo y contra mounts/.
        if ($file === '' || (!is_file($dir . '/' . $file) && !is_file($dir . '/mounts/' . $file))) {
            $mountRoto[] = $slug . ' -> "' . $file . '"';
            continue;
        }

        $mountPath = is_file($dir . '/' . $file) ? $dir . '/' . $file : $dir . '/mounts/' . $file;
        $mountSource = (string) file_get_contents($mountPath);
        $hasFallback = preg_match('/href\s*=\s*["\']admin\.php\?view=/', $mountSource) === 1;
        $hasHtmx = preg_match('/hx-get\s*=\s*["\']router\.php\?view=/', $mountSource) === 1
            && str_contains($mountSource, 'hx-target="#main-content"')
            && str_contains($mountSource, 'hx-swap="innerHTML"')
            && preg_match('/hx-push-url\s*=\s*["\']admin\.php\?view=/', $mountSource) === 1;
        if (!$hasFallback || !$hasHtmx || stripos($mountSource, '<script') !== false) {
            $mountNoIntegrado[] = $slug . ' -> "' . $file . '"';
        }
    }
}

$lista = static fn (array $items): string => $items === [] ? '' : ' Afectados: ' . implode(', ', $items);

$assert($sinIcono === [], 'Todo módulo declara `icon` a nivel de módulo: es el icono de su pin en el carril.' . $lista($sinIcono));
$assert($iconoNoResuelve === [], 'Y ese icono resuelve en LineMdSidebarIcons: el pin dice lo que el módulo es, no un glifo de reserva.' . $lista($iconoNoResuelve));
$assert($sinTitulo === [], 'Toda entrada de menú trae `title`: es su etiqueta en el panel.' . $lista($sinTitulo));
$assert($sinOrden === [], 'Toda entrada de menú trae `order`: sin él cae en el 999 por defecto y se cuela al final de su grupo.' . $lista($sinOrden));
$assert($mountRoto === [], 'Todo montaje `sidebar.main` apunta a un fichero real: el shell descarta en silencio el que no resuelve.' . $lista($mountRoto));
$assert($mountNoIntegrado === [], 'Todo montaje `sidebar.main` usa fallback admin.php, swap HTMX completo y no inyecta scripts globales.' . $lista($mountNoIntegrado));

echo sprintf(
    "\n%d módulos, %d entradas de menú, %d montajes sidebar.main.\n",
    count($manifests),
    $entradas,
    $conMount
);
echo "Failures: {$failures}\n";
exit($failures > 0 ? 1 : 0);
