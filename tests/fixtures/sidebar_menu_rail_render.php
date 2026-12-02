<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar views/sidebar_menu.php FUERA del orquestador,
 * sin PDO y sin GestorModulos (mismo patrón que
 * tests/fixtures/sidebar_active_state_render.php y
 * tests/fixtures/core_icon_trigger_pair_render.php).
 *
 * El partial sólo pide de $gestor_modulos cinco métodos, así que un doble con
 * esos cinco basta para montarlo con datos sintéticos. Las entradas cubren los
 * tres casos que fija tests/sidebar_menu_rail_render_test.js:
 *
 *   - `panel`     : SIN la clave 'hidden' -> configuración guardada antes de
 *                   CRMUI-061; debe seguir pintándose.
 *   - `clientes`  : 'hidden' => false, con un hijo, para el chevron y el
 *                   contenedor .nxg-rail__children.
 *   - `informes`  : 'hidden' => true -> no se pinta.
 */

require_once __DIR__ . '/../../helpers.php';

$current_group_id = 1;

$gestor_modulos = new class {
    /** @return array<int,array<string,mixed>> */
    public function obtenerNavegacionMovil(?int $groupId = null): array
    {
        return [
            // Sin clave 'hidden': compatibilidad con configuraciones antiguas.
            ['view' => 'panel', 'title' => 'Panel', 'url' => '', 'order' => 10, 'parent_view' => '', 'icon_key' => 'dashboard', 'is_core' => true, 'is_custom' => false],
            ['view' => 'clientes', 'title' => 'Clientes', 'url' => '', 'order' => 20, 'parent_view' => '', 'icon_key' => 'clients', 'is_core' => true, 'is_custom' => false, 'hidden' => false],
            ['view' => 'clientes_activos', 'title' => 'Clientes activos', 'url' => '', 'order' => 21, 'parent_view' => 'clientes', 'icon_key' => 'file', 'is_core' => true, 'is_custom' => false, 'hidden' => false],
            ['view' => 'informes', 'title' => 'Informes ocultos', 'url' => '', 'order' => 30, 'parent_view' => '', 'icon_key' => 'chart', 'is_core' => true, 'is_custom' => false, 'hidden' => true],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function obtenerMontajes(string $punto, ?int $groupId = null): array
    {
        return [];
    }

    /** @return array<string,string> */
    public function obtenerCatalogoIconosSidebar(): array
    {
        $glyph = "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M4 6h16M4 12h16M4 18h16'></path>";

        return [
            'dashboard' => $glyph,
            'clients' => $glyph,
            'chart' => $glyph,
            'file' => $glyph,
        ];
    }

    public function tienePermiso(string $slug, string $permiso, ?int $groupId = null): bool
    {
        return false;
    }

    public function tienePermisoVista(string $viewId, ?int $groupId = null): bool
    {
        return false;
    }
};

include __DIR__ . '/../../views/sidebar_menu.php';
