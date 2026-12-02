<?php
/**
 * CORECONS · Portada del módulo — un mosaico por sección (comercial,
 * presupuestos, obras, finanzas, RRHH, compras, postventa, IA y configuración).
 *
 * Vista de SOLO LECTURA. Es la puerta de entrada desde el carril lateral del
 * core: desde aquí se llega a todas las secciones aunque el sidebar del core no
 * las liste. Sin go_require(): cada tarjeta se filtra con el permiso `ver` de
 * su propia sección, así que un grupo que no tenga asignado aún
 * `obras_inicio.ver` sigue viendo lo que ya podía abrir.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/hubs.php';

$flash = $module_action_result ?? null;
?>
<div data-module-root="crm_gestion_obras">
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_hub_render('obras_inicio') ?>
</div>
<?= go_shared_js() ?>
