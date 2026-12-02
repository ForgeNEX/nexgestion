<?php
/**
 * Alta de contratos de energía.
 *
 * Mantiene una acción diferenciada de la edición para que el router pueda
 * aplicar el permiso `crear` antes de ejecutar el mismo flujo validado.
 */
define('ENERGIA_CONTRACT_CREATE_ACTION', true);

return require __DIR__ . '/save_contract.php';
