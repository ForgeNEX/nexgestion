<?php
declare(strict_types=1);

namespace App\Agent;

use App\Api\Settings;
use App\Modulos\GestorModulos;
use PDO;

class AgentManifestRegistry
{
    public function __construct(
        private PDO $pdo,
        private string $rootPath
    ) {
    }

    public function listActions(array $scopes = []): array
    {
        $actions = [];
        foreach ($this->coreActionDefinitions() as $definition) {
            $definition = $this->attachProtocolControls($definition);
            $definition['enabled_for_key'] = $this->isActionEnabledForScopes($definition, $scopes);
            $actions[] = $definition;
        }
        return $actions;
    }

    public function getAction(string $actionId): ?array
    {
        $actionId = strtolower(trim($actionId));
        if ($actionId === '') {
            return null;
        }
        foreach ($this->coreActionDefinitions() as $definition) {
            if (($definition['id'] ?? '') === $actionId) {
                return $this->attachProtocolControls($definition);
            }
        }
        return null;
    }

    public function listModuleManifests(): array
    {
        $items = [];
        try {
            $manager = GestorModulos::compartido($this->pdo, $this->rootPath);
            foreach ($manager->obtenerModulos() as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (!($row['installed'] ?? false) || !($row['enabled'] ?? false)) {
                    continue;
                }
                $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
                $modulePath = trim((string) ($metadata['path'] ?? ''));
                if ($modulePath === '') {
                    continue;
                }
                $manifestPath = rtrim($modulePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'manifest.json';
                if (!is_file($manifestPath)) {
                    continue;
                }
                $raw = file_get_contents($manifestPath);
                $manifest = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($manifest)) {
                    continue;
                }
                $items[] = $this->normalizeModuleManifest($row, $manifest);
            }
        } catch (\Throwable) {
            return [];
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        return $items;
    }

    public function getModuleManifest(string $moduleSlug): ?array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        if ($moduleSlug === '') {
            return null;
        }

        foreach ($this->listModuleManifests() as $module) {
            if (strtolower(trim((string) ($module['slug'] ?? ''))) === $moduleSlug) {
                return $module;
            }
        }

        return null;
    }

    public function getModuleView(string $moduleSlug, string $viewId): ?array
    {
        $module = $this->getModuleManifest($moduleSlug);
        if (!is_array($module)) {
            return null;
        }

        $viewId = strtolower(trim($viewId));
        if ($viewId === '') {
            return null;
        }

        foreach ((array) (($module['legacy_discovery']['views'] ?? [])) as $view) {
            if (!is_array($view)) {
                continue;
            }
            if (strtolower(trim((string) ($view['id'] ?? ''))) === $viewId) {
                return $view;
            }
        }

        return null;
    }

    private function coreActionDefinitions(): array
    {
        return [
            [
                'id' => 'list_mail_threads',
                'title' => 'Listar hilos de correo',
                'description' => 'Consulta la bandeja unificada del CRM con filtros operativos sobre hilos de correo sincronizados por IMAP.',
                'entity_type' => 'mail_thread',
                'required_scopes' => ['mailboxes:read'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => [],
                    'properties' => ['page', 'limit', 'mailbox_id', 'status', 'needs_reply', 'entity_type', 'entity_id', 'q'],
                ],
            ],
            [
                'id' => 'read_mail_thread',
                'title' => 'Leer hilo de correo',
                'description' => 'Devuelve detalle de un hilo y sus mensajes normalizados, incluyendo adjuntos como metadatos y opcionalmente contenido inline seguro bajo demanda.',
                'entity_type' => 'mail_thread',
                'required_scopes' => ['mailboxes:read'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['thread_id'],
                    'properties' => ['thread_id', 'messages_limit', 'include_attachment_content', 'attachment_max_bytes'],
                ],
            ],
            [
                'id' => 'read_mail_message',
                'title' => 'Leer mensaje de correo',
                'description' => 'Devuelve un mensaje concreto del dominio de correo con su hilo asociado, sus enlaces CRM y metadatos de adjuntos para contexto agentico.',
                'entity_type' => 'mail_message',
                'required_scopes' => ['mailboxes:read'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id', 'include_attachment_content', 'attachment_max_bytes'],
                ],
            ],
            [
                'id' => 'read_mail_attachment',
                'title' => 'Leer adjunto de correo',
                'description' => 'Devuelve un adjunto del dominio de correo. Siempre expone metadatos; el contenido solo se embebe si se solicita, el MIME es compatible y el tamaño entra dentro del límite seguro.',
                'entity_type' => 'mail_attachment',
                'required_scopes' => ['mailboxes:read'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['attachment_id'],
                    'properties' => ['attachment_id', 'include_content', 'max_bytes'],
                ],
            ],
            [
                'id' => 'reply_mail_thread',
                'title' => 'Responder hilo de correo',
                'description' => 'Responde un hilo de correo usando el SMTP del CRM y conserva threading, auditoría y enlace con entidades core.',
                'entity_type' => 'mail_thread',
                'required_scopes' => ['mailboxes:reply'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['thread_id'],
                    'properties' => ['thread_id', 'subject', 'text_body', 'body', 'html_body', 'to_email', 'to_name', 'source', 'log_as_interaction', 'summary', 'attachment_ids', 'attachments'],
                    'one_of_required' => ['text_body', 'body', 'html_body'],
                ],
            ],
            [
                'id' => 'forward_mail_message',
                'title' => 'Reenviar mensaje de correo',
                'description' => 'Reenvía un mensaje concreto usando el SMTP del CRM, pudiendo incluir los adjuntos originales ya guardados en el dominio mail.',
                'entity_type' => 'mail_message',
                'required_scopes' => ['mailboxes:reply'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['message_id', 'to_email'],
                    'properties' => ['message_id', 'to_email', 'to_name', 'subject', 'text_body', 'body', 'html_body', 'include_original_attachments', 'attachment_ids', 'attachments', 'source', 'log_as_interaction', 'summary'],
                ],
            ],
            [
                'id' => 'assign_mail_thread',
                'title' => 'Asignar hilo de correo',
                'description' => 'Asigna o libera un hilo de correo a un usuario del staff para ordenar la operativa del buzón.',
                'entity_type' => 'mail_thread',
                'required_scopes' => ['mailboxes:manage'],
                'ui_visible_in' => ['configuracion_general'],
                'input' => [
                    'required' => ['thread_id'],
                    'properties' => ['thread_id', 'user_id'],
                ],
            ],
            [
                'id' => 'link_mail_thread_to_entity',
                'title' => 'Enlazar hilo de correo a entidad',
                'description' => 'Marca una entidad CRM como primaria del hilo para dar continuidad a clientes, prospectos, tickets o documentos comerciales.',
                'entity_type' => 'mail_thread',
                'required_scopes' => ['mailboxes:manage'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos', 'tickets'],
                'input' => [
                    'required' => ['thread_id', 'entity_type', 'entity_id'],
                    'properties' => ['thread_id', 'entity_type', 'entity_id'],
                ],
            ],
            [
                'id' => 'convert_mail_thread_to_ticket',
                'title' => 'Convertir hilo de correo en ticket',
                'description' => 'Crea un ticket desde un hilo de correo y deja el thread enlazado al caso de soporte resultante.',
                'entity_type' => 'ticket',
                'required_scopes' => ['mailboxes:manage', 'tickets:write'],
                'ui_visible_in' => ['configuracion_general', 'tickets'],
                'input' => [
                    'required' => ['thread_id'],
                    'properties' => ['thread_id', 'subject', 'message', 'department', 'priority', 'name', 'email', 'created_by_user_id', 'source'],
                ],
            ],
            [
                'id' => 'link_mail_message_to_entity',
                'title' => 'Enlazar mensaje de correo a entidad',
                'description' => 'Vincula un correo concreto con una entidad CRM, con opción de promover ese enlace como entidad principal del hilo.',
                'entity_type' => 'mail_message',
                'required_scopes' => ['mailboxes:manage'],
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos', 'tickets'],
                'input' => [
                    'required' => ['message_id', 'entity_type', 'entity_id'],
                    'properties' => ['message_id', 'entity_type', 'entity_id', 'set_primary'],
                ],
            ],
            [
                'id' => 'convert_mail_message_to_ticket',
                'title' => 'Convertir mensaje de correo en ticket',
                'description' => 'Genera un ticket desde un mensaje concreto y reutiliza el hilo asociado como contexto conversacional del caso.',
                'entity_type' => 'ticket',
                'required_scopes' => ['mailboxes:manage', 'tickets:write'],
                'ui_visible_in' => ['configuracion_general', 'tickets'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id', 'subject', 'message', 'department', 'priority', 'name', 'email', 'created_by_user_id', 'source'],
                ],
            ],
            [
                'id' => 'summarize_corechat_topic',
                'title' => 'Resumir topic de CoreChat',
                'description' => 'Lee un topic de CoreChat y devuelve un resumen operativo estructurado.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:read'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id'],
                    'properties' => ['topic_id', 'limit'],
                ],
            ],
            [
                'id' => 'post_corechat_message',
                'title' => 'Publicar mensaje en CoreChat',
                'description' => 'Escribe un mensaje en un topic de CoreChat usando texto simple o body_json, con soporte para reply_to_message_id, menciones y hashtags.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id'],
                    'properties' => ['topic_id', 'text', 'body', 'body_json', 'mentions', 'hashtags', 'reply_to_message_id'],
                    'one_of_required' => ['text', 'body_json'],
                    'notes' => [
                        'Debes enviar al menos `text` o `body_json` para publicar un mensaje válido.',
                    ],
                ],
            ],
            [
                'id' => 'post_corechat_topic_summary',
                'title' => 'Publicar resumen de topic en CoreChat',
                'description' => 'Resume un topic y publica ese resumen como nuevo mensaje en el propio CoreChat.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id'],
                    'properties' => ['topic_id', 'limit', 'heading', 'reply_to_message_id'],
                ],
            ],
            [
                'id' => 'create_corechat_channel',
                'title' => 'Crear canal de CoreChat',
                'description' => 'Crea un nuevo canal operativo en CoreChat.',
                'entity_type' => 'corechat_channel',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['title'],
                    'properties' => ['title', 'description', 'channel_kind'],
                ],
            ],
            [
                'id' => 'rename_corechat_channel',
                'title' => 'Renombrar canal de CoreChat',
                'description' => 'Cambia el nombre visible de un canal de CoreChat.',
                'entity_type' => 'corechat_channel',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['channel_id', 'title'],
                    'properties' => ['channel_id', 'title'],
                ],
            ],
            [
                'id' => 'archive_corechat_channel',
                'title' => 'Archivar canal de CoreChat',
                'description' => 'Archiva un canal de CoreChat manteniendo su historial.',
                'entity_type' => 'corechat_channel',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['channel_id'],
                    'properties' => ['channel_id'],
                ],
            ],
            [
                'id' => 'delete_corechat_channel',
                'title' => 'Eliminar canal de CoreChat',
                'description' => 'Elimina un canal de CoreChat si el usuario vinculado tiene permisos.',
                'entity_type' => 'corechat_channel',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['channel_id'],
                    'properties' => ['channel_id'],
                ],
            ],
            [
                'id' => 'create_corechat_topic',
                'title' => 'Crear topic de CoreChat',
                'description' => 'Crea un topic en un canal, opcionalmente compartido con cliente.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['channel_id', 'title'],
                    'properties' => ['channel_id', 'title', 'audience_scope', 'shared_client_id'],
                ],
            ],
            [
                'id' => 'rename_corechat_topic',
                'title' => 'Renombrar topic de CoreChat',
                'description' => 'Actualiza el título de un topic de CoreChat.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id', 'title'],
                    'properties' => ['topic_id', 'title'],
                ],
            ],
            [
                'id' => 'archive_corechat_topic',
                'title' => 'Archivar topic de CoreChat',
                'description' => 'Marca un topic como archivado.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id'],
                    'properties' => ['topic_id'],
                ],
            ],
            [
                'id' => 'delete_corechat_topic',
                'title' => 'Eliminar topic de CoreChat',
                'description' => 'Elimina un topic de CoreChat.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id'],
                    'properties' => ['topic_id'],
                ],
            ],
            [
                'id' => 'move_corechat_topic',
                'title' => 'Mover topic de CoreChat',
                'description' => 'Mueve un topic a otro canal de CoreChat.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id', 'target_channel_id'],
                    'properties' => ['topic_id', 'target_channel_id'],
                ],
            ],
            [
                'id' => 'set_corechat_topic_status',
                'title' => 'Cambiar estado de topic CoreChat',
                'description' => 'Actualiza el estado operativo de un topic entre open, resolved o archived.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:admin'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id', 'status'],
                    'properties' => ['topic_id', 'status'],
                ],
            ],
            [
                'id' => 'set_corechat_topic_follow_mode',
                'title' => 'Cambiar seguimiento de topic CoreChat',
                'description' => 'Configura el seguimiento personal de un topic como watching, participating o muted.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id', 'follow_mode'],
                    'properties' => ['topic_id', 'follow_mode'],
                ],
            ],
            [
                'id' => 'create_corechat_task',
                'title' => 'Crear tarea desde CoreChat',
                'description' => 'Crea una tarea operativa y publica una respuesta en el topic mencionando la tarea y sus asignados.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write', 'corechat:write'],
                'ui_visible_in' => ['corechat', 'tareas', 'calendario'],
                'input' => [
                    'required' => ['topic_id', 'title'],
                    'properties' => ['topic_id', 'title', 'description', 'status', 'priority', 'start_at', 'due_at', 'client_id', 'prospect_id', 'category_id', 'assignee_ids', 'reply_to_message_id', 'chat_message', 'hashtags'],
                ],
            ],
            [
                'id' => 'edit_corechat_message',
                'title' => 'Editar mensaje de CoreChat',
                'description' => 'Edita un mensaje existente en CoreChat y reindexa sus menciones y hashtags.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id', 'text', 'body', 'body_json', 'mentions', 'hashtags'],
                ],
            ],
            [
                'id' => 'delete_corechat_message',
                'title' => 'Eliminar mensaje de CoreChat',
                'description' => 'Elimina un mensaje de CoreChat. Reservado a usuarios con permisos suficientes.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id'],
                ],
            ],
            [
                'id' => 'support_corechat_message',
                'title' => 'Apoyar mensaje de CoreChat',
                'description' => 'Activa o quita el apoyo/reacción ligera de un mensaje en CoreChat.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id', 'support'],
                ],
            ],
            [
                'id' => 'favorite_corechat_message',
                'title' => 'Favorito de mensaje CoreChat',
                'description' => 'Marca o desmarca un mensaje de CoreChat como favorito personal.',
                'entity_type' => 'corechat_message',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['message_id'],
                    'properties' => ['message_id', 'favorite'],
                ],
            ],
            [
                'id' => 'run_corechat_command',
                'title' => 'Comando rápido de CoreChat',
                'description' => 'Ejecuta un comando operativo breve sobre un topic: resolve_topic, archive_topic, watch_topic, mute_topic, post_summary o create_task.',
                'entity_type' => 'corechat_topic',
                'required_scopes' => ['corechat:write'],
                'ui_visible_in' => ['corechat'],
                'input' => [
                    'required' => ['topic_id', 'command'],
                    'properties' => ['topic_id', 'command', 'limit', 'heading', 'reply_to_message_id', 'title', 'description', 'priority', 'status', 'assignee_ids', 'chat_message', 'hashtags'],
                ],
            ],
            [
                'id' => 'convert_proposal_to_budget_and_send',
                'title' => 'Convertir propuesta, crear presupuesto y enviarlo',
                'description' => 'Convierte una propuesta en presupuesto y lo envía por correo en una sola operación.',
                'entity_type' => 'budget',
                'required_scopes' => ['commercial_documents:write', 'emails:send'],
                'ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['proposal_id'],
                    'properties' => ['proposal_id', 'title', 'description', 'footer_terms', 'status', 'proposal_status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items', 'force', 'to_email', 'to_name', 'subject', 'message', 'log_as_interaction', 'source'],
                ],
            ],
            [
                'id' => 'create_and_send_proposal',
                'title' => 'Crear y enviar propuesta',
                'description' => 'Crea una propuesta comercial y la envía por correo en una sola operación.',
                'entity_type' => 'proposal',
                'required_scopes' => ['commercial_documents:write', 'emails:send'],
                'ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['title', 'items'],
                    'properties' => ['title', 'description', 'footer_terms', 'status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items', 'to_email', 'to_name', 'subject', 'message', 'log_as_interaction', 'source'],
                ],
            ],
            [
                'id' => 'create_and_send_budget',
                'title' => 'Crear y enviar presupuesto',
                'description' => 'Crea un presupuesto comercial y lo envía por correo en una sola operación.',
                'entity_type' => 'budget',
                'required_scopes' => ['commercial_documents:write', 'emails:send'],
                'ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['title', 'items'],
                    'properties' => ['title', 'description', 'footer_terms', 'status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items', 'to_email', 'to_name', 'subject', 'message', 'log_as_interaction', 'source'],
                ],
            ],
            [
                'id' => 'convert_proposal_to_budget',
                'title' => 'Convertir propuesta en presupuesto',
                'description' => 'Genera un presupuesto a partir de una propuesta existente y conserva la trazabilidad comercial.',
                'entity_type' => 'budget',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['propuestas_presupuestos'],
                'input' => [
                    'required' => ['proposal_id'],
                    'properties' => ['proposal_id', 'title', 'description', 'footer_terms', 'status', 'proposal_status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items', 'force'],
                ],
            ],
            [
                'id' => 'create_proposal',
                'title' => 'Crear propuesta',
                'description' => 'Crea una propuesta comercial con líneas, totales y entidad vinculada.',
                'entity_type' => 'proposal',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['propuestas_presupuestos'],
                'input' => [
                    'required' => ['title', 'items'],
                    'properties' => ['title', 'description', 'footer_terms', 'status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items'],
                ],
            ],
            [
                'id' => 'create_budget',
                'title' => 'Crear presupuesto',
                'description' => 'Crea un presupuesto comercial con líneas, totales y entidad vinculada.',
                'entity_type' => 'budget',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['propuestas_presupuestos'],
                'input' => [
                    'required' => ['title', 'items'],
                    'properties' => ['title', 'description', 'footer_terms', 'status', 'currency', 'discount_type', 'discount_value', 'valid_until', 'client_id', 'prospect_id', 'items'],
                ],
            ],
            [
                'id' => 'list_commercial_documents',
                'title' => 'Listar documentos comerciales',
                'description' => 'Lista propuestas y presupuestos con filtros y paginación usando el servicio core de documentos.',
                'entity_type' => 'commercial_document',
                'required_scopes' => ['commercial_documents:read'],
                'ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
                'input' => [
                    'properties' => ['document_type', 'type', 'status', 'q', 'client_id', 'prospect_id', 'page', 'limit'],
                ],
            ],
            [
                'id' => 'read_commercial_document',
                'title' => 'Leer documento comercial',
                'description' => 'Devuelve el detalle completo de una propuesta o presupuesto mediante el servicio core.',
                'entity_type' => 'commercial_document',
                'required_scopes' => ['commercial_documents:read'],
                'ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['document_type', 'document_id'],
                    'properties' => ['document_type', 'type', 'document_id', 'id'],
                ],
            ],
            [
                'id' => 'list_expenses',
                'title' => 'Listar gastos',
                'description' => 'Consulta los gastos operativos del espacio de trabajo con filtros y paginación.',
                'entity_type' => 'expense',
                'required_scopes' => ['commercial_documents:read'],
                'ui_visible_in' => ['gestion'],
                'input' => [
                    'required' => [],
                    'properties' => ['q', 'category', 'currency', 'client_id', 'prospect_id', 'date_from', 'date_to', 'page', 'limit'],
                ],
            ],
            [
                'id' => 'read_expense',
                'title' => 'Leer gasto',
                'description' => 'Devuelve el detalle de un gasto operativo.',
                'entity_type' => 'expense',
                'required_scopes' => ['commercial_documents:read'],
                'ui_visible_in' => ['gestion'],
                'input' => [
                    'required' => ['expense_id'],
                    'properties' => ['expense_id'],
                ],
            ],
            [
                'id' => 'create_expense',
                'title' => 'Crear gasto',
                'description' => 'Registra un gasto individual o varias líneas de gasto en una única operación.',
                'entity_type' => 'expense',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['gestion'],
                'input' => [
                    'required' => [],
                    'properties' => ['title', 'description', 'category', 'tags', 'amount', 'currency', 'expense_date', 'client_id', 'prospect_id', 'lines'],
                ],
            ],
            [
                'id' => 'update_expense',
                'title' => 'Actualizar gasto',
                'description' => 'Actualiza los datos de un gasto operativo existente.',
                'entity_type' => 'expense',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['gestion'],
                'input' => [
                    'required' => ['expense_id'],
                    'properties' => ['expense_id', 'title', 'description', 'category', 'tags', 'amount', 'currency', 'expense_date', 'client_id', 'prospect_id'],
                ],
            ],
            [
                'id' => 'delete_expense',
                'title' => 'Eliminar gasto',
                'description' => 'Elimina un gasto operativo para corregir un registro erróneo.',
                'entity_type' => 'expense',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['gestion'],
                'input' => [
                    'required' => ['expense_id'],
                    'properties' => ['expense_id'],
                ],
            ],
            [
                'id' => 'update_commercial_document_status',
                'title' => 'Actualizar estado de documento comercial',
                'description' => 'Modifica el estado operativo de una propuesta o presupuesto existente.',
                'entity_type' => 'commercial_document',
                'required_scopes' => ['commercial_documents:write'],
                'ui_visible_in' => ['propuestas_presupuestos'],
                'input' => [
                    'required' => ['document_type', 'document_id', 'status'],
                    'properties' => ['document_type', 'document_id', 'status'],
                ],
            ],
            [
                'id' => 'send_commercial_document',
                'title' => 'Enviar documento comercial',
                'description' => 'Envía por correo una propuesta o presupuesto y registra la acción en el CRM.',
                'entity_type' => 'commercial_document',
                'required_scopes' => ['commercial_documents:write', 'emails:send'],
                'ui_visible_in' => ['propuestas_presupuestos'],
                'input' => [
                    'required' => ['document_type', 'document_id'],
                    'properties' => ['document_type', 'document_id', 'to_email', 'to_name', 'subject', 'message', 'log_as_interaction', 'source'],
                ],
            ],
            [
                'id' => 'send_followup_email_and_log_interaction',
                'title' => 'Enviar seguimiento y registrar interacción',
                'description' => 'Envía un correo de seguimiento y registra la interacción comercial asociada.',
                'entity_type' => 'interaction',
                'required_scopes' => ['emails:send'],
                'required_scopes_any' => ['clients:write', 'prospects:write'],
                'ui_visible_in' => ['clientes', 'prospectos'],
                'input' => [
                    'required' => ['to_email', 'subject'],
                    'properties' => ['to_email', 'to_name', 'subject', 'text_body', 'body', 'html_body', 'client_id', 'prospect_id', 'summary', 'interaction_summary', 'interaction_type', 'interaction_outcome', 'next_step', 'next_step_at', 'source'],
                ],
            ],
            [
                'id' => 'send_email',
                'title' => 'Enviar correo saliente',
                'description' => 'Envía un correo saliente y opcionalmente registra interacción sobre cliente o prospecto.',
                'entity_type' => 'email_log',
                'required_scopes' => ['emails:send'],
                'ui_visible_in' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
                'input' => [
                    'required' => ['to_email', 'subject'],
                    'properties' => ['to_email', 'to_name', 'subject', 'text_body', 'body', 'html_body', 'client_id', 'prospect_id', 'commercial_document_type', 'commercial_document_id', 'log_as_interaction', 'summary', 'source'],
                ],
            ],
            [
                'id' => 'list_campaigns',
                'title' => 'Listar campañas email',
                'description' => 'Consulta campañas del CRM con estado, proveedor y métricas de entrega.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:read'],
                'ui_visible_in' => ['mensajes', 'clientes', 'prospectos'],
                'input' => [
                    'required' => [],
                    'properties' => ['page', 'limit', 'status', 'provider', 'q'],
                ],
            ],
            [
                'id' => 'read_campaign',
                'title' => 'Leer campaña email',
                'description' => 'Devuelve el detalle de una campaña, con opción de incluir entregas y eventos.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:read'],
                'ui_visible_in' => ['mensajes', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id', 'include'],
                ],
            ],
            [
                'id' => 'create_campaign',
                'title' => 'Crear campaña email',
                'description' => 'Crea una campaña con filtros, canal y opcionalmente la despacha en la misma operación.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['subject', 'content'],
                    'properties' => ['subject', 'content', 'filters', 'filter_province', 'filter_city', 'province', 'city', 'tags', 'template_key', 'template_id', 'delivery_provider', 'drip_rate', 'scheduled_at', 'dispatch_now'],
                ],
            ],
            [
                'id' => 'update_campaign',
                'title' => 'Actualizar campaña email',
                'description' => 'Edita asunto, contenido, filtros o programación de una campaña existente.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id', 'subject', 'content', 'filters', 'filter_province', 'filter_city', 'province', 'city', 'tags', 'template_key', 'template_id', 'delivery_provider', 'drip_rate', 'scheduled_at', 'status'],
                ],
            ],
            [
                'id' => 'dispatch_campaign',
                'title' => 'Despachar campaña email',
                'description' => 'Encola una campaña para envío real respetando filtros, consentimiento y supresiones.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'pause_campaign',
                'title' => 'Pausar campaña email',
                'description' => 'Pausa una campaña en curso o programada.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'resume_campaign',
                'title' => 'Reanudar campaña email',
                'description' => 'Reanuda una campaña pausada y vuelve a ponerla en proceso.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'cancel_campaign',
                'title' => 'Cancelar campaña email',
                'description' => 'Cancela una campaña y detiene entregas pendientes cuando aplique.',
                'entity_type' => 'email_campaign',
                'required_scopes' => ['campaigns:write'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'read_campaign_deliveries',
                'title' => 'Leer entregas de campaña',
                'description' => 'Lista entregas técnicas generadas por una campaña.',
                'entity_type' => 'email_campaign_delivery',
                'required_scopes' => ['campaigns:read'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'read_campaign_events',
                'title' => 'Leer eventos de campaña',
                'description' => 'Consulta eventos de proveedor y trazas de una campaña enviada.',
                'entity_type' => 'email_campaign_event',
                'required_scopes' => ['campaigns:read'],
                'ui_visible_in' => ['mensajes'],
                'input' => [
                    'required' => ['campaign_id'],
                    'properties' => ['campaign_id'],
                ],
            ],
            [
                'id' => 'list_form_templates',
                'title' => 'Listar plantillas de formularios',
                'description' => 'Devuelve las plantillas base disponibles para construir formularios en el CRM.',
                'entity_type' => 'form_template',
                'required_scopes' => ['forms:read'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => [],
                    'properties' => [],
                ],
            ],
            [
                'id' => 'list_forms',
                'title' => 'Listar formularios',
                'description' => 'Consulta los formularios internos del CRM filtrando por texto, estado o responsable.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:read'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => [],
                    'properties' => ['q', 'status', 'owner_user_id', 'page', 'limit'],
                ],
            ],
            [
                'id' => 'read_form',
                'title' => 'Leer formulario',
                'description' => 'Devuelve un formulario concreto con su esquema actual, versión publicada y enlaces públicos.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:read'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id'],
                ],
            ],
            [
                'id' => 'create_form',
                'title' => 'Crear formulario',
                'description' => 'Crea un formulario vertical del CRM usando esquema directo o una plantilla base.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:write'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['name'],
                    'properties' => ['name', 'description', 'template_slug', 'schema', 'schema_json', 'publish', 'status', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'update_form',
                'title' => 'Actualizar formulario',
                'description' => 'Edita metadatos o esquema de un formulario existente y genera una nueva versión interna.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:write'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id', 'name', 'description', 'template_slug', 'schema', 'schema_json', 'publish', 'status', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'delete_form',
                'title' => 'Eliminar formulario',
                'description' => 'Archiva lógicamente un formulario sin romper los envíos históricos ya recibidos.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:write'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id'],
                ],
            ],
            [
                'id' => 'duplicate_form',
                'title' => 'Duplicar formulario',
                'description' => 'Crea una copia operativa de un formulario existente para reutilizar estructura o contenido.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:write'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id', 'name', 'description', 'owner_user_id', 'publish', 'status'],
                ],
            ],
            [
                'id' => 'publish_form',
                'title' => 'Publicar formulario',
                'description' => 'Publica una nueva versión vigente del formulario y sincroniza el enlace público principal.',
                'entity_type' => 'form',
                'required_scopes' => ['forms:publish'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id', 'schema', 'schema_json', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'create_form_public_link',
                'title' => 'Crear enlace público de formulario',
                'description' => 'Genera un enlace público directo para compartir un formulario con invitados externos.',
                'entity_type' => 'form_public_link',
                'required_scopes' => ['forms:publish'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['form_id'],
                    'properties' => ['form_id', 'source_label', 'expires_at'],
                ],
            ],
            [
                'id' => 'list_form_submissions',
                'title' => 'Listar envíos de formularios',
                'description' => 'Consulta los envíos recibidos, con filtros por formulario, estado, asignado o relación CRM.',
                'entity_type' => 'form_submission',
                'required_scopes' => ['forms:responses:read'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => [],
                    'properties' => ['form_id', 'q', 'status', 'assigned_user_id', 'client_id', 'prospect_id', 'relation_status', 'page', 'limit'],
                ],
            ],
            [
                'id' => 'read_form_submission',
                'title' => 'Leer envío de formulario',
                'description' => 'Devuelve un envío concreto con snapshot de esquema, respuestas y relación CRM resuelta.',
                'entity_type' => 'form_submission',
                'required_scopes' => ['forms:responses:read'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['submission_id'],
                    'properties' => ['submission_id'],
                ],
            ],
            [
                'id' => 'update_form_submission',
                'title' => 'Actualizar envío de formulario',
                'description' => 'Cambia estado o responsable operativo de un envío recibido.',
                'entity_type' => 'form_submission',
                'required_scopes' => ['forms:responses:write'],
                'ui_visible_in' => ['formularios'],
                'input' => [
                    'required' => ['submission_id'],
                    'properties' => ['submission_id', 'status', 'assigned_user_id'],
                ],
            ],
            [
                'id' => 'link_form_submission_entity',
                'title' => 'Vincular envío a entidad CRM',
                'description' => 'Relaciona manualmente un envío con un cliente o lead del CRM cuando la autoasociación no basta.',
                'entity_type' => 'form_submission',
                'required_scopes' => ['forms:responses:write'],
                'ui_visible_in' => ['formularios', 'clientes', 'prospectos'],
                'input' => [
                    'required' => ['submission_id', 'entity_type', 'entity_id'],
                    'properties' => ['submission_id', 'entity_type', 'entity_id'],
                ],
            ],
            [
                'id' => 'list_knowledge_books',
                'title' => 'Listar bibliotecas de conocimiento',
                'description' => 'Consulta las bibliotecas del dominio knowledge con sus grants portal y estado editorial.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => [],
                    'properties' => ['q', 'status', 'visibility'],
                ],
            ],
            [
                'id' => 'read_knowledge_book',
                'title' => 'Leer biblioteca de conocimiento',
                'description' => 'Devuelve una biblioteca concreta con permisos, miembros y metadatos editoriales.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id'],
                    'properties' => ['book_id'],
                ],
            ],
            [
                'id' => 'create_knowledge_book',
                'title' => 'Crear biblioteca de conocimiento',
                'description' => 'Da de alta una nueva biblioteca dentro de la base de conocimiento corporativa.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['title'],
                    'properties' => ['title', 'slug', 'description', 'status', 'visibility', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'update_knowledge_book',
                'title' => 'Actualizar biblioteca de conocimiento',
                'description' => 'Edita los metadatos y estado editorial de una biblioteca existente.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id'],
                    'properties' => ['book_id', 'title', 'slug', 'description', 'status', 'visibility', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'delete_knowledge_book',
                'title' => 'Eliminar biblioteca de conocimiento',
                'description' => 'Elimina una biblioteca vacía de la base de conocimiento.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id'],
                    'properties' => ['book_id'],
                ],
            ],
            [
                'id' => 'save_knowledge_book_members',
                'title' => 'Guardar miembros de biblioteca',
                'description' => 'Asigna el equipo editor con acceso granular a una biblioteca.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id', 'member_ids'],
                    'properties' => ['book_id', 'member_ids'],
                ],
            ],
            [
                'id' => 'publish_knowledge_book_portal',
                'title' => 'Publicar biblioteca en portal',
                'description' => 'Asigna clientes portal con acceso readonly a una biblioteca publicada.',
                'entity_type' => 'knowledge_book',
                'required_scopes' => ['knowledge:publish'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id', 'client_ids'],
                    'properties' => ['book_id', 'client_ids'],
                ],
            ],
            [
                'id' => 'list_knowledge_articles',
                'title' => 'Listar artículos de conocimiento',
                'description' => 'Consulta artículos del dominio knowledge filtrando por biblioteca, estado o visibilidad.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => [],
                    'properties' => ['q', 'status', 'visibility', 'book_id'],
                ],
            ],
            [
                'id' => 'read_knowledge_article',
                'title' => 'Leer artículo de conocimiento',
                'description' => 'Devuelve un artículo concreto con biblioteca asociada, miembros y grants portal.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['article_id'],
                    'properties' => ['article_id'],
                ],
            ],
            [
                'id' => 'create_knowledge_article',
                'title' => 'Crear artículo de conocimiento',
                'description' => 'Crea un artículo dentro de una biblioteca para agrupar páginas o procedimientos.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id', 'title'],
                    'properties' => ['book_id', 'title', 'slug', 'summary', 'status', 'visibility', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'update_knowledge_article',
                'title' => 'Actualizar artículo de conocimiento',
                'description' => 'Edita un artículo existente de la base de conocimiento.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['article_id'],
                    'properties' => ['article_id', 'book_id', 'title', 'slug', 'summary', 'status', 'visibility', 'owner_user_id'],
                ],
            ],
            [
                'id' => 'delete_knowledge_article',
                'title' => 'Eliminar artículo de conocimiento',
                'description' => 'Elimina un artículo vacío sin páginas asignadas.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['article_id'],
                    'properties' => ['article_id'],
                ],
            ],
            [
                'id' => 'save_knowledge_article_members',
                'title' => 'Guardar miembros de artículo',
                'description' => 'Asigna miembros editores a un artículo concreto.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['article_id', 'member_ids'],
                    'properties' => ['article_id', 'member_ids'],
                ],
            ],
            [
                'id' => 'publish_knowledge_article_portal',
                'title' => 'Publicar artículo en portal',
                'description' => 'Asigna clientes portal con acceso readonly a un artículo concreto.',
                'entity_type' => 'knowledge_article',
                'required_scopes' => ['knowledge:publish'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['article_id', 'client_ids'],
                    'properties' => ['article_id', 'client_ids'],
                ],
            ],
            [
                'id' => 'list_knowledge_pages',
                'title' => 'Listar páginas de conocimiento',
                'description' => 'Lista páginas del dominio knowledge con filtros por texto, tag, biblioteca o artículo.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => [],
                    'properties' => ['q', 'status', 'visibility', 'book_id', 'article_id', 'tag'],
                ],
            ],
            [
                'id' => 'read_knowledge_page',
                'title' => 'Leer página de conocimiento',
                'description' => 'Devuelve una página concreta con contenido, pasos, tags y adjuntos como metadatos.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id'],
                    'properties' => ['page_id'],
                ],
            ],
            [
                'id' => 'create_knowledge_page',
                'title' => 'Crear página de conocimiento',
                'description' => 'Crea una nueva página documental dentro de un artículo de knowledge.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['book_id', 'article_id', 'title'],
                    'properties' => ['book_id', 'article_id', 'title', 'slug', 'summary', 'status', 'visibility', 'page_type', 'review_due_at', 'expires_at', 'owner_user_id', 'content_html', 'content_json', 'content_text'],
                ],
            ],
            [
                'id' => 'update_knowledge_page',
                'title' => 'Actualizar página de conocimiento',
                'description' => 'Actualiza el borrador de trabajo de una página; para exponerlo hay que publicar una revisión aparte.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id'],
                    'properties' => ['page_id', 'book_id', 'article_id', 'title', 'slug', 'summary', 'status', 'visibility', 'page_type', 'review_due_at', 'expires_at', 'owner_user_id', 'content_html', 'content_json', 'content_text'],
                ],
            ],
            [
                'id' => 'publish_knowledge_page',
                'title' => 'Publicar revisión de conocimiento',
                'description' => 'Congela el borrador actual como revisión publicada para el equipo y, si aplica, para el portal.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:publish'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id'],
                    'properties' => ['page_id', 'publication_note'],
                ],
            ],
            [
                'id' => 'delete_knowledge_page',
                'title' => 'Eliminar página de conocimiento',
                'description' => 'Elimina una página que ya no tiene pasos activos asociados.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id'],
                    'properties' => ['page_id'],
                ],
            ],
            [
                'id' => 'save_knowledge_page_steps',
                'title' => 'Guardar pasos de página',
                'description' => 'Persiste la secuencia estructurada de pasos de una página knowledge.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id', 'steps'],
                    'properties' => ['page_id', 'steps'],
                ],
            ],
            [
                'id' => 'save_knowledge_page_tags',
                'title' => 'Guardar tags de página',
                'description' => 'Actualiza los tags de clasificación de una página knowledge.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id', 'tags'],
                    'properties' => ['page_id', 'tags'],
                ],
            ],
            [
                'id' => 'update_knowledge_page_order',
                'title' => 'Actualizar orden de página',
                'description' => 'Reordena una página dentro de su artículo por `sort_order`.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id', 'sort_order'],
                    'properties' => ['page_id', 'sort_order'],
                ],
            ],
            [
                'id' => 'list_knowledge_page_revisions',
                'title' => 'Listar revisiones de página',
                'description' => 'Consulta el historial de snapshots de una página knowledge.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id'],
                    'properties' => ['page_id'],
                ],
            ],
            [
                'id' => 'restore_knowledge_page_revision',
                'title' => 'Restaurar revisión de página',
                'description' => 'Restaura una revisión previa y deja nuevo snapshot antes del rollback.',
                'entity_type' => 'knowledge_page',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id', 'revision_id'],
                    'properties' => ['page_id', 'revision_id'],
                ],
            ],
            [
                'id' => 'upload_knowledge_page_attachment',
                'title' => 'Subir adjunto a página',
                'description' => 'Adjunta un archivo a una página usando nombre y contenido base64.',
                'entity_type' => 'knowledge_page_attachment',
                'required_scopes' => ['knowledge:write'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['page_id', 'filename', 'content_base64'],
                    'properties' => ['page_id', 'filename', 'content_base64', 'mime_type'],
                ],
            ],
            [
                'id' => 'read_knowledge_page_attachment',
                'title' => 'Leer adjunto de página',
                'description' => 'Devuelve los metadatos y la ruta/URL resoluble de un adjunto de knowledge.',
                'entity_type' => 'knowledge_page_attachment',
                'required_scopes' => ['knowledge:read'],
                'ui_visible_in' => ['knowledge'],
                'input' => [
                    'required' => ['attachment_id'],
                    'properties' => ['attachment_id'],
                ],
            ],
            [
                'id' => 'list_extractions',
                'title' => 'Listar extracciones',
                'description' => 'Consulta extracciones con filtros de revisión, cualificación, prioridad, contacto y texto para seleccionar contexto comercial.',
                'entity_type' => 'extraction',
                'required_scopes' => ['extractions:read'],
                'ui_visible_in' => ['extracciones'],
                'input' => [
                    'required' => [],
                    'properties' => ['page', 'limit', 'batch_id', 'status', 'qualification', 'priority', 'contact_status', 'q'],
                ],
            ],
            [
                'id' => 'read_extraction',
                'title' => 'Leer extracción completa',
                'description' => 'Devuelve la ficha enriquecida de una extracción, incluida su introducción, datos de origen y auditoría agentica.',
                'entity_type' => 'extraction',
                'required_scopes' => ['extractions:read'],
                'ui_visible_in' => ['extracciones'],
                'input' => [
                    'required' => ['record_id'],
                    'properties' => ['record_id'],
                ],
            ],
            [
                'id' => 'update_extraction',
                'title' => 'Actualizar curación de extracción',
                'description' => 'Actualiza revisión, cualificación, prioridad, notas, etiquetas, estado de contacto o vínculo de procedencia con un prospecto o cliente ya creado.',
                'entity_type' => 'extraction',
                'required_scopes' => ['extractions:write'],
                'ui_visible_in' => ['extracciones'],
                'input' => [
                    'required' => ['record_id'],
                    'properties' => ['record_id', 'status', 'qualification_status', 'priority_level', 'quick_note', 'tags_text', 'contact_status', 'contact_channel', 'last_contact_note', 'linked_entity_type', 'linked_entity_id'],
                ],
            ],
            [
                'id' => 'register_extraction_contact_attempt',
                'title' => 'Registrar contacto de extracción',
                'description' => 'Registra el resultado de un contacto ya ejecutado por un canal autorizado; no envía mensajes por sí mismo.',
                'entity_type' => 'extraction',
                'required_scopes' => ['extractions:write'],
                'ui_visible_in' => ['extracciones'],
                'input' => [
                    'required' => ['record_id', 'channel'],
                    'properties' => ['record_id', 'channel', 'contact_status', 'note', 'message_id'],
                ],
            ],
            [
                'id' => 'create_client',
                'title' => 'Crear cliente',
                'description' => 'Alta un cliente en el CRM usando el contrato base de clientes.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:write'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['name'],
                    'properties' => ['name', 'client_type', 'lifecycle_stage', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'lead_source', 'lead_notes'],
                ],
            ],
            [
                'id' => 'read_client',
                'title' => 'Leer cliente',
                'description' => 'Devuelve el detalle completo del cliente mediante el servicio core.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:read'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['client_id'],
                    'properties' => ['client_id'],
                ],
            ],
            [
                'id' => 'assign_client_tag',
                'title' => 'Asignar etiqueta a cliente',
                'description' => 'Asigna una etiqueta existente o crea una nueva etiqueta para el cliente mediante el servicio core.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:write'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['client_id'],
                    'one_of_required' => ['tag_id', 'new_tag_name'],
                    'properties' => ['client_id', 'tag_id', 'new_tag_name', 'new_tag_color'],
                ],
            ],
            [
                'id' => 'unassign_client_tag',
                'title' => 'Quitar etiqueta de cliente',
                'description' => 'Quita una etiqueta existente del cliente mediante el servicio core.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:write'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['client_id', 'tag_id'],
                    'properties' => ['client_id', 'tag_id'],
                ],
            ],
            [
                'id' => 'assign_client_staff',
                'title' => 'Asignar responsable a cliente',
                'description' => 'Asigna un usuario responsable al cliente mediante el servicio core.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:write'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['client_id', 'user_id'],
                    'properties' => ['client_id', 'user_id', 'role_label'],
                ],
            ],
            [
                'id' => 'unassign_client_staff',
                'title' => 'Quitar responsable de cliente',
                'description' => 'Quita un usuario responsable del cliente mediante el servicio core.',
                'entity_type' => 'client',
                'required_scopes' => ['clients:write'],
                'ui_visible_in' => ['clientes'],
                'input' => [
                    'required' => ['client_id', 'user_id'],
                    'properties' => ['client_id', 'user_id'],
                ],
            ],
            [
                'id' => 'create_prospect',
                'title' => 'Crear prospecto',
                'description' => 'Alta un prospecto en el CRM listo para seguimiento comercial.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['name'],
                    'properties' => ['name', 'prospect_type', 'status', 'source', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'notes'],
                ],
            ],
            [
                'id' => 'read_prospect',
                'title' => 'Leer prospecto',
                'description' => 'Devuelve el detalle completo del prospecto mediante el servicio core.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:read'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['prospect_id'],
                    'properties' => ['prospect_id'],
                ],
            ],
            [
                'id' => 'assign_prospect_label',
                'title' => 'Asignar etiqueta a prospecto',
                'description' => 'Asigna una etiqueta comercial al prospecto mediante el servicio core.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['prospect_id', 'label_id'],
                    'properties' => ['prospect_id', 'label_id'],
                ],
            ],
            [
                'id' => 'unassign_prospect_label',
                'title' => 'Quitar etiqueta de prospecto',
                'description' => 'Quita una etiqueta comercial del prospecto mediante el servicio core.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['prospect_id', 'label_id'],
                    'properties' => ['prospect_id', 'label_id'],
                ],
            ],
            [
                'id' => 'update_prospect_followup',
                'title' => 'Actualizar seguimiento de prospecto',
                'description' => 'Actualiza el estado de seguimiento comercial del prospecto mediante el servicio core.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['prospect_id', 'status'],
                    'properties' => ['prospect_id', 'status'],
                ],
            ],
            [
                'id' => 'convert_prospect_and_create_task',
                'title' => 'Convertir prospecto y crear tarea',
                'description' => 'Convierte un prospecto en cliente y deja una tarea operativa de seguimiento en una sola operación.',
                'entity_type' => 'client',
                'required_scopes' => ['prospects:write', 'tasks:write'],
                'ui_visible_in' => ['prospectos', 'clientes', 'tareas'],
                'input' => [
                    'required' => ['prospect_id'],
                    'properties' => ['prospect_id', 'task_title', 'task_description', 'task_status', 'task_priority', 'task_start_at', 'task_due_at', 'task_category_id', 'task_assignee_ids'],
                ],
            ],
            [
                'id' => 'create_task',
                'title' => 'Crear tarea core',
                'description' => 'Crea una tarea con el mismo contrato, automatizaciones y avisos que el flujo visual y REST del core. El vencimiento se expresa únicamente con due_at.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas', 'calendario'],
                'input' => [
                    'required' => ['title'],
                    'properties' => ['title', 'description', 'status', 'priority', 'start_at', 'due_at', 'client_id', 'prospect_id', 'related_client_name', 'related_prospect_name', 'category_id', 'media_id', 'task_kind', 'reminder_policy', 'reminder_windows', 'reminder_targets', 'label_ids', 'new_labels', 'assignee_ids', 'group_ids'],
                ],
            ],
            [
                'id' => 'read_task_subtasks',
                'title' => 'Leer subtareas de tarea',
                'description' => 'Devuelve las subtareas y sus estadísticas usando el servicio core de tareas.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:read'],
                'ui_visible_in' => ['tareas'],
                'input' => [
                    'required' => ['task_id'],
                    'properties' => ['task_id'],
                ],
            ],
            [
                'id' => 'create_task_subtask',
                'title' => 'Crear subtarea',
                'description' => 'Crea una subtarea respetando pertenencia operativa y sincronización del proyecto.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas'],
                'input' => [
                    'required' => ['task_id', 'title'],
                    'properties' => ['task_id', 'title'],
                ],
            ],
            [
                'id' => 'update_task_subtask',
                'title' => 'Actualizar subtarea',
                'description' => 'Actualiza título o estado de una subtarea perteneciente a la tarea indicada.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas'],
                'input' => [
                    'required' => ['task_id', 'subtask_id'],
                    'properties' => ['task_id', 'subtask_id', 'title', 'checked'],
                ],
            ],
            [
                'id' => 'read_task_thread',
                'title' => 'Leer hilo de tarea',
                'description' => 'Devuelve el hilo interno de una tarea y su estado actual.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:read'],
                'ui_visible_in' => ['tareas'],
                'input' => [
                    'required' => ['task_id'],
                    'properties' => ['task_id'],
                ],
            ],
            [
                'id' => 'post_task_thread_message',
                'title' => 'Publicar mensaje en tarea',
                'description' => 'Publica un mensaje en el hilo interno de una tarea y conserva sus notificaciones.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas'],
                'input' => [
                    'required' => ['task_id', 'message'],
                    'properties' => ['task_id', 'message'],
                ],
            ],
            [
                'id' => 'update_task_due_date',
                'title' => 'Actualizar vencimiento de tarea',
                'description' => 'Reprograma el vencimiento de una tarea usando notificaciones y webhook del core.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas', 'calendario'],
                'input' => [
                    'required' => ['task_id', 'due_at'],
                    'properties' => ['task_id', 'due_at'],
                ],
            ],
            [
                'id' => 'update_task_status',
                'title' => 'Actualizar estado de tarea',
                'description' => 'Actualiza el estado de una tarea respetando la semántica de proyectos y subtareas.',
                'entity_type' => 'task',
                'required_scopes' => ['tasks:write'],
                'ui_visible_in' => ['tareas', 'calendario'],
                'input' => [
                    'required' => ['task_id', 'status'],
                    'properties' => ['task_id', 'status'],
                ],
            ],
            [
                'id' => 'create_note',
                'title' => 'Crear nota core',
                'description' => 'Alta una nota en core_notes con tags y media opcional.',
                'entity_type' => 'note',
                'required_scopes' => ['notes:write'],
                'ui_visible_in' => ['notas', 'calendario'],
                'input' => [
                    'required' => ['title', 'content'],
                    'properties' => ['title', 'content', 'category', 'client_id', 'prospect_id', 'task_id', 'media_id', 'media_ids', 'tags'],
                ],
            ],
            [
                'id' => 'list_media_by_entity',
                'title' => 'Listar medios de entidad',
                'description' => 'Lista los medios vinculados a una entidad mediante la biblioteca única de medios del core.',
                'entity_type' => 'media',
                'required_scopes' => ['media:read'],
                'ui_visible_in' => ['media', 'clientes', 'prospectos', 'tareas', 'notas', 'calendario'],
                'input' => [
                    'required' => ['entity_type', 'entity_id'],
                    'properties' => ['entity_type', 'entity_id', 'limit'],
                ],
            ],
            [
                'id' => 'read_media',
                'title' => 'Leer medio',
                'description' => 'Devuelve los metadatos y la ruta canónica de descarga de un medio del core.',
                'entity_type' => 'media',
                'required_scopes' => ['media:read'],
                'ui_visible_in' => ['media'],
                'input' => [
                    'required' => ['media_id'],
                    'properties' => ['media_id', 'id'],
                ],
            ],
            [
                'id' => 'upload_media',
                'title' => 'Subir medio',
                'description' => 'Sube un archivo al gestor único de medios del core mediante base64 acotado y MIME detectado por servidor.',
                'entity_type' => 'media',
                'required_scopes' => ['media:write'],
                'ui_visible_in' => ['media', 'clientes', 'prospectos', 'tareas', 'notas', 'calendario'],
                'input' => [
                    'required' => ['original_name', 'content_base64'],
                    'properties' => ['original_name', 'name', 'content_base64', 'data_base64', 'entity_type', 'entity_id', 'access_scope'],
                ],
            ],
            [
                'id' => 'unlink_media',
                'title' => 'Desvincular medio',
                'description' => 'Retira un medio de una entidad sin eliminar el archivo físico ni su catálogo core.',
                'entity_type' => 'media',
                'required_scopes' => ['media:write'],
                'ui_visible_in' => ['media', 'clientes', 'prospectos', 'tareas', 'notas', 'calendario'],
                'input' => [
                    'required' => ['media_id', 'entity_type', 'entity_id'],
                    'properties' => ['media_id', 'id', 'entity_type', 'entity_id'],
                ],
            ],
            [
                'id' => 'delete_media',
                'title' => 'Eliminar medio',
                'description' => 'Elimina el archivo físico, el registro de core_media y sus referencias conocidas con auditoría agentica.',
                'entity_type' => 'media',
                'required_scopes' => ['media:write'],
                'ui_visible_in' => ['media'],
                'input' => [
                    'required' => ['media_id'],
                    'properties' => ['media_id', 'id'],
                ],
            ],
            [
                'id' => 'create_calendar_event',
                'title' => 'Crear evento de calendario',
                'description' => 'Crea un evento core y opcionalmente dispara invitaciones.',
                'entity_type' => 'calendar_event',
                'required_scopes' => ['calendar:write'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['title', 'start_at', 'end_at'],
                    'properties' => ['event_type', 'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color', 'client_id', 'prospect_id', 'participant_ids', 'invitees', 'send_invites', 'invite_targets'],
                ],
            ],
            [
                'id' => 'read_calendar_event',
                'title' => 'Leer evento de calendario',
                'description' => 'Devuelve el evento, participantes, invitados y entidades relacionadas con control de acceso.',
                'entity_type' => 'calendar_event',
                'required_scopes' => ['calendar:read'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['event_id'],
                    'properties' => ['event_id'],
                ],
            ],
            [
                'id' => 'update_calendar_event',
                'title' => 'Actualizar evento de calendario',
                'description' => 'Actualiza un evento reutilizando la normalización, control de conflictos y notificaciones del core.',
                'entity_type' => 'calendar_event',
                'required_scopes' => ['calendar:write'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['event_id', 'title', 'start_at'],
                    'properties' => ['event_id', 'event_type', 'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color', 'client_id', 'prospect_id', 'participant_ids', 'invitees', 'send_invites', 'invite_targets'],
                ],
            ],
            [
                'id' => 'move_calendar_event',
                'title' => 'Mover evento de calendario',
                'description' => 'Mueve un evento a otra fecha conservando la duración y el control de solapamientos del core.',
                'entity_type' => 'calendar_event',
                'required_scopes' => ['calendar:write'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['event_id', 'start_at'],
                    'properties' => ['event_id', 'start_at'],
                ],
            ],
            [
                'id' => 'resize_calendar_event',
                'title' => 'Redimensionar evento de calendario',
                'description' => 'Ajusta la duración o los límites temporales de un evento usando la lógica core.',
                'entity_type' => 'calendar_event',
                'required_scopes' => ['calendar:write'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['event_id'],
                    'properties' => ['event_id', 'delta_minutes', 'start_at', 'end_at'],
                ],
            ],
            [
                'id' => 'list_booking_appointments',
                'title' => 'Listar citas de booking',
                'description' => 'Lista citas de booking con filtros y paginación usando el servicio core de reservas.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:read'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'properties' => ['page', 'limit', 'status', 'service_id', 'client_id', 'date_from', 'date_to', 'q', 'sort'],
                ],
            ],
            [
                'id' => 'read_booking_appointment',
                'title' => 'Leer cita de booking',
                'description' => 'Devuelve el detalle de una cita de booking mediante el servicio core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:read'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id'],
                    'properties' => ['appointment_id'],
                ],
            ],
            [
                'id' => 'create_booking_appointment',
                'title' => 'Crear cita de booking',
                'description' => 'Crea una cita de booking aplicando disponibilidad, duración y proyección core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['service_id', 'date', 'time'],
                    'properties' => ['service_id', 'date', 'time', 'client_id', 'guest_name', 'guest_email', 'guest_phone', 'name', 'email', 'phone', 'party_size', 'preferred_group_id', 'group_id', 'duration_minutes', 'notes', 'status'],
                ],
            ],
            [
                'id' => 'update_booking_appointment',
                'title' => 'Actualizar cita de booking',
                'description' => 'Actualiza los datos de una cita sin saltarse las transiciones de estado del servicio core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id'],
                    'properties' => ['appointment_id', 'service_id', 'date', 'time', 'client_id', 'guest_name', 'guest_email', 'guest_phone', 'name', 'email', 'phone', 'party_size', 'preferred_group_id', 'group_id', 'duration_minutes', 'notes'],
                ],
            ],
            [
                'id' => 'delete_booking_appointment',
                'title' => 'Eliminar cita de booking',
                'description' => 'Elimina una cita de booking y su proyección operativa mediante el servicio core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id'],
                    'properties' => ['appointment_id'],
                ],
            ],
            [
                'id' => 'update_booking_appointment_status',
                'title' => 'Actualizar estado de cita de booking',
                'description' => 'Aplica una transición válida de estado a una cita y conserva sus notificaciones core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id', 'status'],
                    'properties' => ['appointment_id', 'status'],
                ],
            ],
            [
                'id' => 'move_booking_appointment',
                'title' => 'Mover cita de booking',
                'description' => 'Reprograma una cita de booking a otra fecha y hora mediante el servicio core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id', 'start_at'],
                    'properties' => ['appointment_id', 'start_at'],
                ],
            ],
            [
                'id' => 'resize_booking_appointment',
                'title' => 'Redimensionar cita de booking',
                'description' => 'Ajusta la duración de una cita de booking mediante la lógica de disponibilidad del core.',
                'entity_type' => 'booking_appointment',
                'required_scopes' => ['booking:write'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['appointment_id', 'delta_minutes'],
                    'properties' => ['appointment_id', 'delta_minutes', 'start_at', 'end_at'],
                ],
            ],
            [
                'id' => 'read_booking_slots',
                'title' => 'Consultar huecos de booking',
                'description' => 'Consulta los horarios disponibles para un servicio y fecha mediante el servicio core de reservas.',
                'entity_type' => 'booking_slot',
                'required_scopes' => ['booking:read'],
                'ui_visible_in' => ['booking_panel', 'calendario'],
                'input' => [
                    'required' => ['date', 'service_id'],
                    'properties' => ['date', 'service_id', 'party_size', 'preferred_group_id', 'group_id'],
                ],
            ],
            [
                'id' => 'invite_event_participants',
                'title' => 'Enviar invitaciones de evento',
                'description' => 'Dispara invitaciones o reenvíos a participantes del evento.',
                'entity_type' => 'calendar_delivery',
                'required_scopes' => ['calendar:write'],
                'ui_visible_in' => ['calendario'],
                'input' => [
                    'required' => ['event_id'],
                    'properties' => ['event_id', 'targets', 'force'],
                ],
            ],
            [
                'id' => 'move_prospect_stage',
                'title' => 'Mover etapa de prospecto',
                'description' => 'Actualiza el estado/ruta de seguimiento de un prospecto.',
                'entity_type' => 'prospect',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos'],
                'input' => [
                    'required' => ['prospect_id', 'status'],
                    'properties' => ['prospect_id', 'status'],
                ],
            ],
            [
                'id' => 'convert_prospect',
                'title' => 'Convertir prospecto a cliente',
                'description' => 'Convierte un prospecto existente en cliente usando la lógica core de conversión.',
                'entity_type' => 'client',
                'required_scopes' => ['prospects:write'],
                'ui_visible_in' => ['prospectos', 'clientes'],
                'input' => [
                    'required' => ['prospect_id'],
                    'properties' => ['prospect_id'],
                ],
            ],
            [
                'id' => 'log_interaction',
                'title' => 'Registrar interacción',
                'description' => 'Registra una interacción sobre cliente o prospecto usando los servicios core. Acepta aliases como call->llamada, meeting->reunion, visit->visita y other->otro.',
                'entity_type' => 'interaction',
                'required_scopes_any' => ['clients:write', 'prospects:write'],
                'ui_visible_in' => ['clientes', 'prospectos'],
                'input' => [
                    'required' => ['entity_type', 'entity_id', 'summary'],
                    'properties' => ['entity_type', 'entity_id', 'interaction_type', 'outcome', 'summary', 'next_step', 'next_step_at', 'source'],
                ],
            ],
            [
                'id' => 'reply_and_close_ticket',
                'title' => 'Responder y cerrar ticket',
                'description' => 'Publica una respuesta al ticket y lo cierra en una sola operación.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id', 'message'],
                    'properties' => ['ticket_id', 'message'],
                ],
            ],
            [
                'id' => 'reply_ticket',
                'title' => 'Responder ticket',
                'description' => 'Añade una respuesta staff al ticket y lo deja en seguimiento del cliente.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id', 'message'],
                    'properties' => ['ticket_id', 'message'],
                ],
            ],
            [
                'id' => 'close_ticket',
                'title' => 'Cerrar ticket',
                'description' => 'Cierra un ticket existente usando la lógica core del módulo Tickets.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id'],
                    'properties' => ['ticket_id'],
                ],
            ],
            [
                'id' => 'reopen_ticket',
                'title' => 'Reabrir ticket',
                'description' => 'Reabre un ticket existente cuando debe volver al flujo operativo.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id'],
                    'properties' => ['ticket_id'],
                ],
            ],
            [
                'id' => 'read_ticket',
                'title' => 'Leer ticket',
                'description' => 'Devuelve el detalle completo del ticket, mensajes y etiquetas mediante el servicio core.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:read'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id'],
                    'properties' => ['ticket_id'],
                ],
            ],
            [
                'id' => 'update_ticket_meta',
                'title' => 'Actualizar metadatos de ticket',
                'description' => 'Actualiza responsable, departamento y prioridad respetando validaciones y webhook del core.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id'],
                    'properties' => ['ticket_id', 'created_by_user_id', 'department', 'priority'],
                ],
            ],
            [
                'id' => 'assign_ticket_tag',
                'title' => 'Asignar etiqueta a ticket',
                'description' => 'Asigna una etiqueta existente a un ticket usando el servicio core.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id', 'tag_id'],
                    'properties' => ['ticket_id', 'tag_id'],
                ],
            ],
            [
                'id' => 'unassign_ticket_tag',
                'title' => 'Quitar etiqueta de ticket',
                'description' => 'Retira una etiqueta de un ticket usando el servicio core.',
                'entity_type' => 'ticket',
                'required_scopes' => ['tickets:write'],
                'ui_visible_in' => ['tickets'],
                'input' => [
                    'required' => ['ticket_id', 'tag_id'],
                    'properties' => ['ticket_id', 'tag_id'],
                ],
            ],
        ];
    }

    private function isActionEnabledForScopes(array $definition, array $scopes): bool
    {
        if (($definition['id'] ?? '') === 'list_extractions' && !$this->extractionsReadEnabled()) {
            return false;
        }
        $required = array_values(array_filter(array_map('strval', $definition['required_scopes'] ?? [])));
        foreach ($required as $scope) {
            if (!AgentScopeResolver::hasScope($scopes, $scope)) {
                return false;
            }
        }
        $requiredAny = array_values(array_filter(array_map('strval', $definition['required_scopes_any'] ?? [])));
        if ($requiredAny !== []) {
            foreach ($requiredAny as $scope) {
                if (AgentScopeResolver::hasScope($scopes, $scope)) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    private function extractionsReadEnabled(): bool
    {
        $settings = Settings::loadExtractionIntegration($this->pdo);
        return !empty($settings['is_enabled']) && !empty($settings['can_read_records']);
    }

    private function normalizeModuleManifest(array $row, array $manifest): array
    {
        // agent_manifest se conserva como alias de compatibilidad para módulos
        // ya publicados. Los módulos nuevos deben declarar agent_api v1.
        $agentManifest = is_array($manifest['agent_api'] ?? null)
            ? $manifest['agent_api']
            : (is_array($manifest['agent_manifest'] ?? null) ? $manifest['agent_manifest'] : []);
        $views = [];
        foreach ((array) ($manifest['views'] ?? []) as $view) {
            if (!is_array($view)) {
                continue;
            }
            $views[] = [
                'id' => (string) ($view['id'] ?? ''),
                'title' => (string) ($view['title'] ?? ''),
                'menu' => (bool) ($view['menu'] ?? false),
                'order' => (int) ($view['order'] ?? 999),
                'permissions' => array_values(array_map('strval', (array) ($view['permissions'] ?? []))),
            ];
        }
        $actions = [];
        foreach ((array) ($manifest['actions'] ?? []) as $action) {
            if (!is_array($action)) {
                continue;
            }
            $actions[] = [
                'id' => (string) ($action['id'] ?? ''),
                'view' => (string) ($action['view'] ?? ''),
                'methods' => array_values(array_map('strval', (array) ($action['methods'] ?? []))),
                'permission' => (string) ($action['permission'] ?? ''),
            ];
        }
        $mounts = [];
        foreach ((array) ($manifest['mounts'] ?? []) as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $mounts[] = [
                'id' => (string) ($mount['id'] ?? ''),
                'point' => (string) ($mount['point'] ?? ''),
                'title' => (string) ($mount['title'] ?? ''),
                'permission' => (string) ($mount['permission'] ?? ''),
                'widget_id' => (string) ($mount['widget_id'] ?? ''),
                'tab_id' => (string) ($mount['tab_id'] ?? ''),
                'size' => (string) ($mount['size'] ?? ''),
                'order' => (int) ($mount['order'] ?? 999),
            ];
        }
        $integrationPoints = [];
        foreach ((array) ($manifest['integration_points'] ?? []) as $integrationPoint) {
            if (!is_array($integrationPoint)) {
                continue;
            }
            $integrationPoints[] = [
                'capability' => (string) ($integrationPoint['capability'] ?? ''),
                'register_hooks' => array_values((array) ($integrationPoint['register_hooks'] ?? [])),
            ];
        }

        return [
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'version' => (string) ($row['version'] ?? ($manifest['version'] ?? '')),
            'is_core' => (bool) ($row['is_core'] ?? false),
            'agent_ready' => $agentManifest !== [],
            'agent_contract_source' => isset($manifest['agent_api']) ? 'agent_api' : (isset($manifest['agent_manifest']) ? 'agent_manifest_legacy' : null),
            'agent_manifest' => [
                'version' => (int) ($agentManifest['version'] ?? 1),
                'entities' => array_values(array_map('strval', (array) ($agentManifest['entities'] ?? []))),
                'actions' => array_values((array) ($agentManifest['actions'] ?? [])),
                'events' => array_values(array_map('strval', (array) ($agentManifest['events'] ?? []))),
                'relationships' => array_values((array) ($agentManifest['relationships'] ?? [])),
                'ui' => is_array($agentManifest['ui'] ?? null) ? $agentManifest['ui'] : [],
                'read_models' => array_values((array) ($agentManifest['read_models'] ?? [])),
                'read_endpoints' => array_values((array) ($agentManifest['read_endpoints'] ?? [])),
                'search_fields' => array_values((array) ($agentManifest['search_fields'] ?? [])),
                'entity_labels' => is_array($agentManifest['entity_labels'] ?? null) ? $agentManifest['entity_labels'] : [],
            ],
            'legacy_discovery' => [
                'views' => $views,
                'actions' => $actions,
                'mounts' => $mounts,
                'provides' => array_values(array_map('strval', (array) ($manifest['provides'] ?? []))),
                'consumes' => array_values(array_map('strval', (array) ($manifest['consumes'] ?? []))),
                'integration_points' => $integrationPoints,
            ],
        ];
    }

    private function attachProtocolControls(array $definition): array
    {
        $actionId = strtolower(trim((string) ($definition['id'] ?? '')));
        if ($actionId === '') {
            return $definition;
        }

        $protocol = AgentOperationProtocolRegistry::forAction($actionId);
        if ($protocol === null) {
            return $definition;
        }

        $input = is_array($definition['input'] ?? null) ? $definition['input'] : [];
        $properties = array_values(array_map('strval', (array) ($input['properties'] ?? [])));
        foreach ([
            'protocol_write_note',
            'protocol_log_interaction',
            'protocol_create_followup_task',
            'protocol_note_title',
            'protocol_note_content',
            'protocol_note_category',
            'protocol_note_tags',
            'protocol_interaction_type',
            'protocol_interaction_outcome',
            'protocol_interaction_summary',
            'protocol_task_title',
            'protocol_task_description',
            'protocol_task_due_at',
            'protocol_task_priority',
            'protocol_task_assignee_ids',
        ] as $property) {
            if (!in_array($property, $properties, true)) {
                $properties[] = $property;
            }
        }
        $input['properties'] = $properties;
        $input['protocol_controls'] = [
            'protocol_id' => (string) ($protocol['id'] ?? ''),
            'title' => (string) ($protocol['title'] ?? ''),
            'defaults' => [
                'protocol_write_note' => true,
                'protocol_log_interaction' => true,
            ],
            'notes' => [
                'protocol_write_note=false evita que el protocolo deje nota auxiliar en la ficha o tarea.',
                'protocol_log_interaction=false evita registrar interacción auxiliar cuando el protocolo lo soporte.',
                'protocol_create_followup_task=true fuerza la creación de una tarea de seguimiento si hay contexto CRM y scope tasks:write.',
                'protocol_note_* permite personalizar el contenido de la trazabilidad visible.',
                'protocol_interaction_* permite ajustar el resumen auxiliar cuando se genere una interacción desde protocolo.',
                'protocol_task_* permite personalizar la tarea creada por el protocolo cuando exista next_step o se fuerce su creación.',
            ],
        ];
        $definition['input'] = $input;
        $definition['protocol'] = [
            'id' => (string) ($protocol['id'] ?? ''),
            'domains' => array_values(array_map('strval', (array) ($protocol['domains'] ?? []))),
            'preflight_reads' => array_values(array_map('strval', (array) ($protocol['preflight_reads'] ?? []))),
            'post_actions' => array_values($protocol['post_actions'] ?? []),
        ];

        return $definition;
    }
}
