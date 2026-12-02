<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleSpecNormalizer.php';

use App\Modulos\Developer\ModuleSpecNormalizer;

$normalizer = new ModuleSpecNormalizer();
$spec = $normalizer->staffCrud(['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => 'Servicio', 'plural' => 'Servicios', 'fields' => [['key' => 'nombre', 'label' => 'Nombre', 'type' => 'text', 'required' => true], ['key' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['nuevo', 'activo']]]]]);
if (($spec['entity']['fields'][1]['options'] ?? []) !== ['nuevo', 'activo']) exit(1);
if (($normalizer->staffCrud(['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => 'Parte', 'plural' => 'Partes', 'fields' => [['key' => 'cliente_id', 'label' => 'Cliente', 'type' => 'relation', 'target' => 'client']]]])['entity']['fields'][0]['target'] ?? '') !== 'client') exit(1);
foreach ([['version' => 2, 'profile' => 'staff_crud'], ['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => 'X', 'plural' => 'Xs', 'fields' => [['key' => 'estado', 'label' => 'Estado', 'type' => 'select']]]]] as $invalid) {
    try { $normalizer->staffCrud($invalid); exit(1); } catch (RuntimeException) {}
}
try { $normalizer->staffCrud(['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => 'X', 'plural' => 'Xs', 'fields' => [['key' => 'cliente_id', 'label' => 'Cliente', 'type' => 'relation']]]]); exit(1); } catch (RuntimeException) {}
echo "module_spec_normalizer_test: OK\n";
