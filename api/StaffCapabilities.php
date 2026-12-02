<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

namespace App\Api;

use App\Modulos\GestorModulos;
use PDO;

require_once __DIR__ . '/../src/Modulos/GestorModulos.php';

/**
 * Adapta los permisos de grupo existentes del CRM al contrato staff movil.
 * La app puede usar estas capacidades para su interfaz, pero cada endpoint
 * debe seguir validandolas mediante require().
 */
final class StaffCapabilities
{
    private GestorModulos $modules;

    public function __construct(PDO $pdo)
    {
        $this->modules = new GestorModulos($pdo, dirname(__DIR__));
    }

    /**
     * @param array<string, mixed> $session
     * @return array<string, array<string, bool>>
     */
    public function all(array $session): array
    {
        $groupId = (int) ($session['group_id'] ?? 0);

        $proposals = [
            // Los presupuestos pertenecen al flujo comercial base, no al
            // módulo opcional "proposals". Deben seguir la misma matriz
            // de permisos que la facturación móvil.
            'read' => $this->allowsCore($groupId, 'propuestas_presupuestos.ver'),
            'write' => $this->allowsCore($groupId, 'propuestas_presupuestos.crear'),
        ];
        $expenses = [
            // Gastos es una sección nativa de Gestión, no el módulo
            // externo homónimo. Debe replicar la matriz de crm_core.
            'read' => $this->allowsCore($groupId, 'gastos.ver'),
            'create' => $this->allowsCore($groupId, 'gastos.crear'),
            'update' => $this->allowsCore($groupId, 'gastos.editar'),
            'delete' => $this->allowsCore($groupId, 'gastos.eliminar'),
        ];
        // Facturación comparte por ahora el permiso operativo de Gestión.
        // El contrato móvil nunca expone la emisión ni ninguna acción fiscal.
        $invoices = [
            'read' => $this->allowsCore($groupId, 'propuestas_presupuestos.ver'),
            'write' => $this->allowsCore($groupId, 'propuestas_presupuestos.crear'),
        ];

        return [
            'tasks' => [
                'read' => $this->allowsCore($groupId, 'tareas.ver'),
                'create' => $this->allowsCore($groupId, 'tareas.crear'),
                'complete' => $this->allowsCore($groupId, 'tareas.editar'),
                'move' => $this->allowsCore($groupId, 'tareas.editar'),
                'update' => $this->allowsCore($groupId, 'tareas.editar'),
            ],
            'notes' => [
                'read' => $this->allowsCore($groupId, 'notas.ver'),
                'create' => $this->allowsCore($groupId, 'notas.crear'),
                'update' => $this->allowsCore($groupId, 'notas.editar'),
            ],
            'tickets' => [
                'read' => $this->allowsCore($groupId, 'tickets.ver'),
            ],
            'clients' => [
                'read' => $this->allowsCore($groupId, 'clientes.ver'),
                'create' => $this->allowsCore($groupId, 'clientes.crear'),
            ],
            'prospects' => [
                'read' => $this->allowsCore($groupId, 'prospectos.ver'),
                'create' => $this->allowsCore($groupId, 'prospectos.crear'),
            ],
            'forms' => [
                'read' => $this->allowsCore($groupId, 'formularios.ver'),
            ],
            'extractions' => [
                'read' => $this->allowsCore($groupId, 'extracciones.ver'),
                'write' => $this->allowsCore($groupId, 'extracciones.editar'),
            ],
            'bookings' => [
                'read' => $this->allowsModule($groupId, 'booking', 'booking_panel.ver'),
            ],
            'calendar' => [
                'read' => $this->allowsCore($groupId, 'calendario.ver'),
                'create' => $this->allowsCore($groupId, 'calendario.crear'),
            ],
            'proposals' => $proposals,
            'expenses' => $expenses,
            'invoices' => $invoices,
            'finance' => [
                'read' => $proposals['read'] || $expenses['read'] || $invoices['read'],
            ],
            'chat' => [
                // ChatCore is a CRM capability, not the optional chat_interno module.
                'read' => $this->allowsCore($groupId, 'corechat.ver'),
                'post' => $this->allowsCore($groupId, 'corechat.publicar'),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $session
     */
    public function require(array $session, string $resource, string $action): void
    {
        $capabilities = $this->all($session);
        if (($capabilities[$resource][$action] ?? false) !== true) {
            Response::forbidden('No tienes permiso para esta operacion.');
        }
    }

    private function allowsCore(int $groupId, string $permission): bool
    {
        return $this->modules->puedeAccederModulo('crm_core', $groupId)
            && $this->modules->tienePermiso('crm_core', $permission, $groupId);
    }

    private function allowsModule(int $groupId, string $module, string $permission): bool
    {
        return $this->modules->isModuleEnabled($module)
            && $this->modules->puedeAccederModulo($module, $groupId)
            && $this->modules->tienePermiso($module, $permission, $groupId);
    }
}
