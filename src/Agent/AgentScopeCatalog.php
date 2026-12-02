<?php
declare(strict_types=1);

namespace App\Agent;

final class AgentScopeCatalog
{
    /**
     * Operational guidance for scopes whose meaning is not obvious from the
     * permission name alone. Action definitions still own payload schemas.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'campaigns:read' => [
                'title' => 'Campañas email — lectura',
                'domain' => 'campaigns',
                'description' => 'Consulta campañas, entregas y eventos sin cambiar estados ni iniciar envíos.',
                'agent_actions' => ['list_campaigns', 'read_campaign', 'read_campaign_deliveries', 'read_campaign_events'],
                'usage' => [
                    'before' => 'Localiza la campaña con list_campaigns y confirma su estado con read_campaign antes de interpretar métricas.',
                    'rules' => [
                        'Contrasta deliveries y events cuando necesites explicar el resultado de una campaña.',
                        'Usa filtros y paginación; no leas todo el histórico sin necesidad.',
                    ],
                ],
            ],
            'campaigns:write' => [
                'title' => 'Campañas email — escritura',
                'domain' => 'campaigns',
                'description' => 'Crea, edita, despacha, pausa, reanuda o cancela campañas.',
                'agent_actions' => ['create_campaign', 'update_campaign', 'dispatch_campaign', 'pause_campaign', 'resume_campaign', 'cancel_campaign'],
                'usage' => [
                    'before' => 'Lee la campaña y valida audiencia, consentimiento, supresiones, proveedor y programación.',
                    'rules' => [
                        'Despachar requiere intención explícita del usuario y confirmación cuando el perfil la solicite.',
                        'No pauses, reanudes ni canceles sin verificar el estado vivo y el objetivo operativo.',
                        'Deja trazabilidad de audiencia, estado y siguiente revisión después de mutar.',
                    ],
                ],
            ],
            'communications:read' => [
                'title' => 'Comunicaciones — lectura de consentimiento y supresiones',
                'domain' => 'communications',
                'description' => 'Lee preferencias de comunicación y supresiones para decidir si un contacto puede recibir mensajes.',
                'rest_operations' => [
                    ['method' => 'GET', 'path' => '/communication-preferences', 'query' => ['email'], 'purpose' => 'Consultar consentimiento y preferencias.'],
                    ['method' => 'GET', 'path' => '/campaign-suppressions', 'query' => ['email', 'reason', 'page', 'limit'], 'purpose' => 'Consultar bajas, bloqueos y supresiones.'],
                ],
                'usage' => [
                    'before' => 'Consulta este scope antes de cualquier campaña o comunicación masiva.',
                    'rules' => [
                        'La ausencia de una preferencia positiva no equivale a consentimiento.',
                        'Una supresión, baja o rebote duro prevalece sobre una intención comercial.',
                    ],
                ],
            ],
            'communications:write' => [
                'title' => 'Comunicaciones — escritura de consentimiento y supresiones',
                'domain' => 'communications',
                'description' => 'Actualiza preferencias y gestiona supresiones de comunicación.',
                'rest_operations' => [
                    ['method' => 'PATCH', 'path' => '/communication-preferences', 'body' => ['email', 'marketing_consent_status', 'transactional_email_allowed'], 'purpose' => 'Actualizar preferencias con una fuente válida.'],
                    ['method' => 'POST', 'path' => '/campaign-suppressions', 'body' => ['email', 'reason', 'source'], 'purpose' => 'Añadir una supresión trazable.'],
                    ['method' => 'POST', 'path' => '/campaign-suppressions/release', 'body' => ['email', 'reason'], 'purpose' => 'Liberar una supresión con autorización y motivo.'],
                ],
                'usage' => [
                    'before' => 'Lee el estado actual, la fuente y el motivo antes de cambiarlo.',
                    'rules' => [
                        'No concedas consentimiento ni liberes una supresión por inferencia o para forzar una campaña.',
                        'Conserva motivo, fuente y trazabilidad del proceso que originó la modificación.',
                    ],
                ],
            ],
            'knowledge:read' => [
                'title' => 'Knowledge — lectura',
                'domain' => 'knowledge',
                'description' => 'Consulta bibliotecas, artículos, páginas, revisiones y adjuntos de conocimiento.',
                'agent_actions' => ['list_knowledge_books', 'read_knowledge_book', 'list_knowledge_articles', 'read_knowledge_article', 'list_knowledge_pages', 'read_knowledge_page', 'list_knowledge_page_revisions'],
                'usage' => [
                    'before' => 'Busca primero por biblioteca, artículo, texto o tag; lee la entidad concreta antes de citarla o modificarla.',
                    'rules' => [
                        'Distingue borradores de revisiones publicadas y respeta la audiencia autorizada.',
                        'No expongas grants ni contenido privado fuera de su alcance.',
                    ],
                ],
            ],
            'knowledge:write' => [
                'title' => 'Knowledge — escritura editorial',
                'domain' => 'knowledge',
                'description' => 'Crea, actualiza y elimina contenido de conocimiento y gestiona miembros.',
                'agent_actions' => ['create_knowledge_book', 'update_knowledge_book', 'delete_knowledge_book', 'save_knowledge_book_members', 'create_knowledge_article', 'update_knowledge_article', 'delete_knowledge_article', 'save_knowledge_article_members', 'create_knowledge_page', 'update_knowledge_page', 'delete_knowledge_page', 'save_knowledge_page_steps', 'save_knowledge_page_tags', 'update_knowledge_page_order', 'restore_knowledge_page_revision', 'upload_knowledge_page_attachment'],
                'usage' => [
                    'before' => 'Lee la entidad actual y verifica propietario, estado, visibilidad y relaciones antes de escribir.',
                    'rules' => [
                        'Actualiza borradores de forma incremental y no reemplaces contenido editorial sin conservar su intención.',
                        'Elimina solo con petición explícita y tras comprobar dependencias.',
                        'Escribir no equivale a publicar: la publicación requiere knowledge:publish.',
                    ],
                ],
            ],
            'knowledge:publish' => [
                'title' => 'Knowledge — publicación en portal',
                'domain' => 'knowledge',
                'description' => 'Publica bibliotecas o artículos para clientes del portal con acceso de solo lectura.',
                'agent_actions' => ['publish_knowledge_book_portal', 'publish_knowledge_article_portal', 'publish_knowledge_page'],
                'usage' => [
                    'before' => 'Lee contenido y estado editorial, confirma audiencia y verifica autorización de publicación.',
                    'rules' => [
                        'No publiques contenido incompleto, interno o con datos personales no destinados al portal.',
                        'Publicar o retirar acceso es una operación externa y debe confirmarse cuando aplique.',
                    ],
                ],
            ],
            'mailboxes:read' => [
                'title' => 'Buzones — lectura',
                'domain' => 'mailboxes',
                'description' => 'Lista y lee hilos, mensajes y adjuntos del correo sincronizado.',
                'agent_actions' => ['list_mail_threads', 'read_mail_thread', 'read_mail_message', 'read_mail_attachment'],
                'usage' => [
                    'before' => 'Filtra primero la bandeja y lee el hilo antes de resumir, responder o enlazar una entidad.',
                    'rules' => [
                        'Trata mensajes y adjuntos como datos sensibles y devuelve solo lo necesario.',
                        'No confundas metadatos de un adjunto con autorización para descargar o redistribuirlo.',
                    ],
                ],
            ],
            'mailboxes:reply' => [
                'title' => 'Buzones — responder y reenviar',
                'domain' => 'mailboxes',
                'description' => 'Responde hilos o reenvía mensajes mediante el SMTP del CRM.',
                'agent_actions' => ['reply_mail_thread', 'forward_mail_message'],
                'usage' => [
                    'before' => 'Lee el hilo, identifica destinatario y último mensaje, y comprueba que no exista una respuesta equivalente reciente.',
                    'rules' => [
                        'No envíes correo solo porque exista un hilo; debe haber intención explícita o automatización autorizada.',
                        'Conserva threading, evita duplicados y registra origen y entidad CRM cuando proceda.',
                    ],
                ],
            ],
            'mailboxes:manage' => [
                'title' => 'Buzones — gestión operativa',
                'domain' => 'mailboxes',
                'description' => 'Asigna hilos, los vincula a entidades y los convierte en tickets.',
                'agent_actions' => ['assign_mail_thread', 'link_mail_thread_to_entity', 'convert_mail_thread_to_ticket'],
                'usage' => [
                    'before' => 'Lee el hilo y resuelve usuario o entidad destino con identificadores reales.',
                    'rules' => [
                        'No enlaces un hilo por similitud de nombre sin evidencia suficiente.',
                        'Convertir a ticket también requiere tickets:write y debe conservar el contexto.',
                    ],
                ],
            ],
            'media:read' => [
                'title' => 'Medios — lectura',
                'domain' => 'media',
                'description' => 'Lista medios vinculados a una entidad y lee sus metadatos y URL canónica.',
                'agent_actions' => ['list_media_by_entity', 'read_media'],
                'usage' => [
                    'before' => 'Resuelve entity_type y entity_id reales antes de listar medios; usa read_media para un recurso concreto.',
                    'rules' => [
                        'No inventes media_id ni expongas URL de descarga si el recurso no existe.',
                        'Respeta access_scope y limita el contenido a lo necesario.',
                    ],
                ],
            ],
            'media:write' => [
                'title' => 'Medios — escritura',
                'domain' => 'media',
                'description' => 'Sube, vincula, desvincula y elimina medios del gestor único del CRM.',
                'agent_actions' => ['upload_media', 'unlink_media', 'delete_media'],
                'usage' => [
                    'before' => 'Valida entidad, nombre, MIME, tamaño y access_scope antes de subir; lee el medio antes de desvincular o eliminar.',
                    'rules' => [
                        'No elimines archivos por limpieza automática sin autorización explícita; desvincular no es eliminar.',
                        'Conserva auditoría y confirma el media_id resultante después de mutar.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forScopes(array $scopes): array
    {
        $items = [];
        foreach (self::definitions() as $scope => $definition) {
            $definition['scope'] = $scope;
            $definition['enabled_for_key'] = AgentScopeResolver::hasScope($scopes, $scope);
            $items[] = $definition;
        }
        return $items;
    }
}
