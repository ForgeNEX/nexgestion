<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Audit/audit.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(audit_humanize_actor_type('staff') === 'Personal', 'El actor staff debe ser legible.');
$assert(audit_humanize_resource('clientes') === 'Cliente', 'El recurso clientes debe usar etiqueta funcional.');
$assert(audit_humanize_event('clientes.update', 'object_action', 'clientes') === 'Actualizó Cliente', 'La acción técnica debe convertirse en resumen humano.');
$assert(audit_humanize_event('post.clients', 'api_request', 'clients') === 'Ejecutó una operación sobre Cliente', 'Las peticiones API deben tener resumen humano.');
$assert(audit_humanize_event('configuracion_grupos.apply_permission_template', 'object_action', 'configuracion_grupos') === 'Aplicó una plantilla de permisos a Grupos', 'Las acciones compuestas deben conservar un resumen legible.');
$assert(audit_resource_url('clients', '42') === 'admin.php?view=clientes&modo=detalle&id=42', 'Los clientes deben enlazar a su ficha.');
$assert(audit_resource_url('unknown', '42') === '', 'Los recursos sin ruta conocida no deben enlazarse.');
$assert(audit_agent_activity_summary([
    'event_type' => 'memory.write',
    'resource' => 'agent/memory',
]) === 'Guardó memoria del agente', 'La actividad agentica debe tener resumen legible.');

echo "audit_presentation_test: OK\n";
