<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$resolver = (string) file_get_contents($root . '/src/Media/MediaFolderLabelResolver.php');
$router = (string) file_get_contents($root . '/router.php');
$host = (string) file_get_contents($root . '/elfinder_host.php');
$contract = (string) file_get_contents($root . '/PROMPTS/dominios/MEDIA.md');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(
    str_contains($resolver, 'class MediaFolderLabelResolver')
        && str_contains($resolver, "'client'")
        && str_contains($resolver, "'prospect'")
        && str_contains($resolver, "'task'")
        && str_contains($resolver, "'note'")
        && str_contains($resolver, "'expenses'")
        && str_contains($resolver, "'ticket'"),
    'El resolver debe reconocer las carpetas de entidad soportadas por Medios.'
);
$assert(
    str_contains($router, "\$mediaAction === 'folder_labels'")
        && str_contains($router, 'labelsForPaths($paths, (int) $current_group_id)'),
    'Medios debe exponer las etiquetas mediante una ruta autenticada y contextualizada al tenant.'
);
$assert(
    str_contains($host, "action=folder_labels")
        && str_contains($host, 'decorateEntityFolders')
        && str_contains($host, "cwd.find('.elfinder-cwd-filename').text(label)")
        && str_contains($host, 'instance.navHash2Elm(hash)'),
    'elFinder debe presentar etiquetas humanas tanto en la cuadrícula como en el árbol.'
);
$assert(
    !str_contains($host, 'file.name = label') && !str_contains($resolver, 'rename('),
    'La etiqueta visual no debe modificar el nombre físico ni la ruta del directorio.'
);
$assert(
    str_contains($contract, 'Las rutas físicas mantienen siempre el ID estable.'),
    'El contrato de Medios debe conservar explícita la estabilidad de rutas.'
);

echo "media_folder_labels_contract_test: OK\n";
