<?php
/**
 * Vista canónica de la ficha de prospecto.
 *
 * Reutiliza el flujo probado de Prospectos y separa su identidad de ruta.
 */
$_GET['modo'] = 'detalle';
include __DIR__ . '/prospectos.php';
