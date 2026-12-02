<?php
/**
 * CORECONS · Mosaico «Compras y proveedores» — rejilla de acceso a proveedores, tarifas, comparador, pedidos y facturas de proveedor.
 *
 * Vista de SOLO LECTURA: no tiene acciones ni formularios; únicamente pinta las
 * tarjetas del mosaico (definidas en includes/hubs.php, la fuente única de la
 * agrupación) y enlaza a las pantallas de siempre, que conservan su id, su
 * fichero y sus permisos. Las tarjetas que el grupo no puede ver se ocultan.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/hubs.php';
go_require('ver');

$flash = $module_action_result ?? null;
?>
<div data-module-root="crm_gestion_obras">
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_hub_render('obras_hub_compras') ?>
</div>
<?= go_shared_js() ?>
