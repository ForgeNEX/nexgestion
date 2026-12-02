<?php
declare(strict_types=1);

namespace App\DataPort;

final class DataPortRegistry
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'clients' => [
                'label' => 'Clientes',
                'module' => 'crm_core',
                'permission_import' => 'clientes.importar',
                'permission_export' => 'clientes.exportar',
            ],
            'prospects' => [
                'label' => 'Prospectos',
                'module' => 'crm_core',
                'permission_import' => 'prospectos.importar',
                'permission_export' => 'prospectos.exportar',
            ],
            'tasks' => [
                'label' => 'Tareas',
                'module' => 'crm_core',
                'permission_import' => 'tareas.importar',
                'permission_export' => 'tareas.exportar',
            ],
            'notes_manual' => [
                'label' => 'Notas manuales',
                'module' => 'crm_core',
                'permission_import' => 'notas.importar',
                'permission_export' => 'notas.exportar',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function entity(string $entity): ?array
    {
        $key = strtolower(trim($entity));
        $all = self::all();
        return $all[$key] ?? null;
    }
}
