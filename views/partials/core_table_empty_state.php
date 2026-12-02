<?php
/**
 * Estado vacio reutilizable para tablas CoreList.
 * El dominio aporta el mensaje y el colspan; el core conserva la semantica.
 */

$tableEmptyColspan = max(1, (int) ($tableEmptyColspan ?? 1));
$tableEmptyMessage = trim((string) ($tableEmptyMessage ?? 'No hay resultados.'));
$tableEmptyMessage = $tableEmptyMessage !== '' ? $tableEmptyMessage : 'No hay resultados.';
$tableEmptyAttributes = isset($tableEmptyAttributes) && is_array($tableEmptyAttributes) ? $tableEmptyAttributes : [];
require_once __DIR__ . '/core_list_attributes.php';
?>
<tr data-core-list-empty="1"<?php echo core_list_render_attributes($tableEmptyAttributes); ?>><td colspan="<?php echo $tableEmptyColspan; ?>" class="py-10 px-4 text-center text-sm text-secondary"><?php echo s($tableEmptyMessage); ?></td></tr>
