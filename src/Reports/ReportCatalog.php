<?php

declare(strict_types=1);

namespace App\Reports;

use Throwable;

final class ReportCatalog
{
    /** @var array<string, ReportDefinition> */
    private array $definitions = [];

    /** @var array<int, string> */
    private array $errors = [];

    public static function core(): self
    {
        $catalog = new self();
        $catalog->register([
            'id' => 'crm.prospectos_estado',
            'module' => 'crm_core',
            'section' => 'crm',
            'section_label' => 'CRM',
            'group' => 'comercial',
            'group_label' => 'Comercial',
            'family' => 'comercial',
            'family_label' => 'Comercial',
            'family_order' => 20,
            'title' => 'Prospectos por estado',
            'summary' => 'Distribución de prospectos creados en un periodo, con acceso al listado filtrado.',
            'icon' => 'funnel',
            'order' => 10,
            'group_order' => 10,
            'permission' => 'prospectos.ver',
            'export_permission' => 'prospectos.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => [
                ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
                ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
            ],
            'columns' => [
                ['key' => 'prospect_name', 'label' => 'Prospecto', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'prospect_type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'source', 'label' => 'Origen', 'type' => 'text'],
                ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Alta', 'type' => 'text'],
            ],
            'provider' => \App\Reports\Core\ProspectosEstadoProvider::class,
        ]);

        $catalog->register([
            'id' => 'crm.clientes_etapa',
            'module' => 'crm_core',
            'section' => 'crm',
            'section_label' => 'CRM',
            'group' => 'clientes',
            'group_label' => 'Clientes',
            'family' => 'comercial',
            'family_label' => 'Comercial',
            'family_order' => 20,
            'title' => 'Clientes por etapa',
            'summary' => 'Distribución de clientes creados en un periodo según su etapa del ciclo de vida.',
            'icon' => 'users-round',
            'order' => 20,
            'group_order' => 20,
            'permission' => 'clientes.ver',
            'export_permission' => 'clientes.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => [
                ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
                ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
            ],
            'columns' => [
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'stage_name', 'label' => 'Etapa', 'type' => 'text'],
                ['key' => 'client_type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Alta', 'type' => 'text'],
            ],
            'provider' => \App\Reports\Core\ClientesEtapaProvider::class,
        ]);

        $catalog->register([
            'id' => 'crm.tareas_estado',
            'module' => 'crm_core',
            'section' => 'crm',
            'section_label' => 'CRM',
            'group' => 'tareas',
            'group_label' => 'Tareas',
            'family' => 'actividad',
            'family_label' => 'Actividad',
            'family_order' => 30,
            'title' => 'Tareas por estado',
            'summary' => 'Seguimiento de la carga de tareas del periodo por estado operativo y acceso al listado filtrado.',
            'icon' => 'list-checks',
            'order' => 30,
            'group_order' => 30,
            'permission' => 'tareas.ver',
            'export_permission' => 'tareas.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => [
                ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
                ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
            ],
            'columns' => [
                ['key' => 'title', 'label' => 'Tarea', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'priority_name', 'label' => 'Prioridad', 'type' => 'text'],
                ['key' => 'due_at', 'label' => 'Vencimiento', 'type' => 'text'],
                ['key' => 'related_to', 'label' => 'Relacionado con', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
            ],
            'provider' => \App\Reports\Core\TareasEstadoProvider::class,
        ]);

        $gestionFilters = [
            ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
            ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
        ];
        $catalog->register([
            'id' => 'gestion.propuestas_estado',
            'module' => 'crm_core',
            'section' => 'gestion',
            'section_label' => 'Gestión',
            'group' => 'propuestas',
            'group_label' => 'Propuestas y presupuestos',
            'family' => 'gestion_economica',
            'family_label' => 'Gestión económica',
            'family_order' => 40,
            'title' => 'Propuestas por estado',
            'summary' => 'Consulta las propuestas creadas en un periodo con importe, destinatario y estado operativo.',
            'icon' => 'file-chart-column',
            'order' => 10,
            'group_order' => 10,
            'permission' => 'propuestas_presupuestos.ver',
            'export_permission' => 'propuestas_presupuestos.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => $gestionFilters,
            'columns' => [
                ['key' => 'document_name', 'label' => 'Propuesta', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'target_name', 'label' => 'Cliente o prospecto', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'valid_until', 'label' => 'Válida hasta', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
            ],
            'provider' => new \App\Reports\Core\DocumentosEstadoProvider('proposal'),
        ]);
        $catalog->register([
            'id' => 'gestion.presupuestos_estado',
            'module' => 'crm_core',
            'section' => 'gestion',
            'section_label' => 'Gestión',
            'group' => 'propuestas',
            'group_label' => 'Propuestas y presupuestos',
            'family' => 'gestion_economica',
            'family_label' => 'Gestión económica',
            'family_order' => 40,
            'title' => 'Presupuestos por estado',
            'summary' => 'Revisa los presupuestos del periodo con importe, destinatario, vigencia y estado.',
            'icon' => 'receipt-text',
            'order' => 20,
            'group_order' => 10,
            'permission' => 'propuestas_presupuestos.ver',
            'export_permission' => 'propuestas_presupuestos.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => $gestionFilters,
            'columns' => [
                ['key' => 'document_name', 'label' => 'Presupuesto', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'target_name', 'label' => 'Cliente o prospecto', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'valid_until', 'label' => 'Válido hasta', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creado', 'type' => 'text'],
            ],
            'provider' => new \App\Reports\Core\DocumentosEstadoProvider('budget'),
        ]);
        $catalog->register([
            'id' => 'gestion.gastos_categoria',
            'module' => 'crm_core',
            'section' => 'gestion',
            'section_label' => 'Gestión',
            'group' => 'gastos',
            'group_label' => 'Gastos',
            'family' => 'gestion_economica',
            'family_label' => 'Gestión económica',
            'family_order' => 40,
            'title' => 'Gastos por categoría',
            'summary' => 'Consulta cada gasto del periodo con categoría, relación comercial, importe y fecha.',
            'icon' => 'wallet-cards',
            'order' => 30,
            'group_order' => 20,
            'permission' => 'gastos.ver',
            'export_permission' => 'gastos.exportar',
            'formats' => ['csv', 'xlsx', 'pdf'],
            'filters' => $gestionFilters,
            'columns' => [
                ['key' => 'expense_name', 'label' => 'Gasto', 'type' => 'text'],
                ['key' => 'category', 'label' => 'Categoría', 'type' => 'text'],
                ['key' => 'target_name', 'label' => 'Relacionado con', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'expense_date', 'label' => 'Fecha del gasto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Registrado', 'type' => 'text'],
            ],
            'provider' => \App\Reports\Core\GastosCategoriaProvider::class,
        ]);

        return $catalog;
    }

    public function register(array|ReportDefinition $definition): void
    {
        try {
            $definition = $definition instanceof ReportDefinition
                ? $definition
                : new ReportDefinition($definition);
        } catch (Throwable $e) {
            $this->errors[] = $e->getMessage();
            return;
        }

        if (isset($this->definitions[$definition->id()])) {
            $this->errors[] = 'Informe duplicado ignorado: ' . $definition->id();
            return;
        }

        $this->definitions[$definition->id()] = $definition;
    }

    /**
     * Ejecuta los mounts declarativos de módulos. El mount debe registrar una
     * definición en `$report_catalog` y no imprimir HTML.
     */
    public function registerModuleMounts(array $mounts): void
    {
        foreach ($mounts as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $path = trim((string) ($mount['path'] ?? ''));
            if ($path === '' || !is_file($path)) {
                continue;
            }

            $report_catalog = $this;
            $report_mount = $mount;
            try {
                include $path;
            } catch (Throwable $e) {
                $this->errors[] = 'Error en mount de informes ' . (string) ($mount['id'] ?? '') . ': ' . $e->getMessage();
            }
        }
    }

    /** @return array<int, ReportDefinition> */
    public function all(): array
    {
        $definitions = array_values($this->definitions);
        usort($definitions, static function (ReportDefinition $a, ReportDefinition $b): int {
            $aData = $a->toArray();
            $bData = $b->toArray();
            $sectionCmp = strcmp((string) ($aData['section'] ?? ''), (string) ($bData['section'] ?? ''));
            if ($sectionCmp !== 0) {
                return $sectionCmp;
            }
            $groupOrderCmp = ((int) ($aData['group_order'] ?? 999)) <=> ((int) ($bData['group_order'] ?? 999));
            if ($groupOrderCmp !== 0) {
                return $groupOrderCmp;
            }
            $groupCmp = strcmp((string) ($aData['group'] ?? ''), (string) ($bData['group'] ?? ''));
            if ($groupCmp !== 0) {
                return $groupCmp;
            }
            return ((int) ($aData['order'] ?? 999)) <=> ((int) ($bData['order'] ?? 999));
        });
        return $definitions;
    }

    public function find(string $id): ?ReportDefinition
    {
        return $this->definitions[strtolower(trim($id))] ?? null;
    }

    /** @return array<int, array<string,mixed>> */
    public function navigation(): array
    {
        $sections = [
            'crm' => [
                'id' => 'crm',
                'label' => 'CRM',
                'groups' => [
                    'comercial' => ['id' => 'comercial', 'label' => 'Comercial', 'reports' => []],
                    'clientes' => ['id' => 'clientes', 'label' => 'Clientes', 'reports' => []],
                    'tareas' => ['id' => 'tareas', 'label' => 'Tareas', 'reports' => []],
                ],
            ],
            'gestion' => [
                'id' => 'gestion',
                'label' => 'Gestión',
                'groups' => [
                    'comercial' => ['id' => 'comercial', 'label' => 'Propuestas y presupuestos', 'reports' => []],
                    'finanzas' => ['id' => 'finanzas', 'label' => 'Finanzas', 'reports' => []],
                ],
            ],
            'operaciones' => [
                'id' => 'operaciones',
                'label' => 'Operaciones',
                'groups' => [
                    'actividad' => ['id' => 'actividad', 'label' => 'Actividad y servicio', 'reports' => []],
                    'sistema' => ['id' => 'sistema', 'label' => 'Sistema', 'reports' => []],
                ],
            ],
            'modulos' => [
                'id' => 'modulos',
                'label' => 'Módulos',
                'groups' => [],
            ],
        ];
        foreach ($this->all() as $definition) {
            $data = $definition->toArray();
            $section = $definition->section();
            $group = $definition->group();
            $sections[$section] ??= [
                'id' => $section,
                'label' => $data['section_label'],
                'groups' => [],
            ];
            $sections[$section]['groups'][$group] ??= [
                'id' => $group,
                'label' => $data['group_label'],
                'reports' => [],
            ];
            $sections[$section]['groups'][$group]['reports'][] = $definition;
        }

        foreach ($sections as &$section) {
            $section['groups'] = array_values($section['groups']);
        }
        unset($section);
        return array_values(array_filter($sections, static function (array $section): bool {
            return $section['id'] !== 'modulos' || $section['groups'] !== [];
        }));
    }

    /** @return array<int, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
