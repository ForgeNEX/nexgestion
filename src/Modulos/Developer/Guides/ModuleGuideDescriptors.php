<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Guides;

use App\Modulos\Developer\McpPublicGuide;

#[McpPublicGuide(
    id: 'module.guide.overview',
    title: 'Visión general de módulos',
    description: 'Contrato transversal, estructura y flujo operativo de módulos externos.',
    resourceUri: 'crm://developer/guides/overview',
    sourcePath: 'modules/README.md',
    contractIds: ['module.manifest', 'module.runtime', 'module.workflow'],
    order: 10
)]
final class ModuleOverviewGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.agent',
    title: 'Inicio para agentes de módulos',
    description: 'Reglas de autoridad y protocolo de trabajo de una IA externa.',
    resourceUri: 'crm://developer/guides/agent-start',
    sourcePath: 'modules/INICIAR_IA.md',
    contractIds: ['module.agent-runtime', 'module.agent.instructions', 'module.rules', 'module.workflow'],
    order: 20
)]
final class ModuleAgentGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.integration',
    title: 'Guía de integración externa',
    description: 'Manifiestos, seguridad, mounts, UI, HTMX y documentación de módulo.',
    resourceUri: 'crm://developer/guides/integration',
    sourcePath: 'modules/EXTERNAL_DEV_GUIDE.md',
    contractIds: ['module.assets', 'module.hooks', 'module.manifest', 'module.relations', 'module.rules', 'module.runtime', 'module.ui', 'module.workflow'],
    order: 30
)]
final class ModuleIntegrationGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.ui',
    title: 'Stack UI público',
    description: 'Primitivas, wrappers y reglas de adopción UI para módulos.',
    resourceUri: 'crm://developer/guides/ui-stack',
    sourcePath: 'modules/STACK_CORE_UI.md',
    contractIds: ['module.assets', 'module.ui'],
    order: 40
)]
final class ModuleUiGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.capabilities',
    title: 'Capacidades core públicas',
    description: 'Capacidades de negocio y runtime que un módulo puede consumir.',
    resourceUri: 'crm://developer/guides/core-capabilities',
    sourcePath: 'modules/CORE_CAPABILITIES.md',
    contractIds: ['module.core-capabilities', 'module.hooks', 'module.runtime'],
    order: 50
)]
final class ModuleCapabilitiesGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.api',
    title: 'Contrato module_api',
    description: 'Contrato público de API, scopes y operaciones declaradas por módulos.',
    resourceUri: 'crm://developer/guides/module-api',
    sourcePath: 'modules/CONTRATO_MODULE_API.md',
    contractIds: ['module.agent-runtime', 'module.module-api'],
    order: 60
)]
final class ModuleApiGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.connection',
    title: 'Conexión MCP para módulos',
    description: 'Transporte, scopes y flujo de conexión de un agente al tenant.',
    resourceUri: 'crm://developer/guides/mcp-connection',
    sourcePath: 'modules/MCP_DEVELOPER_GUIDE.md',
    contractIds: ['module.agent.instructions', 'module.workflow'],
    order: 70
)]
final class ModuleConnectionGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.erp-data',
    title: 'Contrato de datos ERP',
    description: 'Propiedad, mutación y evolución de datos para verticales ERP.',
    resourceUri: 'crm://developer/guides/erp-data',
    sourcePath: 'modules/ERP_DATA_CONTRACT.md',
    contractIds: ['module.rules', 'module.runtime'],
    order: 80
)]
final class ModuleErpDataGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.hooks-catalog',
    title: 'Catálogo ampliado de hooks y mounts',
    description: 'Usos y límites de los puntos de extensión públicos del core.',
    resourceUri: 'crm://developer/guides/hooks-and-mounts',
    sourcePath: 'modules/HOOKS_AND_MOUNTS_CATALOG.md',
    contractIds: ['module.hooks', 'module.manifest'],
    order: 90
)]
final class ModuleHooksCatalogGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.agent-runtime',
    title: 'Runtime IA agéntico',
    description: 'Cómo un módulo aporta contexto y acciones a la IA del CRM.',
    resourceUri: 'crm://developer/guides/agent-runtime',
    sourcePath: 'modules/AI_AGENTIC_RUNTIME.md',
    contractIds: ['module.agent-runtime', 'module.rules'],
    order: 100
)]
final class ModuleAgentRuntimeGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.communications',
    title: 'Correo y comunicaciones',
    description: 'Integración segura de módulos con el runtime común de comunicaciones.',
    resourceUri: 'crm://developer/guides/communications',
    sourcePath: 'modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md',
    contractIds: ['module.communications', 'module.core-capabilities', 'module.runtime', 'module.rules'],
    order: 110
)]
final class ModuleCommunicationsGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.ux-animation',
    title: 'Mapa UX y animaciones',
    description: 'Reglas de movimiento, accesibilidad y rendimiento para vistas de módulos.',
    resourceUri: 'crm://developer/guides/ux-animation',
    sourcePath: 'modules/UX_ANIMATION_MAP.md',
    contractIds: ['module.ui'],
    order: 120
)]
final class ModuleUxAnimationGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.media',
    title: 'Medios para módulos',
    description: 'Persistencia y uso seguro del runtime de medios compartido.',
    resourceUri: 'crm://developer/guides/media',
    sourcePath: 'modules/README_MEDIOS.md',
    contractIds: ['module.rules', 'module.runtime', 'module.ui'],
    order: 130
)]
final class ModuleMediaGuide
{
}

#[McpPublicGuide(
    id: 'module.guide.packaging',
    title: 'Empaquetado local firmado',
    description: 'Crear, inspeccionar y atestar un ZIP local antes de cargarlo manualmente.',
    resourceUri: 'crm://developer/guides/packaging',
    sourcePath: 'modules/MCP_MODULE_PACKAGING.md',
    contractIds: ['module.packaging', 'module.workflow'],
    order: 140
)]
final class ModulePackagingGuide
{
}
