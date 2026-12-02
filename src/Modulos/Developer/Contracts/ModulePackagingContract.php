<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.packaging',
    title: 'Paquete ZIP local firmado',
    category: 'packaging',
    description: 'Formato reproducible para distribuir un módulo local sin subirlo ni instalarlo mediante MCP.',
    resourceUri: 'crm://developer/contracts/module.packaging',
    definition: [
        'format' => 'nexgestion-module-package/v1',
        'root' => '<slug>/',
        'required_files' => ['manifest.json', '.nexgestion-package.json'],
        'workflow' => ['pack_local', 'inspect_local', 'get_package_policy', 'attest_module_package', 'upload_from_modules_session'],
        'invariants' => [
            'El índice ordena paths relativos, SHA-256 y bytes de cada archivo salvo la atestación.',
            'El ZIP tiene una única raíz igual al slug del manifest y no incluye symlinks ni rutas ambiguas.',
            'La atestación firma format, package_sha256, key_id, policy_version y signed_at.',
            'MCP atesta sólo el índice; no recibe el ZIP, no escribe modules_custom y no instala ni activa.',
            'La carga e instalación ocurren manualmente desde la sesión Módulos autorizada.',
        ],
        'script' => 'python3 scripts/nexgestion-module.py pack|inspect|attest',
    ]
)]
final class ModulePackagingContract
{
}
