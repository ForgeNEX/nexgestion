<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.example.basic',
    title: 'Ejemplo mínimo de módulo',
    category: 'example',
    description: 'Ejemplo seguro de manifiesto, vista y acción para iniciar un módulo sin copiar código del core.',
    resourceUri: 'crm://developer/examples/basic-module',
    definition: [
        'manifest' => [
            'slug' => 'mi_modulo',
            'name' => 'Mi módulo',
            'version' => '1.0.0',
            'install_sql_mysql' => 'db/install.mysql.sql',
            'install_sql_sqlite' => 'db/install.sqlite.sql',
            'views' => [['id' => 'mi_modulo_inicio', 'title' => 'Inicio', 'icon' => 'grid', 'file' => 'inicio.php', 'menu' => false, 'permissions' => ['ver', 'editar']]],
            'actions' => [['id' => 'guardar', 'view' => 'mi_modulo_inicio', 'file' => 'guardar.php', 'permission' => 'mi_modulo_inicio.editar', 'methods' => ['POST']]],
            'mounts' => [['id' => 'sidebar_link', 'point' => 'sidebar.main', 'title' => 'Mi módulo', 'file' => 'sidebar_link.php', 'permission' => 'mi_modulo_inicio.ver']],
        ],
        'files' => [
            'views/inicio.php' => "<?php\ndeclare(strict_types=1);\n// Componer primitivas públicas del core.\n",
            'actions/guardar.php' => "<?php\ndeclare(strict_types=1);\n\n// El router ya resolvió permiso, método y origen; la action siempre devuelve su contrato.\nreturn ['ok' => true, 'message' => 'Sin cambios pendientes.'];\n",
            'mounts/sidebar_link.php' => "<a href=\"admin.php?view=mi_modulo_inicio\" hx-get=\"router.php?view=mi_modulo_inicio\" hx-target=\"#main-content\" hx-swap=\"innerHTML\" hx-push-url=\"admin.php?view=mi_modulo_inicio\">Mi módulo</a>\n",
            'db/install.mysql.sql' => "-- Instalación MySQL del módulo.\n",
            'db/install.sqlite.sql' => "-- Instalación SQLite del módulo.\n",
        ],
    ]
)]
final class ModuleExampleContract
{
}
