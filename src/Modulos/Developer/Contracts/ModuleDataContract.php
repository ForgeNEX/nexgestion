<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.data',
    title: 'Datos y CRUD de módulo',
    category: 'runtime',
    description: 'Contrato público para persistencia propia de módulos mediante el scaffold canónico; no expone una conexión o tablas del core.',
    resourceUri: 'crm://developer/contracts/module.data',
    definition: [
        'ownership' => [
            'Los módulos escriben sus propias tablas declaradas en db/install.mysql.sql y db/install.sqlite.sql.',
            'No consultar ni escribir tablas core por nombre; para perfiles usar custom_fields y para otras integraciones consultar contratos públicos.',
            'Para vincular una fila propia con cliente o prospecto usar module.relations; el selector y la validación de servidor siguen la sesión staff y no exponen tablas core.',
            'Los archivos persistentes no viven en el directorio del módulo reemplazable.',
        ],
        'runtime_context' => [
            'staff_view' => ['entry' => 'router.php?view=<view_id>', 'database' => '$pdo es una instancia PDO del tenant ya disponible al incluir una vista declarada.', 'rule' => 'No cargar db.php ni crear otra conexión desde views/*.php.'],
            'staff_action' => ['entry' => 'router.php?view=<view_id>&action=<action_id>', 'database' => '$pdo es la misma instancia PDO del despacho; actions/*.php comienza con el guard local.', 'rule' => 'No buscar module_pdo, module_db, db ni aliases; no abrir una conexión propia.'],
            'library' => ['rule' => 'lib.php recibe PDO como parámetro tipado en funciones de consulta y mutación; no lee globals.'],
            'public_endpoint' => ['rule' => 'No comparte este contexto: seguir la guía de integración y declarar bootstrap/autenticación propios cuando corresponda.'],
        ],
        'workflow' => [
            'scaffold_module y get_module; leer lib.php, actions/_guard.php, una vista y ambos scripts SQL del workspace creado.',
            'Adaptar el CRUD scaffolded; no reemplazar su vista por formularios, tablas o CSS HTML planos. Reutilizar CoreList, CoreForm/CoreAction, CoreHero y data-action-feedback.',
            'En vistas/actions staff usar únicamente $pdo del router; las funciones de lib.php lo reciben como PDO. No probar aliases ni crear conectores.',
            'Mantener consultas, normalización y vocabulario en lib.php con prefijo propio del módulo.',
            'Usar PDO preparado para valores; para ORDER BY resolver sólo una lista blanca; normalizar límite y paginación antes de interpolarlos.',
            'Cada action staff llama al guard local, valida datos y devuelve {ok,message} o {ok:false,error}; no hace echo.',
            'El router vuelve a incluir la vista con module_action_result; la vista emite data-action-feedback y conserva el formulario tras error.',
            'En una escritura compuesta, abrir/confirmar/revertir una transacción sólo si la acción es su propietaria.',
        ],
        'contracts' => [
            'guard' => ['method', 'same_origin_for_mutations', 'authenticated_user', 'enabled_module', 'module_access', 'declared_permission'],
            'action_result' => ['success' => ['ok' => true, 'message' => 'texto seguro'], 'failure' => ['ok' => false, 'error' => 'texto seguro']],
            'list' => ['search' => 'valor enlazado', 'filters' => 'valores enlazados', 'sort' => 'lista blanca', 'pagination' => 'enteros normalizados'],
        ],
        'reference' => [
            'source' => 'scaffold_module',
            'required_workspace_files' => ['lib.php', 'actions/_guard.php', 'actions/create_servicio.php', 'actions/update_servicio.php', 'views/servicios.php', 'db/install.mysql.sql', 'db/install.sqlite.sql'],
            'coverage' => ['persistencia', 'búsqueda', 'paginación', 'permisos', 'feedback HTMX'],
        ],
    ]
)]
final class ModuleDataContract
{
}
