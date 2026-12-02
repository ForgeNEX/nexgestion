<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use RuntimeException;

/** Normalizes the public ModuleSpec v1 before any workspace mutation. */
final class ModuleSpecNormalizer
{
    /** Los perfiles que el backend genera de verdad, no sólo guía. */
    public const GENERATED_PROFILES = ['staff_crud', 'entity_profile_extension', 'dashboard_charts'];

    /**
     * Normaliza cualquier `module_spec` de un perfil generable.
     *
     * @return array<string,mixed>
     */
    public function normalize(array $spec, ?string $slug = null): array
    {
        $profile = (string) ($spec['profile'] ?? '');
        return match ($profile) {
            'entity_profile_extension' => $this->entityProfileExtension($spec, $slug),
            'dashboard_charts' => $this->dashboardCharts($spec, $slug),
            default => $this->staffCrud($spec, $slug),
        };
    }

    /**
     * PANEL EN LA FICHA DE CLIENTE O PROSPECTO.
     *
     * La diferencia con `staff_crud` es UNA: el registro pertenece siempre a
     * la entidad cuya ficha lo muestra, y ese dueño NO se elige en un
     * formulario -la ficha ya lo sabe y lo entrega por contexto-. Se modela
     * como lo que es, una relación más, para que la columna, la validación de
     * servidor y el rechazo de un id no autorizado salgan del mismo camino que
     * cualquier otra: `module.relations` no admite guardar nada que no sea el
     * id, y el dueño no es una excepción.
     *
     * @return array<string,mixed>
     */
    public function entityProfileExtension(array $spec, ?string $slug = null): array
    {
        if (($spec['version'] ?? null) !== 1 || ($spec['profile'] ?? null) !== 'entity_profile_extension') {
            throw new RuntimeException('module_spec debe ser version 1 y profile entity_profile_extension.');
        }
        $host = $spec['host'] ?? null;
        $target = is_array($host) ? strtolower(trim((string) ($host['target'] ?? ''))) : '';
        if (!in_array($target, ['client', 'prospect'], true)) {
            throw new RuntimeException('entity_profile_extension requiere host.target con valor client o prospect.');
        }

        $base = $spec;
        $base['profile'] = 'staff_crud';
        $normalized = $this->staffCrud($base, $slug);

        $hostKey = $target . '_id';
        foreach ($normalized['entity']['fields'] as $field) {
            if ($field['key'] === $hostKey) {
                throw new RuntimeException("El campo '{$hostKey}' lo aporta la ficha anfitriona: no se declara en entity.fields.");
            }
        }

        $normalized['profile'] = 'entity_profile_extension';
        $normalized['host'] = ['target' => $target, 'key' => $hostKey, 'point' => $target . '.profile.panels', 'context' => 'module_mount_' . $target . '_id'];
        array_unshift($normalized['entity']['fields'], [
            'key' => $hostKey,
            'label' => $target === 'client' ? 'Cliente' : 'Prospecto',
            'type' => 'relation',
            'required' => true,
            'options' => [],
            'target' => $target,
            // El formulario del panel NO lo pinta: llega del contexto del mount
            // y la action lo vuelve a resolver como cualquier otra relación.
            'source' => 'mount_context',
        ]);
        return $normalized;
    }

    /**
     * RESUMEN GRÁFICO DE DATOS PROPIOS EN EL DASHBOARD.
     *
     * Un widget es una AGREGACIÓN, no una tabla encogida: una dimensión por la
     * que agrupar y una medida que contar o sumar. Declararlo así -y no como
     * «una consulta libre»- es lo que permite generar el SQL, el widget y la
     * carga diferida de ECharts sin que el módulo escriba una sola línea de
     * infraestructura, y lo que impide que el spec acabe aceptando SQL
     * arbitrario, que es justo lo que `module.spec` prohíbe.
     *
     * Límites deliberados de v1:
     *   - Se agrupa por un campo propio `text`, `select`, `date` o `datetime`.
     *     NO por una relación: agrupar por `client_id` mostraría ids crudos, y
     *     resolver sus etiquetas exigiría consultar entidades del core desde
     *     un widget, que es exactamente lo que `module.relations` evita.
     *   - Se mide `count` o `sum` de un campo `integer`/`decimal` propio.
     *
     * @return array<string,mixed>
     */
    public function dashboardCharts(array $spec, ?string $slug = null): array
    {
        if (($spec['version'] ?? null) !== 1 || ($spec['profile'] ?? null) !== 'dashboard_charts') {
            throw new RuntimeException('module_spec debe ser version 1 y profile dashboard_charts.');
        }
        $chart = $spec['chart'] ?? null;
        if (!is_array($chart)) {
            throw new RuntimeException('dashboard_charts requiere chart con type, dimension y measure.');
        }

        $base = $spec;
        $base['profile'] = 'staff_crud';
        $normalized = $this->staffCrud($base, $slug);
        $fields = [];
        foreach ($normalized['entity']['fields'] as $field) {
            $fields[$field['key']] = $field;
        }

        $type = strtolower(trim((string) ($chart['type'] ?? '')));
        if (!in_array($type, ['bar', 'line', 'donut'], true)) {
            throw new RuntimeException("chart.type '{$type}' no está publicado: usa bar, line o donut.");
        }

        $dimension = strtolower(trim((string) ($chart['dimension'] ?? '')));
        $dimensionField = $fields[$dimension] ?? null;
        if ($dimensionField === null) {
            throw new RuntimeException("chart.dimension '{$dimension}' no es un field declarado del módulo.");
        }
        if (!in_array($dimensionField['type'], ['text', 'select', 'date', 'datetime'], true)) {
            throw new RuntimeException("chart.dimension '{$dimension}' es de tipo {$dimensionField['type']}: agrupa por text, select, date o datetime.");
        }

        $measure = is_array($chart['measure'] ?? null) ? $chart['measure'] : [];
        $kind = strtolower(trim((string) ($measure['kind'] ?? '')));
        if (!in_array($kind, ['count', 'sum'], true)) {
            throw new RuntimeException('chart.measure.kind debe ser count o sum.');
        }
        $measureField = '';
        if ($kind === 'sum') {
            $measureField = strtolower(trim((string) ($measure['field'] ?? '')));
            $candidate = $fields[$measureField] ?? null;
            if ($candidate === null || !in_array($candidate['type'], ['integer', 'decimal'], true)) {
                throw new RuntimeException("chart.measure.field '{$measureField}' debe ser un field propio integer o decimal.");
            }
        }

        $normalized['profile'] = 'dashboard_charts';
        $normalized['chart'] = [
            'type' => $type,
            'dimension' => $dimension,
            'dimension_label' => (string) $dimensionField['label'],
            'measure' => ['kind' => $kind, 'field' => $measureField],
            'measure_label' => $kind === 'count' ? 'Registros' : (string) ($fields[$measureField]['label'] ?? 'Total'),
        ];
        return $normalized;
    }

    /** @return array<string,mixed> */
    public function staffCrud(array $spec, ?string $slug = null): array
    {
        if (($spec['version'] ?? null) !== 1 || ($spec['profile'] ?? null) !== 'staff_crud') {
            throw new RuntimeException('module_spec debe ser version 1 y profile staff_crud.');
        }
        $entity = $spec['entity'] ?? null;
        if (!is_array($entity)) throw new RuntimeException('staff_crud requiere entity.');
        $singular = trim((string) ($entity['singular'] ?? ''));
        $plural = trim((string) ($entity['plural'] ?? ''));
        $fields = $entity['fields'] ?? null;
        if ($singular === '' || $plural === '' || !is_array($fields) || $fields === []) throw new RuntimeException('staff_crud requiere entity.singular, entity.plural y fields.');
        $allowed = ['text', 'textarea', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'select', 'relation'];
        $keys = [];
        $normalized = [];
        foreach ($fields as $field) {
            if (!is_array($field)) throw new RuntimeException('Cada field de module_spec debe ser objeto.');
            $key = strtolower(trim((string) ($field['key'] ?? '')));
            $label = trim((string) ($field['label'] ?? ''));
            $type = strtolower(trim((string) ($field['type'] ?? '')));
            if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || $label === '' || !in_array($type, $allowed, true) || isset($keys[$key])) throw new RuntimeException('module_spec contiene un field inválido, vacío o duplicado.');
            $options = $field['options'] ?? [];
            if ($type === 'select' && (!is_array($options) || $options === [])) throw new RuntimeException("El field select '{$key}' requiere options.");
            if ($type !== 'select' && $options !== []) throw new RuntimeException("Sólo el field select '{$key}' admite options.");
            $target = strtolower(trim((string) ($field['target'] ?? '')));
            if ($type === 'relation' && !in_array($target, ['client', 'prospect'], true)) throw new RuntimeException("El field relation '{$key}' requiere target client o prospect.");
            if ($type !== 'relation' && $target !== '') throw new RuntimeException("Sólo el field relation '{$key}' admite target.");
            $keys[$key] = true;
            $normalized[] = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => (bool) ($field['required'] ?? false), 'options' => array_values(array_map('strval', (array) $options)), 'target' => $target, 'source' => 'form'];
        }
        $result = ['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => $singular, 'plural' => $plural, 'fields' => $normalized]];
        if ($slug !== null) {
            $slug = strtolower(trim($slug));
            if (preg_match('/^[a-z][a-z0-9_]*$/', $slug) !== 1) throw new RuntimeException('Slug inválido para module_spec.');
            $result['identifiers'] = ['prefix' => $slug . '_', 'table' => $slug . '_items'];
        }
        $result['sql_types'] = ['mysql' => ['text' => 'VARCHAR(255)', 'textarea' => 'TEXT', 'integer' => 'INT', 'decimal' => 'DECIMAL(14,2)', 'boolean' => 'TINYINT(1)', 'date' => 'DATE', 'datetime' => 'DATETIME', 'select' => 'VARCHAR(64)', 'relation' => 'BIGINT UNSIGNED'], 'sqlite' => ['text' => 'TEXT', 'textarea' => 'TEXT', 'integer' => 'INTEGER', 'decimal' => 'NUMERIC', 'boolean' => 'INTEGER', 'date' => 'TEXT', 'datetime' => 'TEXT', 'select' => 'TEXT', 'relation' => 'INTEGER']];
        return $result;
    }
}
