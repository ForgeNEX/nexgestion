<?php
/**
 * Alta rápida de un representante persona desde Clientes.
 *
 * La operación crea una entidad cliente; se reutiliza la implementación
 * compartida por Prospectos, pero la autorización se resuelve en el router
 * del módulo que originó la acción.
 */

return require __DIR__ . '/../prospectos/create_representative.php';
