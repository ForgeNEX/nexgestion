<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Search;

use PDO;

class SearchService
{
    public function __construct(
        private PDO    $pdo,
        private string $driver
    ) {}

    /**
     * Busca clientes. Usa FULLTEXT en MySQL, LIKE en SQLite.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchClients(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        if ($this->driver === 'mysql') {
            // email (utf8mb4_bin) no puede estar en FULLTEXT; se busca con OR LIKE.
            // Si FULLTEXT no existe en el entorno, fallback a LIKE puro.
            $boolQuery = $this->toBooleanMode($query);
            $like = '%' . $query . '%';
            try {
                $stmt = $this->pdo->prepare("
                    SELECT id, name, email, phone, city, dni, lifecycle_stage, client_type,
                           MATCH(name, phone, city) AGAINST(:q IN BOOLEAN MODE) AS score
                    FROM clients
                    WHERE MATCH(name, phone, city) AGAINST(:q IN BOOLEAN MODE)
                       OR LOWER(COALESCE(name, '')) LIKE LOWER(:like_name)
                       OR LOWER(COALESCE(email, '')) LIKE LOWER(:like_email)
                       OR LOWER(COALESCE(phone, '')) LIKE LOWER(:like_phone)
                       OR LOWER(COALESCE(city, '')) LIKE LOWER(:like_city)
                       OR LOWER(COALESCE(dni, '')) LIKE LOWER(:like_dni)
                    ORDER BY score DESC
                    LIMIT :lim
                ");
                $stmt->bindValue(':q', $boolQuery);
                $stmt->bindValue(':like_name', $like);
                $stmt->bindValue(':like_email', $like);
                $stmt->bindValue(':like_phone', $like);
                $stmt->bindValue(':like_city', $like);
                $stmt->bindValue(':like_dni', $like);
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
            } catch (\Throwable $e) {
                $stmt = $this->pdo->prepare("
                    SELECT id, name, email, phone, city, dni, lifecycle_stage, client_type
                    FROM clients
                    WHERE LOWER(COALESCE(name, '')) LIKE LOWER(:like_name)
                       OR LOWER(COALESCE(email, '')) LIKE LOWER(:like_email)
                       OR LOWER(COALESCE(phone, '')) LIKE LOWER(:like_phone)
                       OR LOWER(COALESCE(city, '')) LIKE LOWER(:like_city)
                       OR LOWER(COALESCE(dni, '')) LIKE LOWER(:like_dni)
                    ORDER BY name ASC
                    LIMIT :lim
                ");
                $stmt->bindValue(':like_name', $like);
                $stmt->bindValue(':like_email', $like);
                $stmt->bindValue(':like_phone', $like);
                $stmt->bindValue(':like_city', $like);
                $stmt->bindValue(':like_dni', $like);
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
            }
        } else {
            $like = '%' . $query . '%';
            $stmt = $this->pdo->prepare("
                SELECT id, name, email, phone, city, dni, lifecycle_stage, client_type
                FROM clients
                WHERE name LIKE :like OR email LIKE :like OR phone LIKE :like OR city LIKE :like
                LIMIT :lim
            ");
            $stmt->bindValue(':like', $like);
            $stmt->bindValue(':lim',  $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca prospectos. Usa FULLTEXT en MySQL, LIKE en SQLite.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchProspects(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        if ($this->driver === 'mysql') {
            $boolQuery = $this->toBooleanMode($query);
            $like = '%' . $query . '%';
            try {
                $stmt = $this->pdo->prepare("
                    SELECT id, name, email, phone, status, source,
                           MATCH(name, phone) AGAINST(:q IN BOOLEAN MODE) AS score
                    FROM prospects
                    WHERE MATCH(name, phone) AGAINST(:q IN BOOLEAN MODE)
                       OR LOWER(COALESCE(name, '')) LIKE LOWER(:like_name)
                       OR LOWER(COALESCE(email, '')) LIKE LOWER(:like_email)
                       OR LOWER(COALESCE(phone, '')) LIKE LOWER(:like_phone)
                       OR LOWER(COALESCE(status, '')) LIKE LOWER(:like_status)
                    ORDER BY score DESC
                    LIMIT :lim
                ");
                $stmt->bindValue(':q', $boolQuery);
                $stmt->bindValue(':like_name', $like);
                $stmt->bindValue(':like_email', $like);
                $stmt->bindValue(':like_phone', $like);
                $stmt->bindValue(':like_status', $like);
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
            } catch (\Throwable $e) {
                $stmt = $this->pdo->prepare("
                    SELECT id, name, email, phone, status, source
                    FROM prospects
                    WHERE LOWER(COALESCE(name, '')) LIKE LOWER(:like_name)
                       OR LOWER(COALESCE(email, '')) LIKE LOWER(:like_email)
                       OR LOWER(COALESCE(phone, '')) LIKE LOWER(:like_phone)
                       OR LOWER(COALESCE(status, '')) LIKE LOWER(:like_status)
                    ORDER BY name ASC
                    LIMIT :lim
                ");
                $stmt->bindValue(':like_name', $like);
                $stmt->bindValue(':like_email', $like);
                $stmt->bindValue(':like_phone', $like);
                $stmt->bindValue(':like_status', $like);
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
            }
        } else {
            $like = '%' . $query . '%';
            $stmt = $this->pdo->prepare("
                SELECT id, name, email, phone, status, source
                FROM prospects
                WHERE name LIKE :like OR email LIKE :like OR phone LIKE :like
                LIMIT :lim
            ");
            $stmt->bindValue(':like', $like);
            $stmt->bindValue(':lim',  $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca en ambas entidades y devuelve resultados unificados con tipo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 15): array
    {
        $clients   = $this->searchClients($query, $limit);
        $prospects = $this->searchProspects($query, $limit);

        $results = [];

        foreach ($clients as $row) {
            $results[] = array_merge($row, ['_entity' => 'client']);
        }
        foreach ($prospects as $row) {
            $results[] = array_merge($row, ['_entity' => 'prospect']);
        }

        return array_slice($results, 0, $limit);
    }

    /**
     * Busca usuarios por nombre/email.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchUsers(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $like = '%' . $query . '%';
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.name, u.email, u.avatar_style, u.avatar_seed, g.name AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE LOWER(u.name) LIKE LOWER(:q_name) OR LOWER(u.email) LIKE LOWER(:q_email)
            ORDER BY u.name ASC
            LIMIT :lim
        ");
        $stmt->bindValue(':q_name', $like);
        $stmt->bindValue(':q_email', $like);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Busca tareas por título/descripcion/estado.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchTasks(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%' . $query . '%';
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.title, t.description, t.status, t.priority, t.due_at
            FROM tasks t
            WHERE LOWER(COALESCE(t.title, '')) LIKE LOWER(:q1)
               OR LOWER(COALESCE(t.description, '')) LIKE LOWER(:q2)
               OR LOWER(COALESCE(t.status, '')) LIKE LOWER(:q3)
            ORDER BY t.updated_at DESC, t.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':q1', $like);
        $stmt->bindValue(':q2', $like);
        $stmt->bindValue(':q3', $like);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Busca notas core por título/contenido/categoría.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchNotes(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%' . $query . '%';
        $stmt = $this->pdo->prepare("
            SELECT n.id, n.title, n.content, n.category, n.source_type, n.created_at
            FROM core_notes n
            WHERE LOWER(COALESCE(n.title, '')) LIKE LOWER(:q1)
               OR LOWER(COALESCE(n.content, '')) LIKE LOWER(:q2)
               OR LOWER(COALESCE(n.category, '')) LIKE LOWER(:q3)
            ORDER BY n.updated_at DESC, n.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':q1', $like);
        $stmt->bindValue(':q2', $like);
        $stmt->bindValue(':q3', $like);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Busca eventos de calendario por título/descripción/canal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchCalendarEvents(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%' . $query . '%';
        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    e.id,
                    e.title,
                    e.description,
                    e.location,
                    e.event_type,
                    e.start_at,
                    e.end_at,
                    e.meeting_channel,
                    e.meeting_link,
                    c.name AS client_name,
                    p.name AS prospect_name
                FROM core_calendar_events e
                LEFT JOIN clients c ON c.id = e.client_id
                LEFT JOIN prospects p ON p.id = e.prospect_id
                WHERE LOWER(COALESCE(e.title, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(e.description, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(e.event_type, '')) LIKE LOWER(:q3)
                   OR LOWER(COALESCE(e.location, '')) LIKE LOWER(:q4)
                   OR LOWER(COALESCE(e.meeting_channel, '')) LIKE LOWER(:q5)
                   OR LOWER(COALESCE(e.meeting_link, '')) LIKE LOWER(:q6)
                   OR LOWER(COALESCE(c.name, '')) LIKE LOWER(:q7)
                   OR LOWER(COALESCE(p.name, '')) LIKE LOWER(:q8)
                ORDER BY e.start_at DESC, e.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':q1', $like);
            $stmt->bindValue(':q2', $like);
            $stmt->bindValue(':q3', $like);
            $stmt->bindValue(':q4', $like);
            $stmt->bindValue(':q5', $like);
            $stmt->bindValue(':q6', $like);
            $stmt->bindValue(':q7', $like);
            $stmt->bindValue(':q8', $like);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            // Fallback para entornos sin columnas meeting_* o location.
            $stmt = $this->pdo->prepare("
                SELECT e.id, e.title, e.description, e.event_type, e.start_at, e.end_at
                FROM core_calendar_events e
                WHERE LOWER(COALESCE(e.title, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(e.description, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(e.event_type, '')) LIKE LOWER(:q3)
                ORDER BY e.start_at DESC, e.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':q1', $like);
            $stmt->bindValue(':q2', $like);
            $stmt->bindValue(':q3', $like);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }

    /**
     * Busca tickets core por asunto/mensaje/estado.
     * Si la tabla no existe en un entorno antiguo, devuelve [] sin romper.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchTickets(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%' . $query . '%';
        $queries = [
            // Entornos donde tickets está en core.
            "
                SELECT t.id, t.subject, t.status, t.priority, t.created_at, t.updated_at
                FROM core_tickets t
                WHERE LOWER(COALESCE(t.subject, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(t.status, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(t.priority, '')) LIKE LOWER(:q3)
                ORDER BY t.updated_at DESC, t.id DESC
                LIMIT :lim
            ",
            // Entornos actuales donde tickets vive en mod_tickets.
            "
                SELECT t.id, t.subject, t.status, t.priority, t.created_at, t.updated_at
                FROM mod_tickets t
                WHERE LOWER(COALESCE(t.subject, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(t.status, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(t.priority, '')) LIKE LOWER(:q3)
                ORDER BY t.updated_at DESC, t.id DESC
                LIMIT :lim
            ",
        ];

        foreach ($queries as $sql) {
            try {
                $stmt = $this->pdo->prepare($sql);
                $stmt->bindValue(':q1', $like);
                $stmt->bindValue(':q2', $like);
                $stmt->bindValue(':q3', $like);
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                // Intentar siguiente variante.
            }
        }

        return [];
    }

    /** @return array<int, array<string, mixed>> */
    public function searchMedia(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, filename, original_name, mime_type, entity_type, entity_id, created_at
                FROM core_media
                WHERE LOWER(COALESCE(original_name, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(filename, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(mime_type, '')) LIKE LOWER(:q3)
                   OR LOWER(COALESCE(entity_type, '')) LIKE LOWER(:q4)
                ORDER BY created_at DESC, id DESC
                LIMIT :lim
            ");
            foreach ([':q1', ':q2', ':q3', ':q4'] as $param) $stmt->bindValue($param, '%' . $query . '%');
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function searchIntranetPosts(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, title, excerpt, status, published_at, updated_at
                FROM core_intranet_posts
                WHERE LOWER(COALESCE(title, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(excerpt, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(content, '')) LIKE LOWER(:q3)
                   OR LOWER(COALESCE(tags_json, '')) LIKE LOWER(:q4)
                ORDER BY COALESCE(published_at, updated_at) DESC, id DESC
                LIMIT :lim
            ");
            foreach ([':q1', ':q2', ':q3', ':q4'] as $param) $stmt->bindValue($param, '%' . $query . '%');
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function searchWhiteboards(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, title, description, updated_at
                FROM core_whiteboards
                WHERE LOWER(COALESCE(title, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(description, '')) LIKE LOWER(:q2)
                ORDER BY updated_at DESC, id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':q1', '%' . $query . '%');
            $stmt->bindValue(':q2', '%' . $query . '%');
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function searchCommercialDocuments(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        $like = '%' . $query . '%';
        try {
            $stmt = $this->pdo->prepare("
                SELECT *
                FROM (
                    SELECT p.id, 'proposal' AS document_type, p.title, p.description, p.status, p.total, p.currency,
                           p.updated_at, c.name AS client_name, pr.name AS prospect_name
                    FROM core_proposals p
                    LEFT JOIN clients c ON c.id = p.client_id
                    LEFT JOIN prospects pr ON pr.id = p.prospect_id
                    WHERE LOWER(COALESCE(p.title, '')) LIKE LOWER(:p1)
                       OR LOWER(COALESCE(p.description, '')) LIKE LOWER(:p2)
                       OR LOWER(COALESCE(p.status, '')) LIKE LOWER(:p3)
                       OR LOWER(COALESCE(c.name, '')) LIKE LOWER(:p4)
                       OR LOWER(COALESCE(pr.name, '')) LIKE LOWER(:p5)
                    UNION ALL
                    SELECT b.id, 'budget' AS document_type, b.title, b.description, b.status, b.total, b.currency,
                           b.updated_at, c.name AS client_name, pr.name AS prospect_name
                    FROM core_budgets b
                    LEFT JOIN clients c ON c.id = b.client_id
                    LEFT JOIN prospects pr ON pr.id = b.prospect_id
                    WHERE LOWER(COALESCE(b.title, '')) LIKE LOWER(:b1)
                       OR LOWER(COALESCE(b.description, '')) LIKE LOWER(:b2)
                       OR LOWER(COALESCE(b.status, '')) LIKE LOWER(:b3)
                       OR LOWER(COALESCE(c.name, '')) LIKE LOWER(:b4)
                       OR LOWER(COALESCE(pr.name, '')) LIKE LOWER(:b5)
                ) docs
                ORDER BY updated_at DESC, id DESC
                LIMIT :lim
            ");
            foreach ([':p1', ':p2', ':p3', ':p4', ':p5', ':b1', ':b2', ':b3', ':b4', ':b5'] as $param) {
                $stmt->bindValue($param, $like);
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function searchEmailCampaigns(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, subject, status, scheduled_at, created_at
                FROM email_campaigns
                WHERE LOWER(COALESCE(subject, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(content, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(status, '')) LIKE LOWER(:q3)
                ORDER BY created_at DESC, id DESC
                LIMIT :lim
            ");
            foreach ([':q1', ':q2', ':q3'] as $param) $stmt->bindValue($param, '%' . $query . '%');
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function searchBookingReservations(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT r.id, r.title, r.status, r.starts_at, r.guest_name, r.guest_email, r.guest_phone,
                       s.name AS service_name, c.name AS client_name, p.name AS prospect_name
                FROM booking_reservations r
                LEFT JOIN booking_services s ON s.id = r.service_id
                LEFT JOIN clients c ON c.id = r.client_id
                LEFT JOIN prospects p ON p.id = r.prospect_id
                WHERE LOWER(COALESCE(r.title, '')) LIKE LOWER(:q1)
                   OR LOWER(COALESCE(r.notes, '')) LIKE LOWER(:q2)
                   OR LOWER(COALESCE(r.guest_name, '')) LIKE LOWER(:q3)
                   OR LOWER(COALESCE(r.guest_email, '')) LIKE LOWER(:q4)
                   OR LOWER(COALESCE(r.guest_phone, '')) LIKE LOWER(:q5)
                   OR LOWER(COALESCE(s.name, '')) LIKE LOWER(:q6)
                   OR LOWER(COALESCE(c.name, '')) LIKE LOWER(:q7)
                   OR LOWER(COALESCE(p.name, '')) LIKE LOWER(:q8)
                ORDER BY r.starts_at DESC, r.id DESC
                LIMIT :lim
            ");
            foreach ([':q1', ':q2', ':q3', ':q4', ':q5', ':q6', ':q7', ':q8'] as $param) {
                $stmt->bindValue($param, '%' . $query . '%');
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Convierte una query libre a BOOLEAN MODE de MySQL.
     * Escapa caracteres especiales y añade + para que todos los términos sean requeridos.
     */
    private function toBooleanMode(string $query): string
    {
        $special = ['\\', '+', '-', '>', '<', '(', ')', '~', '*', '"', '@'];
        $escaped = str_replace($special, array_map(fn($c) => '\\' . $c, $special), $query);

        $words = preg_split('/\s+/', trim($escaped), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) {
            return '';
        }

        return implode(' ', array_map(fn($w) => '+' . $w . '*', $words));
    }
}
