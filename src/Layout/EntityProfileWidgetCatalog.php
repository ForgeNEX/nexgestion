<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Layout;

/**
 * Catálogo unión de widgets de la ficha de entidad comercial (CRMUI-050).
 *
 * Single source of truth para los bloques seleccionables de las fichas de
 * Cliente y Prospecto, que comparten un único scope de persistencia
 * (`entity_profile`, ver `views/partials/clientes/detalle.php` y
 * `views/prospectos.php`). Cada entrada declara a qué tipos de entidad
 * aplica; una vista sólo ofrece los widgets de su propio tipo, así que una
 * ficha con widgets adicionales de la otra ficha simplemente no los muestra
 * (permanecen ocultos, nunca listados en su editor Personalizar).
 *
 * Esta clase sólo declara identidad, etiqueta y aplicabilidad. No renderiza
 * markup, no calcula datos ni conoce consultas: cada vista sigue dueña de su
 * propio contenido, permisos y HTMX. `change_history` es el único widget
 * literalmente igual entre las dos fichas (mismo patrón de snapshot/revert)
 * y por eso vive una sola vez aquí para ambos tipos; el resto de widgets no
 * comparte identidad aunque su nombre se parezca (p. ej. `documents` no
 * tiene equivalente en Cliente hoy).
 */
final class EntityProfileWidgetCatalog
{
    public const ENTITY_CLIENT = 'cliente';
    public const ENTITY_PROSPECT = 'prospecto';

    /**
     * @var array<string, array{label:string, entityTypes:list<string>, defaultVisible?:bool, span?:string}>
     */
    private static array $catalog = [
        // Cliente. CRMUI-051 reduce el conjunto visible por defecto a lo que
        // responde de un vistazo a una pregunta operativa (quién es, qué
        // tiene abierto, qué viene ahora, qué ha pasado últimamente); el
        // resto queda en catálogo, recuperable desde Personalizar. Curado
        // contra datos reales de la instalación (43 clientes / 14
        // prospectos), no por intuición; el motivo de cada entrada está en
        // docs/DASHBOARD_GRIDSTACK_CONTRACT.md.
        'mapa_ubicacion' => ['label' => 'Mapa ubicación', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_health_risk' => ['label' => 'Salud y riesgo', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_activity_30d' => ['label' => 'Actividad comercial 30d', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_tasks_mix' => ['label' => 'Mix de tareas', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_tickets_service' => ['label' => 'Soporte y tickets', 'entityTypes' => [self::ENTITY_CLIENT]],
        'w_knowledge_map' => ['label' => 'Mapa de conocimiento', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false, 'span' => 'wide'],
        'w_timeline_heatmap' => ['label' => 'Heatmap 360', 'entityTypes' => [self::ENTITY_CLIENT], 'span' => 'wide'],
        'w_time_investment' => ['label' => 'Inversión de tiempo', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_calendar_load' => ['label' => 'Carga calendario', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_campaign_delivery' => ['label' => 'Entregabilidad campañas', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'w_notes_time_correlation' => ['label' => 'Notas vs tiempo', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'agenda_tareas' => ['label' => 'Agenda de tareas', 'entityTypes' => [self::ENTITY_CLIENT]],
        'followups' => ['label' => 'Próximos seguimientos', 'entityTypes' => [self::ENTITY_CLIENT]],
        'conversions' => ['label' => 'Hitos de conversión', 'entityTypes' => [self::ENTITY_CLIENT], 'defaultVisible' => false],
        'hitos_rapidos' => ['label' => 'Hitos rápidos', 'entityTypes' => [self::ENTITY_CLIENT]],

        // Prospecto
        'conversion_pulse' => ['label' => 'Pulso de conversión', 'entityTypes' => [self::ENTITY_PROSPECT]],
        'conversion_activity' => ['label' => 'Actividad de captación', 'entityTypes' => [self::ENTITY_PROSPECT], 'span' => 'wide'],
        'conversion_mix' => ['label' => 'Mix comercial', 'entityTypes' => [self::ENTITY_PROSPECT], 'defaultVisible' => false],
        'conversion_tasks' => ['label' => 'Ritmo de seguimiento', 'entityTypes' => [self::ENTITY_PROSPECT]],
        'conversion_contact' => ['label' => 'Calidad de contacto', 'entityTypes' => [self::ENTITY_PROSPECT], 'defaultVisible' => false],
        'conversion_followups' => ['label' => 'Carga comercial', 'entityTypes' => [self::ENTITY_PROSPECT], 'defaultVisible' => false],
        'conversion_campaigns' => ['label' => 'Impacto de campañas', 'entityTypes' => [self::ENTITY_PROSPECT], 'defaultVisible' => false],
        'documents' => ['label' => 'Presupuestos / Facturas', 'entityTypes' => [self::ENTITY_PROSPECT], 'span' => 'wide'],

        // Compartido: mismo patrón de snapshot/revert en ambas fichas.
        'change_history' => ['label' => 'Historial de cambios', 'entityTypes' => [self::ENTITY_CLIENT, self::ENTITY_PROSPECT]],
    ];

    /**
     * @return array<string,string> id => label, en orden de catálogo, filtrado por tipo de entidad.
     */
    public static function labelsFor(string $entityType): array
    {
        $entityType = strtolower(trim($entityType));
        $labels = [];
        foreach (self::$catalog as $id => $meta) {
            if (in_array($entityType, $meta['entityTypes'], true)) {
                $labels[$id] = $meta['label'];
            }
        }
        return $labels;
    }

    /**
     * @return list<string> ids aplicables al tipo de entidad, en orden de catálogo.
     */
    public static function idsFor(string $entityType): array
    {
        return array_keys(self::labelsFor($entityType));
    }

    /**
     * @return list<string> ids visibles por defecto (excluye los marcados `defaultVisible => false`).
     */
    public static function defaultVisibleIdsFor(string $entityType): array
    {
        $entityType = strtolower(trim($entityType));
        $ids = [];
        foreach (self::$catalog as $id => $meta) {
            if (!in_array($entityType, $meta['entityTypes'], true)) {
                continue;
            }
            if (($meta['defaultVisible'] ?? true) === false) {
                continue;
            }
            $ids[] = $id;
        }
        return $ids;
    }

    /**
     * Excepción de tamaño para un widget que necesita más ancho para leerse
     * (heatmap, treemap): `wide` ocupa 2 columnas de la rejilla compacta de
     * la ficha. Ausente/null para el resto, que respeta la altura y ancho de
     * fila uniformes por defecto.
     */
    public static function spanFor(string $id): ?string
    {
        $span = self::$catalog[$id]['span'] ?? null;
        return is_string($span) && $span !== '' ? $span : null;
    }
}
