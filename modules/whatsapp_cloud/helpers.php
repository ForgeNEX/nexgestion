<?php
/**
 * whatsapp · Adaptador `agent_api` v1 (lectura para la API del CRM / agentes).
 *
 * El core resuelve los endpoints declarados en manifest.json (`agent_api.read_endpoints`)
 * a través de estas dos funciones, con el mismo contrato que usan otros módulos del
 * catálogo (`<slug>_agent_list` y `<slug>_agent_read`, slug = `whatsapp`):
 *
 *   whatsapp_agent_list(PDO $pdo, array $filters = [], int $limit = 25): array
 *   whatsapp_agent_read(PDO $pdo, int $id, string $model = 'wa_conversation'): ?array
 *
 * Solo lectura. La autorización (API key + scope del módulo) la aplica el core antes de
 * llegar aquí; este fichero no expone nada por sí mismo ni es un endpoint público.
 * Modelos: `wa_conversation` (por defecto) y `wa_contact`. Los mensajes se devuelven
 * embebidos en el detalle de la conversación (últimos 20).
 */

if (!function_exists('whatsapp_agent_model')) {
    function whatsapp_agent_model(array $filters): string
    {
        $model = strtolower(trim((string) ($filters['model'] ?? 'wa_conversation')));
        return $model === 'wa_contact' ? 'wa_contact' : 'wa_conversation';
    }
}

if (!function_exists('whatsapp_agent_phone_display')) {
    function whatsapp_agent_phone_display(string $e164): string
    {
        if (function_exists('wa_format_phone')) {
            return wa_format_phone($e164);
        }
        return $e164;
    }
}

if (!function_exists('whatsapp_agent_conversation_row')) {
    /** Normaliza una fila de wa_conversaciones (con joins) al payload agentic. */
    function whatsapp_agent_conversation_row(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $telefono = (string) ($row['telefono'] ?? '');
        return [
            'id' => $id,
            'contacto_id' => (int) ($row['contacto_id'] ?? 0),
            'telefono' => $telefono,
            'telefono_legible' => whatsapp_agent_phone_display($telefono),
            'nombre' => (string) (($row['nombre'] ?? '') !== '' ? $row['nombre'] : ($row['nombre_perfil_wa'] ?? '')),
            'cliente_id' => isset($row['cliente_id']) && $row['cliente_id'] !== null ? (int) $row['cliente_id'] : null,
            'cliente_nombre' => (string) ($row['cliente_nombre'] ?? ''),
            'prospecto_id' => isset($row['prospecto_id']) && $row['prospecto_id'] !== null ? (int) $row['prospecto_id'] : null,
            'prospecto_nombre' => (string) ($row['prospecto_nombre'] ?? ''),
            'estado' => (string) ($row['estado'] ?? 'abierta'),
            'agente_id' => isset($row['agente_id']) && $row['agente_id'] !== null ? (int) $row['agente_id'] : null,
            'agente_nombre' => (string) ($row['agente_nombre'] ?? ''),
            'archivada' => (bool) (int) ($row['archivada'] ?? 0),
            'silenciada' => (bool) (int) ($row['silenciada'] ?? 0),
            'no_leidos' => (int) ($row['no_leidos'] ?? 0),
            'urgente' => (bool) (int) ($row['urgente'] ?? 0),
            'ultimo_mensaje_en' => (string) ($row['ultimo_mensaje_en'] ?? ''),
            'ultimo_mensaje_preview' => (string) ($row['ultimo_mensaje_preview'] ?? ''),
            'ultimo_mensaje_direccion' => (string) ($row['ultimo_mensaje_direccion'] ?? ''),
            'ventana_24h_expira' => (string) ($row['ventana_24h_expira'] ?? ''),
            'ventana_24h_abierta' => function_exists('wa_ventana_24h_abierta')
                ? wa_ventana_24h_abierta((string) ($row['ventana_24h_expira'] ?? ''))
                : ((string) ($row['ventana_24h_expira'] ?? '') !== '' && strtotime((string) $row['ventana_24h_expira']) > time()),
            'primer_mensaje_en' => (string) ($row['primer_mensaje_en'] ?? ''),
            'primera_respuesta_en' => (string) ($row['primera_respuesta_en'] ?? ''),
            'resuelta_en' => (string) ($row['resuelta_en'] ?? ''),
            'reabierta_veces' => (int) ($row['reabierta_veces'] ?? 0),
            'intencion_ia' => (string) ($row['intencion_ia'] ?? ''),
            'sentimiento_ia' => (string) ($row['sentimiento_ia'] ?? ''),
            'resumen_ia' => (string) ($row['resumen_ia'] ?? ''),
            'etiquetas' => [],
            'creado_en' => (string) ($row['creado_en'] ?? ''),
            'canonical_url' => '/api/v1/agent/modules/whatsapp/operations/read_conversation?id=' . $id,
            'preview_url' => '/router.php?view=wa_inbox&chat=' . $id,
            'ui_visible_in' => ['wa_inbox', 'clientes', 'prospectos', 'dashboard'],
        ];
    }
}

if (!function_exists('whatsapp_agent_contact_row')) {
    function whatsapp_agent_contact_row(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $telefono = (string) ($row['telefono'] ?? '');
        return [
            'id' => $id,
            'telefono' => $telefono,
            'telefono_legible' => whatsapp_agent_phone_display($telefono),
            'nombre' => (string) ($row['nombre'] ?? ''),
            'nombre_perfil_wa' => (string) ($row['nombre_perfil_wa'] ?? ''),
            'cliente_id' => isset($row['cliente_id']) && $row['cliente_id'] !== null ? (int) $row['cliente_id'] : null,
            'cliente_nombre' => (string) ($row['cliente_nombre'] ?? ''),
            'prospecto_id' => isset($row['prospecto_id']) && $row['prospecto_id'] !== null ? (int) $row['prospecto_id'] : null,
            'prospecto_nombre' => (string) ($row['prospecto_nombre'] ?? ''),
            'no_contactar' => (bool) (int) ($row['no_contactar'] ?? 0),
            'agente_habitual_id' => isset($row['agente_habitual_id']) && $row['agente_habitual_id'] !== null ? (int) $row['agente_habitual_id'] : null,
            'primera_vez' => (string) ($row['primera_vez'] ?? ''),
            'ultima_vez' => (string) ($row['ultima_vez'] ?? ''),
            'num_conversaciones' => (int) ($row['num_conversaciones'] ?? 0),
            'creado_en' => (string) ($row['creado_en'] ?? ''),
            'canonical_url' => '/api/v1/agent/modules/whatsapp/operations/read_contact?id=' . $id,
            'preview_url' => '/router.php?view=wa_contactos&contacto=' . $id,
            'ui_visible_in' => ['wa_contactos', 'wa_inbox', 'clientes', 'prospectos'],
        ];
    }
}

if (!function_exists('whatsapp_agent_tags_for')) {
    /** @param int[] $conversationIds @return array<int, array<int, array{id:int,nombre:string,color:string}>> */
    function whatsapp_agent_tags_for(PDO $pdo, array $conversationIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $conversationIds), static fn(int $v): bool => $v > 0));
        if ($ids === []) {
            return [];
        }
        $out = [];
        try {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare('
                SELECT ce.conversacion_id, e.id, e.nombre, e.color
                FROM wa_conversacion_etiquetas ce
                INNER JOIN wa_etiquetas e ON e.id = ce.etiqueta_id
                WHERE ce.conversacion_id IN (' . $in . ')
                ORDER BY e.nombre ASC
            ');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(int) $r['conversacion_id']][] = [
                    'id' => (int) $r['id'],
                    'nombre' => (string) $r['nombre'],
                    'color' => (string) $r['color'],
                ];
            }
        } catch (Throwable $e) {
            return [];
        }
        return $out;
    }
}

if (!function_exists('whatsapp_agent_list')) {
    /**
     * Listado agentic. Filtros comunes: q, limit, model (wa_conversation|wa_contact).
     * wa_conversation: estado, agente_id, cliente_id, prospecto_id, etiqueta_id, archivada.
     * wa_contact: cliente_id, prospecto_id, no_contactar.
     */
    function whatsapp_agent_list(PDO $pdo, array $filters = [], int $limit = 25, int $viewerUserId = 0): array
    {
        $limit = max(1, min(100, (int) ($filters['limit'] ?? $limit)));
        $model = whatsapp_agent_model($filters);
        $where = [];
        $params = [];
        $query = mb_strtolower(trim((string) ($filters['q'] ?? '')), 'UTF-8');

        $clientId = max(0, (int) ($filters['cliente_id'] ?? ($filters['client_id'] ?? 0)));
        $prospectId = max(0, (int) ($filters['prospecto_id'] ?? ($filters['prospect_id'] ?? 0)));

        if ($model === 'wa_contact') {
            if ($viewerUserId <= 0) return [];
            $visibility = wa_visibility_sql($pdo, $viewerUserId, 'c');
            $where[] = 'EXISTS (SELECT 1 FROM wa_conversaciones c WHERE c.contacto_id = ct.id AND ' . $visibility['sql'] . ')';
            $params = array_merge($params, $visibility['params']);
            if ($clientId > 0) { $where[] = 'ct.cliente_id = :cliente_id'; $params[':cliente_id'] = $clientId; }
            if ($prospectId > 0) { $where[] = 'ct.prospecto_id = :prospecto_id'; $params[':prospecto_id'] = $prospectId; }
            if (array_key_exists('no_contactar', $filters) && (string) $filters['no_contactar'] !== '') {
                $where[] = 'ct.no_contactar = :no_contactar';
                $params[':no_contactar'] = (int) (bool) $filters['no_contactar'];
            }
            if ($query !== '') {
                // Un placeholder por aparición: con prepares nativos de MySQL un nombre repetido
                // lanza "Invalid parameter number" y el catch devolvía la lista vacía.
                $where[] = "(LOWER(COALESCE(ct.telefono, '')) LIKE :q1 OR LOWER(COALESCE(ct.nombre, '')) LIKE :q2
                    OR LOWER(COALESCE(ct.nombre_perfil_wa, '')) LIKE :q3 OR LOWER(COALESCE(cl.name, '')) LIKE :q4
                    OR LOWER(COALESCE(pr.name, '')) LIKE :q5)";
                foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $k) { $params[$k] = '%' . $query . '%'; }
            }
            $sql = '
                SELECT ct.*, cl.name AS cliente_nombre, pr.name AS prospecto_nombre
                FROM wa_contactos ct
                LEFT JOIN clients cl ON cl.id = ct.cliente_id
                LEFT JOIN prospects pr ON pr.id = ct.prospecto_id
            ';
            if ($where !== []) { $sql .= ' WHERE ' . implode(' AND ', $where); }
            $sql .= ' ORDER BY ct.ultima_vez DESC, ct.id DESC LIMIT ' . $limit;
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {
                return [];
            }
            return array_values(array_map('whatsapp_agent_contact_row', $rows));
        }

        // wa_conversation
        if ($viewerUserId <= 0) return [];
        $visibility = wa_visibility_sql($pdo, $viewerUserId, 'c');
        $where[] = $visibility['sql'];
        $params = array_merge($params, $visibility['params']);
        $estado = strtolower(trim((string) ($filters['estado'] ?? ($filters['status'] ?? ''))));
        if ($estado !== '') { $where[] = "LOWER(COALESCE(c.estado, 'abierta')) = :estado"; $params[':estado'] = $estado; }
        $agenteId = max(0, (int) ($filters['agente_id'] ?? 0));
        if ($agenteId > 0) { $where[] = 'c.agente_id = :agente_id'; $params[':agente_id'] = $agenteId; }
        if ($clientId > 0) { $where[] = 'ct.cliente_id = :cliente_id'; $params[':cliente_id'] = $clientId; }
        if ($prospectId > 0) { $where[] = 'ct.prospecto_id = :prospecto_id'; $params[':prospecto_id'] = $prospectId; }
        $etiquetaId = max(0, (int) ($filters['etiqueta_id'] ?? 0));
        if ($etiquetaId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM wa_conversacion_etiquetas ce WHERE ce.conversacion_id = c.id AND ce.etiqueta_id = :etiqueta_id)';
            $params[':etiqueta_id'] = $etiquetaId;
        }
        if (array_key_exists('archivada', $filters) && (string) $filters['archivada'] !== '') {
            $where[] = 'c.archivada = :archivada';
            $params[':archivada'] = (int) (bool) $filters['archivada'];
        } else {
            $where[] = 'c.archivada = 0';
        }
        if ($query !== '') {
            $where[] = "(LOWER(COALESCE(ct.telefono, '')) LIKE :q1 OR LOWER(COALESCE(ct.nombre, '')) LIKE :q2
                OR LOWER(COALESCE(ct.nombre_perfil_wa, '')) LIKE :q3 OR LOWER(COALESCE(c.ultimo_mensaje_preview, '')) LIKE :q4
                OR LOWER(COALESCE(cl.name, '')) LIKE :q5 OR LOWER(COALESCE(pr.name, '')) LIKE :q6)";
            foreach ([':q1', ':q2', ':q3', ':q4', ':q5', ':q6'] as $k) { $params[$k] = '%' . $query . '%'; }
        }
        $sql = '
            SELECT c.*, ct.telefono, ct.nombre, ct.nombre_perfil_wa, ct.cliente_id, ct.prospecto_id,
                   cl.name AS cliente_nombre, pr.name AS prospecto_nombre, u.name AS agente_nombre
            FROM wa_conversaciones c
            INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
            LEFT JOIN clients cl ON cl.id = ct.cliente_id
            LEFT JOIN prospects pr ON pr.id = ct.prospecto_id
            LEFT JOIN users u ON u.id = c.agente_id
        ';
        if ($where !== []) { $sql .= ' WHERE ' . implode(' AND ', $where); }
        $sql .= ' ORDER BY c.ultimo_mensaje_en DESC, c.id DESC LIMIT ' . $limit;
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $items = array_values(array_map('whatsapp_agent_conversation_row', $rows));
        $tags = whatsapp_agent_tags_for($pdo, array_column($items, 'id'));
        foreach ($items as &$item) {
            $item['etiquetas'] = $tags[$item['id']] ?? [];
        }
        unset($item);
        return $items;
    }
}

if (!function_exists('whatsapp_agent_read')) {
    /** Detalle agentic. Para wa_conversation incluye los últimos 20 mensajes (sin notas internas). */
    function whatsapp_agent_read(PDO $pdo, int $id, string $model = 'wa_conversation', int $viewerUserId = 0): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $model = whatsapp_agent_model(['model' => $model]);
        if ($viewerUserId <= 0) return null;
        try {
            if ($model === 'wa_contact') {
                $visibility = wa_visibility_sql($pdo, $viewerUserId, 'c');
                $stmt = $pdo->prepare('
                    SELECT ct.*, cl.name AS cliente_nombre, pr.name AS prospecto_nombre
                    FROM wa_contactos ct
                    LEFT JOIN clients cl ON cl.id = ct.cliente_id
                    LEFT JOIN prospects pr ON pr.id = ct.prospecto_id
                    WHERE ct.id = :id AND EXISTS (SELECT 1 FROM wa_conversaciones c WHERE c.contacto_id = ct.id AND ' . $visibility['sql'] . ') LIMIT 1
                ');
                $stmt->execute(array_merge([':id' => $id], $visibility['params']));
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    return null;
                }
                $data = whatsapp_agent_contact_row($row);
                $convs = $pdo->prepare('
                    SELECT id, estado, agente_id, archivada, ultimo_mensaje_en, ultimo_mensaje_preview
                    FROM wa_conversaciones WHERE contacto_id = :id
                    ORDER BY ultimo_mensaje_en DESC, id DESC LIMIT 10
                ');
                $convs->execute([':id' => $id]);
                $data['conversaciones'] = array_values(array_map(static fn(array $c): array => [
                    'id' => (int) $c['id'],
                    'estado' => (string) ($c['estado'] ?? ''),
                    'agente_id' => isset($c['agente_id']) && $c['agente_id'] !== null ? (int) $c['agente_id'] : null,
                    'archivada' => (bool) (int) ($c['archivada'] ?? 0),
                    'ultimo_mensaje_en' => (string) ($c['ultimo_mensaje_en'] ?? ''),
                    'ultimo_mensaje_preview' => (string) ($c['ultimo_mensaje_preview'] ?? ''),
                    'canonical_url' => '/api/v1/agent/modules/whatsapp/operations/read_conversation?id=' . (int) $c['id'],
                ], $convs->fetchAll(PDO::FETCH_ASSOC) ?: []));
                return $data;
            }

            $visibility = wa_visibility_sql($pdo, $viewerUserId, 'c');
            $stmt = $pdo->prepare('
                SELECT c.*, ct.telefono, ct.nombre, ct.nombre_perfil_wa, ct.cliente_id, ct.prospecto_id,
                       cl.name AS cliente_nombre, pr.name AS prospecto_nombre, u.name AS agente_nombre
                FROM wa_conversaciones c
                INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                LEFT JOIN clients cl ON cl.id = ct.cliente_id
                LEFT JOIN prospects pr ON pr.id = ct.prospecto_id
                LEFT JOIN users u ON u.id = c.agente_id
                WHERE c.id = :id AND ' . $visibility['sql'] . ' LIMIT 1
            ');
            $stmt->execute(array_merge([':id' => $id], $visibility['params']));
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            $data = whatsapp_agent_conversation_row($row);
            $data['etiquetas'] = whatsapp_agent_tags_for($pdo, [$id])[$id] ?? [];

            $msgs = $pdo->prepare('
                SELECT m.id, m.direccion, m.tipo, m.contenido, m.adjunto_nombre, m.estado, m.error_motivo,
                       m.agente_id, m.creado_en, u.name AS agente_nombre
                FROM wa_mensajes m
                LEFT JOIN users u ON u.id = m.agente_id
                WHERE m.conversacion_id = :id AND m.tipo <> :nota
                ORDER BY m.creado_en DESC, m.id DESC LIMIT 20
            ');
            $msgs->execute([':id' => $id, ':nota' => 'note']);
            $rows = array_reverse($msgs->fetchAll(PDO::FETCH_ASSOC) ?: []);
            $data['mensajes'] = array_values(array_map(static fn(array $m): array => [
                'id' => (int) $m['id'],
                'direccion' => (string) ($m['direccion'] ?? ''),
                'tipo' => (string) ($m['tipo'] ?? 'text'),
                'contenido' => (string) ($m['contenido'] ?? ''),
                'adjunto_nombre' => (string) ($m['adjunto_nombre'] ?? ''),
                'estado' => (string) ($m['estado'] ?? ''),
                'error_motivo' => (string) ($m['error_motivo'] ?? ''),
                'agente_id' => isset($m['agente_id']) && $m['agente_id'] !== null ? (int) $m['agente_id'] : null,
                'agente_nombre' => (string) ($m['agente_nombre'] ?? ''),
                'creado_en' => (string) ($m['creado_en'] ?? ''),
            ], $rows));
            return $data;
        } catch (Throwable $e) {
            return null;
        }
    }
}
