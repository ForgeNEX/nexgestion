<?php

declare(strict_types=1);

namespace App\Reports;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class ReportDefinition
{
    private array $data;

    public function __construct(array $data)
    {
        $id = strtolower(trim((string) ($data['id'] ?? '')));
        if ($id === '' || preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $id) !== 1) {
            throw new InvalidArgumentException('Identificador de informe inválido.');
        }

        $section = strtolower(trim((string) ($data['section'] ?? 'modulos')));
        $group = strtolower(trim((string) ($data['group'] ?? $section)));
        if (preg_match('/^[a-z0-9_]+$/', $section) !== 1 || preg_match('/^[a-z0-9_]+$/', $group) !== 1) {
            throw new InvalidArgumentException('Sección o grupo de informe inválido.');
        }

        $family = strtolower(trim((string) ($data['family'] ?? self::inferFamily($section, $group))));
        if (preg_match('/^[a-z0-9_]+$/', $family) !== 1) {
            throw new InvalidArgumentException('Familia de informe inválida.');
        }

        $formats = is_array($data['formats'] ?? null) ? $data['formats'] : ['csv', 'xlsx'];
        $formats = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            $formats
        ), static fn (string $value): bool => in_array($value, ['csv', 'xlsx', 'pdf'], true))));
        if ($formats === []) {
            $formats = ['csv', 'xlsx'];
        }

        $this->data = [
            'id' => $id,
            'module' => strtolower(trim((string) ($data['module'] ?? 'crm_core'))),
            'section' => $section,
            'section_label' => trim((string) ($data['section_label'] ?? ucfirst($section))),
            'group' => $group,
            'group_label' => trim((string) ($data['group_label'] ?? ucfirst($group))),
            'family' => $family,
            'family_label' => trim((string) ($data['family_label'] ?? self::defaultFamilyLabel($family))),
            'family_order' => (int) ($data['family_order'] ?? self::defaultFamilyOrder($family)),
            'title' => trim((string) ($data['title'] ?? $id)),
            'summary' => trim((string) ($data['summary'] ?? '')),
            'icon' => trim((string) ($data['icon'] ?? 'file-chart-column')),
            'order' => (int) ($data['order'] ?? 999),
            'group_order' => (int) ($data['group_order'] ?? 999),
            'permission' => strtolower(trim((string) ($data['permission'] ?? 'informes.ver'))),
            'export_permission' => strtolower(trim((string) ($data['export_permission'] ?? 'informes.exportar'))),
            'formats' => $formats,
            'filters' => is_array($data['filters'] ?? null) ? $data['filters'] : [],
            'columns' => is_array($data['columns'] ?? null) ? $data['columns'] : [],
            'drilldowns' => is_array($data['drilldowns'] ?? null) ? $data['drilldowns'] : [],
            'provider' => $data['provider'] ?? null,
        ];
    }

    public function id(): string
    {
        return $this->data['id'];
    }

    public function module(): string
    {
        return $this->data['module'];
    }

    public function section(): string
    {
        return $this->data['section'];
    }

    public function group(): string
    {
        return $this->data['group'];
    }

    public function family(): string
    {
        return $this->data['family'];
    }

    public function familyLabel(): string
    {
        return $this->data['family_label'];
    }

    public function familyOrder(): int
    {
        return $this->data['family_order'];
    }

    public function title(): string
    {
        return $this->data['title'];
    }

    public function summary(): string
    {
        return $this->data['summary'];
    }

    public function icon(): string
    {
        return $this->data['icon'];
    }

    public function formats(): array
    {
        return $this->data['formats'];
    }

    public function filters(): array
    {
        return $this->data['filters'];
    }

    public function columns(): array
    {
        return $this->data['columns'];
    }

    public function drilldowns(): array
    {
        return $this->data['drilldowns'];
    }

    public function permission(): string
    {
        return $this->data['permission'];
    }

    public function exportPermission(): string
    {
        return $this->data['export_permission'];
    }

    public function supports(string $format): bool
    {
        return in_array(strtolower(trim($format)), $this->formats(), true);
    }

    public function execute(PDO $pdo, array $filters = []): ReportResult
    {
        $provider = $this->data['provider'];
        if ($provider instanceof ReportProviderInterface) {
            return $provider->run($pdo, $filters);
        }
        if (is_string($provider) && class_exists($provider)) {
            $instance = new $provider();
            if ($instance instanceof ReportProviderInterface) {
                return $instance->run($pdo, $filters);
            }
        }
        if (is_callable($provider)) {
            $result = $provider($pdo, $filters, $this);
            if ($result instanceof ReportResult) {
                return $result;
            }
        }

        throw new RuntimeException('El informe no tiene un proveedor de datos válido: ' . $this->id());
    }

    public function toArray(): array
    {
        $data = $this->data;
        if (is_object($data['provider'])) {
            $data['provider'] = get_class($data['provider']);
        } elseif (is_callable($data['provider']) && !is_string($data['provider'])) {
            $data['provider'] = 'callable';
        }
        return $data;
    }

    private static function inferFamily(string $section, string $group): string
    {
        if ($section === 'crm') {
            return in_array($group, ['tareas', 'actividad'], true) ? 'actividad' : 'comercial';
        }
        if ($section === 'gestion') {
            return 'gestion_economica';
        }
        if ($section === 'operaciones') {
            return 'operaciones';
        }

        return match ($group) {
            'comercial', 'cartera', 'clientes', 'renovaciones', 'pipeline', 'ventas' => 'comercial',
            'finanzas', 'cobros', 'facturacion', 'liquidaciones' => 'gestion_economica',
            'plantilla', 'ausencias', 'desempeno' => 'personas',
            'operaciones', 'actividad', 'siniestros', 'contratos', 'devoluciones', 'pedidos' => 'operaciones',
            default => 'modulos',
        };
    }

    private static function defaultFamilyLabel(string $family): string
    {
        return match ($family) {
            'resumen' => 'Resumen',
            'comercial' => 'Comercial',
            'actividad' => 'Actividad',
            'gestion_economica' => 'Gestión económica',
            'operaciones' => 'Operaciones',
            'personas' => 'Equipo',
            default => 'Módulos',
        };
    }

    private static function defaultFamilyOrder(string $family): int
    {
        return match ($family) {
            'resumen' => 10,
            'comercial' => 20,
            'actividad' => 30,
            'gestion_economica' => 40,
            'operaciones' => 50,
            'personas' => 60,
            default => 90,
        };
    }
}
