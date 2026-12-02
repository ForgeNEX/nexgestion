<?php
declare(strict_types=1);
namespace App\Modulos\Developer;
final class ModuleSpecManifestEmitter
{
    /** @return array<string,mixed> */
    public function emit(string $slug, string $name, array $spec): array
    {
        $view = $slug . '_items';
        /*
         * EL PANEL SUSTITUYE AL ACCESO DE SIDEBAR, no lo acompaña. Un módulo
         * de ficha no se navega desde el menú: vive dentro del cliente o del
         * prospecto, y su vista propia queda como destino de «ver todo» y
         * como ancla de sus actions -el manifiesto exige que cada action
         * declare su vista-.
         */
        $host = is_array($spec['host'] ?? null) ? $spec['host'] : null;
        $sidebar = ['id' => $slug . '_sidebar', 'point' => 'sidebar.main', 'title' => $name, 'file' => 'sidebar_link.php', 'order' => 900, 'permission' => $view . '.ver'];
        if ($host !== null) {
            $mounts = [['id' => $slug . '_panel', 'point' => (string) $host['point'], 'tab_id' => $slug, 'title' => $name, 'file' => 'profile_panel.php', 'order' => 900, 'permission' => $view . '.ver']];
        } elseif (($spec['profile'] ?? '') === 'dashboard_charts') {
            /*
             * El widget NO sustituye al acceso de sidebar: un resumen gráfico
             * sin sitio donde mantener sus datos es un dashboard paralelo, que
             * es justo lo que el contrato prohíbe. Van los dos.
             */
            $mounts = [$sidebar, ['id' => $slug . '_widget', 'point' => 'dashboard.widgets', 'title' => $name, 'file' => 'dashboard_widget.php', 'order' => 900, 'permission' => $view . '.ver']];
        } else {
            $mounts = [$sidebar];
        }
        return ['slug' => $slug, 'name' => $name, 'version' => '1.0.0', 'description' => (string) $spec['entity']['plural'], 'icon' => 'clipboard', 'enabled_by_default' => false, 'install_sql_mysql' => 'db/install.mysql.sql', 'install_sql_sqlite' => 'db/install.sqlite.sql', 'uninstall_sql_mysql' => 'db/uninstall.mysql.sql', 'uninstall_sql_sqlite' => 'db/uninstall.sqlite.sql', 'views' => [['id' => $view, 'title' => (string) $spec['entity']['plural'], 'file' => 'items.php', 'menu' => false, 'order' => 900, 'icon' => 'clipboard', 'permissions' => ['ver', 'gestionar']]], 'actions' => [['id' => 'create_item', 'view' => $view, 'file' => 'create_item.php', 'permission' => $view . '.gestionar', 'methods' => ['POST']], ['id' => 'update_item', 'view' => $view, 'file' => 'update_item.php', 'permission' => $view . '.gestionar', 'methods' => ['POST']]], 'mounts' => $mounts, 'depends_on' => ['crm_core'], 'suggests' => [], 'conflicts_with' => [], 'provides' => [], 'consumes' => []];
    }
}
