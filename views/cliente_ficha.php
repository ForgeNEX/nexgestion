<?php
/**
 * Vista canónica de la ficha de cliente.
 *
 * La lógica de dominio permanece en Clientes mientras se estabiliza esta
 * frontera de navegación; este adaptador fija exclusivamente su modo interno.
 */
$_GET['modo'] = 'detalle';
include __DIR__ . '/clientes.php';
