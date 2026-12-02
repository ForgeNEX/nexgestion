<?php

declare(strict_types=1);

namespace App\Application\Service;

use PDO;

/**
 * Read model for the visual activity observatory.
 *
 * The observatory deliberately reads the existing session, audit and agent
 * activity sources. It never creates a second event stream and it returns
 * only functional summaries by default; technical metadata remains behind
 * the existing audit surface.
 */
final class ActivityObservatoryService
{
    private const PRESENCE_PRESENT_SECONDS = 90;
    private const PRESENCE_AWAY_SECONDS = 600;
    private const ACTIVITY_WINDOW_SECONDS = 900;

    /**
     * @var array<string, string>
     */
    private const SEX_LABELS = [
        'female' => 'Mujer',
        'male' => 'Hombre',
        'other' => 'Otro',
        'unspecified' => 'No especificado',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(int $eventLimit = 40, ?int $sinceAuditId = null, ?int $sinceAgentActivityId = null): array
    {
        $eventLimit = max(1, min($eventLimit, 100));
        $now = time();
        $since = date('Y-m-d H:i:s', $now - self::ACTIVITY_WINDOW_SECONDS);

        $users = $this->fetchUsers();
        $sessions = $this->fetchSessions();
        $activity = $this->fetchRecentActivityByUser($since);
        $agentProfiles = $this->fetchAgentProfiles();
        $agentActivity = $this->fetchRecentAgentActivityByProfile($since);
        $notes = $this->fetchRecentNotesByUser($since);

        $characters = [];
        foreach ($users as $user) {
            $userId = (int) ($user['id'] ?? 0);
            $presence = $this->presenceForUser($userId, $sessions[$userId] ?? null, $now);
            $userActivity = $activity[$userId] ?? [];
            $characters[] = [
                'id' => $userId,
                'name' => trim((string) ($user['name'] ?? '')) ?: 'Usuario #' . $userId,
                'email' => (string) ($user['email'] ?? ''),
                'status' => (string) ($user['status'] ?? 'active'),
                'group_id' => (int) ($user['group_id'] ?? 0),
                'group_name' => trim((string) ($user['group_name'] ?? '')) ?: 'Sin grupo',
                'department' => trim((string) ($user['department'] ?? '')) ?: 'Sin departamento',
                'avatar_style' => (string) ($user['avatar_style'] ?? ''),
                'avatar_seed' => (string) ($user['avatar_seed'] ?? ''),
                'avatar_url' => $this->avatarUrl($user, $userId),
                'presence' => $presence,
                'metrics' => [
                    'recent_activity' => (int) ($userActivity['recent_activity'] ?? 0),
                    'recent_notes' => (int) ($notes[$userId] ?? 0),
                    'last_activity_at' => (string) ($userActivity['last_activity_at'] ?? ''),
                ],
            ];
        }

        foreach ($agentProfiles as $profile) {
            $profileId = (int) ($profile['id'] ?? 0);
            if ($profileId <= 0) {
                continue;
            }
            $profileActivity = $agentActivity[$profileId] ?? [];
            $lastActivityAt = (string) ($profileActivity['last_activity_at'] ?? '');
            $presence = $this->presenceForAgent($lastActivityAt, $now);
            $agentName = trim((string) ($profile['name'] ?? '')) ?: 'Agente IA #' . $profileId;
            $characters[] = [
                'id' => 'agent:' . $profileId,
                'entity_type' => 'agent',
                'agent_profile_id' => $profileId,
                'name' => $agentName,
                'email' => '',
                'status' => 'active',
                'group_id' => 0,
                'group_name' => 'Agentes IA',
                'department' => 'Agentes de IA',
                'avatar_style' => 'bottts-neutral',
                'avatar_seed' => trim((string) ($profile['slug'] ?? '')) ?: 'agent-' . $profileId,
                'avatar_url' => $this->agentAvatarUrl($profile, $profileId),
                'presence' => $presence,
                'metrics' => [
                    'recent_activity' => (int) ($profileActivity['recent_activity'] ?? 0),
                    'recent_notes' => 0,
                    'last_activity_at' => $lastActivityAt,
                ],
            ];
        }

        $events = $this->fetchEvents($eventLimit, $sinceAuditId, $sinceAgentActivityId);

        return [
            'server_now' => date(DATE_ATOM, $now),
            'updated_at' => date(DATE_ATOM, $now),
            'presence_thresholds' => [
                'present_seconds' => self::PRESENCE_PRESENT_SECONDS,
                'away_seconds' => self::PRESENCE_AWAY_SECONDS,
            ],
            'characters' => $characters,
            'events' => $events,
            'cursors' => [
                'audit_id' => $this->maxCursor($events, 'audit'),
                'agent_activity_id' => $this->maxCursor($events, 'agent'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userDetail(int $userId, int $eventLimit = 25): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $user = null;
        try {
            $stmt = $this->pdo->prepare('
                SELECT u.id, u.name, u.email, u.status, u.department, u.sex, u.avatar_style, u.avatar_seed,
                       u.group_id, g.name AS group_name
                FROM users u
                LEFT JOIN groups g ON g.id = u.group_id
                WHERE u.id = :user_id
                LIMIT 1
            ');
            $stmt->execute([':user_id' => $userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($user)) {
            return null;
        }

        $snapshot = $this->snapshot(max(1, min($eventLimit, 50)));
        $character = null;
        foreach (($snapshot['characters'] ?? []) as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $userId) {
                $character = $candidate;
                break;
            }
        }

        $events = $this->fetchEvents(max(1, min($eventLimit, 50)), null, null, $userId);

        return [
            'user' => [
                'id' => $userId,
                'name' => trim((string) ($user['name'] ?? '')) ?: 'Usuario #' . $userId,
                'email' => (string) ($user['email'] ?? ''),
                'status' => (string) ($user['status'] ?? 'active'),
                'group_id' => (int) ($user['group_id'] ?? 0),
                'group_name' => trim((string) ($user['group_name'] ?? '')) ?: 'Sin grupo',
                'avatar_style' => (string) ($user['avatar_style'] ?? ''),
                'avatar_seed' => (string) ($user['avatar_seed'] ?? ''),
                'department' => trim((string) ($user['department'] ?? '')) ?: 'Sin departamento',
                'sex' => $this->normalizeSex((string) ($user['sex'] ?? '')),
                'sex_label' => $this->sexLabel((string) ($user['sex'] ?? '')),
            ],
            'character' => $character,
            'events' => $events,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function agentDetail(int $agentProfileId, int $eventLimit = 25): ?array
    {
        if ($agentProfileId <= 0) {
            return null;
        }

        $profile = null;
        try {
            $stmt = $this->pdo->prepare('
                SELECT id, slug, name, description, is_active
                FROM agent_profiles
                WHERE id = :profile_id AND is_active = 1
                LIMIT 1
            ');
            $stmt->execute([':profile_id' => $agentProfileId]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($profile)) {
            return null;
        }

        $snapshot = $this->snapshot(max(1, min($eventLimit, 50)));
        $character = null;
        foreach (($snapshot['characters'] ?? []) as $candidate) {
            if ((int) ($candidate['agent_profile_id'] ?? 0) === $agentProfileId) {
                $character = $candidate;
                break;
            }
        }

        $events = array_values(array_filter(
            $this->fetchEvents(max(1, min($eventLimit, 50)), null, null, null, $agentProfileId),
            static fn (array $event): bool => ($event['source'] ?? '') === 'agent'
        ));

        return [
            'agent' => [
                'id' => $agentProfileId,
                'slug' => (string) ($profile['slug'] ?? ''),
                'name' => trim((string) ($profile['name'] ?? '')) ?: 'Agente IA #' . $agentProfileId,
                'description' => (string) ($profile['description'] ?? ''),
                'department' => 'Agentes de IA',
            ],
            'character' => $character,
            'events' => $events,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchUsers(): array
    {
        try {
            $stmt = $this->pdo->query('
                SELECT u.id, u.name, u.email, u.status, u.department, u.sex, u.avatar_style, u.avatar_seed,
                       u.group_id, g.name AS group_name
                FROM users u
                LEFT JOIN groups g ON g.id = u.group_id
                ORDER BY CASE WHEN LOWER(COALESCE(u.status, \'active\')) = \'active\' THEN 0 ELSE 1 END,
                         u.name ASC, u.id ASC
                LIMIT 500
            ');
            return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAgentProfiles(): array
    {
        try {
            $stmt = $this->pdo->query('
                SELECT DISTINCT p.id, p.slug, p.name, p.description
                FROM agent_profiles p
                INNER JOIN agent_profile_api_keys apk
                    ON apk.agent_profile_id = p.id
                   AND apk.is_active = 1
                INNER JOIN api_keys ak
                    ON ak.id = apk.api_key_id
                WHERE p.is_active = 1
                  AND ak.is_active = 1
                ORDER BY p.name ASC, p.id ASC
                LIMIT 100
            ');
            return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchSessions(): array
    {
        $sessions = [];
        try {
            $stmt = $this->pdo->query('
                SELECT user_id, started_at, last_seen_at, expired_at,
                       COALESCE(client_type, \'web\') AS client_type
                FROM active_sessions
            ');
            foreach (($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $userId = (int) ($row['user_id'] ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                if (!isset($sessions[$userId])) {
                    $sessions[$userId] = [
                        'user_id' => $userId,
                        'session_count' => 0,
                        'connected_since' => null,
                        'active_last_seen_at' => null,
                        'last_seen_at' => null,
                        'last_client_type' => 'web',
                        'active_client_types' => [],
                    ];
                }

                $lastSeen = trim((string) ($row['last_seen_at'] ?? ''));
                $currentLastSeen = trim((string) ($sessions[$userId]['last_seen_at'] ?? ''));
                if ($lastSeen !== '' && ($currentLastSeen === '' || (strtotime($lastSeen) ?: 0) > (strtotime($currentLastSeen) ?: 0))) {
                    $sessions[$userId]['last_seen_at'] = $lastSeen;
                    $sessions[$userId]['last_client_type'] = $this->normalizeClientType((string) ($row['client_type'] ?? 'web'));
                }

                if (($row['expired_at'] ?? null) === null || trim((string) ($row['expired_at'] ?? '')) === '') {
                    $sessions[$userId]['session_count']++;
                    $clientType = $this->normalizeClientType((string) ($row['client_type'] ?? 'web'));
                    $sessions[$userId]['active_client_types'][$clientType] = true;
                    $startedAt = trim((string) ($row['started_at'] ?? ''));
                    $connectedSince = trim((string) ($sessions[$userId]['connected_since'] ?? ''));
                    if ($startedAt !== '' && ($connectedSince === '' || (strtotime($startedAt) ?: PHP_INT_MAX) < (strtotime($connectedSince) ?: PHP_INT_MAX))) {
                        $sessions[$userId]['connected_since'] = $startedAt;
                    }
                    $activeLastSeen = trim((string) ($sessions[$userId]['active_last_seen_at'] ?? ''));
                    if ($lastSeen !== '' && ($activeLastSeen === '' || (strtotime($lastSeen) ?: 0) > (strtotime($activeLastSeen) ?: 0))) {
                        $sessions[$userId]['active_last_seen_at'] = $lastSeen;
                    }
                }
            }

            foreach ($sessions as &$session) {
                $activeTypes = array_keys((array) ($session['active_client_types'] ?? []));
                $session['client_type'] = count($activeTypes) > 1
                    ? 'mixed'
                    : ($activeTypes[0] ?? $session['last_client_type'] ?? 'web');
            }
            unset($session);
        } catch (\Throwable) {
            // Tenants before the active session migration remain visible as offline.
        }

        try {
            $stmt = $this->pdo->query("\n                SELECT actor_user_id AS user_id, MAX(created_at) AS last_seen_at\n                FROM core_audit_log\n                WHERE actor_user_id IS NOT NULL\n                  AND event_name IN ('staff.login.success', 'staff.logout')\n                GROUP BY actor_user_id\n            ");
            foreach (($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $userId = (int) ($row['user_id'] ?? 0);
                $auditLastSeen = trim((string) ($row['last_seen_at'] ?? ''));
                if ($userId <= 0 || $auditLastSeen === '') {
                    continue;
                }
                if (!isset($sessions[$userId])) {
                    $sessions[$userId] = [
                        'user_id' => $userId,
                        'session_count' => 0,
                        'connected_since' => null,
                        'active_last_seen_at' => null,
                        'last_seen_at' => $auditLastSeen,
                        'last_client_type' => 'web',
                        'active_client_types' => [],
                        'client_type' => 'web',
                    ];
                    continue;
                }
                $currentLastSeen = trim((string) ($sessions[$userId]['last_seen_at'] ?? ''));
                if ($currentLastSeen === '' || (strtotime($auditLastSeen) ?: 0) > (strtotime($currentLastSeen) ?: 0)) {
                    $sessions[$userId]['last_seen_at'] = $auditLastSeen;
                }
            }
        } catch (\Throwable) {
            // Legacy tenants may not have the audit table; session history remains sufficient.
        }
        return $sessions;
    }

    /**
     * @param array<string, mixed>|null $session
     * @return array<string, mixed>
     */
    private function presenceForUser(int $userId, ?array $session, int $now): array
    {
        if ($userId <= 0 || !is_array($session)) {
            return [
                'state' => 'offline',
                'label' => 'Fuera de línea',
                'last_seen_at' => '',
                'connected_since' => '',
                'age_seconds' => null,
                'online_seconds' => null,
                'session_count' => 0,
                'client_type' => 'web',
            ];
        }

        $lastSeen = trim((string) ($session['active_last_seen_at'] ?? ''));
        if ($lastSeen === '') {
            $lastSeen = trim((string) ($session['last_seen_at'] ?? ''));
        }
        $lastSeenTimestamp = $lastSeen !== '' ? strtotime($lastSeen) : false;
        if ($lastSeenTimestamp === false) {
            return [
                'state' => 'offline',
                'label' => 'Fuera de línea',
                'last_seen_at' => $lastSeen,
                'connected_since' => '',
                'age_seconds' => null,
                'online_seconds' => null,
                'session_count' => 0,
                'client_type' => (string) ($session['client_type'] ?? 'web'),
            ];
        }

        $age = max(0, $now - $lastSeenTimestamp);
        $connectedSince = trim((string) ($session['connected_since'] ?? '')) ?: $lastSeen;
        $connectedSinceTimestamp = strtotime($connectedSince);
        if ($age <= self::PRESENCE_PRESENT_SECONDS) {
            $state = 'present';
            $label = 'Presente';
        } elseif ($age <= self::PRESENCE_AWAY_SECONDS) {
            $state = 'away';
            $label = 'Ausente reciente';
        } else {
            $state = 'offline';
            $label = 'Fuera de línea';
        }

        return [
            'state' => $state,
            'label' => $label,
            'last_seen_at' => $lastSeen,
            'connected_since' => $connectedSince,
            'age_seconds' => $age,
            'online_seconds' => $state === 'present' && $connectedSinceTimestamp !== false
                ? max(0, $now - $connectedSinceTimestamp)
                : null,
            'session_count' => $state === 'present' ? (int) ($session['session_count'] ?? 0) : 0,
            'client_type' => (string) ($session['client_type'] ?? 'web'),
        ];
    }

    private function normalizeClientType(string $clientType): string
    {
        return match (strtolower(trim($clientType))) {
            'mobile', 'app', 'android', 'ios' => 'mobile',
            'mixed' => 'mixed',
            default => 'web',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function presenceForAgent(string $lastActivityAt, int $now): array
    {
        $lastActivityAt = trim($lastActivityAt);
        $timestamp = $lastActivityAt !== '' ? strtotime($lastActivityAt) : false;
        if ($timestamp === false) {
            return [
                'state' => 'offline',
                'label' => 'Sin actividad reciente',
                'last_seen_at' => '',
                'connected_since' => '',
                'age_seconds' => null,
                'online_seconds' => null,
                'session_count' => 0,
                'client_type' => 'agent',
            ];
        }

        $age = max(0, $now - $timestamp);
        $state = $age <= self::PRESENCE_PRESENT_SECONDS
            ? 'present'
            : ($age <= self::PRESENCE_AWAY_SECONDS ? 'away' : 'offline');

        return [
            'state' => $state,
            'label' => $state === 'present' ? 'Activo' : ($state === 'away' ? 'Actividad reciente' : 'Sin actividad reciente'),
            'last_seen_at' => $lastActivityAt,
            'connected_since' => $lastActivityAt,
            'age_seconds' => $age,
            'online_seconds' => null,
            'session_count' => 0,
            'client_type' => 'agent',
        ];
    }

    private function normalizeSex(string $sex): string
    {
        $value = strtolower(trim($sex));
        return match ($value) {
            'female', 'mujer', 'f' => 'female',
            'male', 'hombre', 'm' => 'male',
            'other', 'otro', 'o' => 'other',
            default => 'unspecified',
        };
    }

    private function sexLabel(string $sex): string
    {
        return self::SEX_LABELS[$this->normalizeSex($sex)] ?? self::SEX_LABELS['unspecified'];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function avatarUrl(array $user, int $userId): string
    {
        if (!function_exists('user_avatar_url')) {
            return '';
        }

        $sex = $this->normalizeSex((string) ($user['sex'] ?? ''));
        $existingStyle = strtolower(trim((string) ($user['avatar_style'] ?? '')));
        $style = match ($sex) {
            'female' => 'lorelei',
            'male' => 'notionists',
            'other' => 'adventurer-neutral',
            default => $existingStyle !== '' ? $existingStyle : 'bottts-neutral',
        };
        $seed = trim((string) ($user['avatar_seed'] ?? ''));
        if ($seed === '') {
            $seed = trim((string) ($user['email'] ?? '')) ?: trim((string) ($user['name'] ?? '')) ?: 'crm-user-' . $userId;
        }

        return user_avatar_url($style, $seed, 96);
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function agentAvatarUrl(array $profile, int $profileId): string
    {
        if (!function_exists('user_avatar_url')) {
            return '';
        }

        $seed = trim((string) ($profile['slug'] ?? ''))
            ?: trim((string) ($profile['name'] ?? ''))
            ?: 'agent-' . $profileId;
        return user_avatar_url('bottts-neutral', $seed, 96);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRecentActivityByUser(string $since): array
    {
        $activity = [];
        try {
            $stmt = $this->pdo->prepare('
                SELECT actor_user_id, COUNT(*) AS recent_activity, MAX(created_at) AS last_activity_at
                FROM core_audit_log
                WHERE actor_user_id IS NOT NULL AND created_at >= :since
                GROUP BY actor_user_id
            ');
            $stmt->execute([':since' => $since]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $activity[(int) ($row['actor_user_id'] ?? 0)] = $row;
            }
        } catch (\Throwable) {
        }
        return $activity;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRecentAgentActivityByProfile(string $since): array
    {
        $activity = [];
        try {
            $stmt = $this->pdo->prepare('
                SELECT agent_profile_id, COUNT(*) AS recent_activity, MAX(created_at) AS last_activity_at
                FROM agent_activity_log
                WHERE agent_profile_id IS NOT NULL AND created_at >= :since
                GROUP BY agent_profile_id
            ');
            $stmt->execute([':since' => $since]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $activity[(int) ($row['agent_profile_id'] ?? 0)] = $row;
            }
        } catch (\Throwable) {
            // Legacy tenants may not have agent profiles or activity yet.
        }
        return $activity;
    }

    /**
     * @return array<int, int>
     */
    private function fetchRecentNotesByUser(string $since): array
    {
        $notes = [];
        $queries = [
            ['core_notes', 'created_by_user_id'],
            ['client_notes', 'user_id'],
        ];
        foreach ($queries as [$table, $column]) {
            try {
                $stmt = $this->pdo->prepare(
                    'SELECT ' . $column . ' AS user_id, COUNT(*) AS total
                     FROM ' . $table . '
                     WHERE ' . $column . ' IS NOT NULL AND created_at >= :since
                     GROUP BY ' . $column
                );
                $stmt->execute([':since' => $since]);
                foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                    $userId = (int) ($row['user_id'] ?? 0);
                    $notes[$userId] = ($notes[$userId] ?? 0) + (int) ($row['total'] ?? 0);
                }
            } catch (\Throwable) {
                // Legacy tenants may not have one of the note stores.
            }
        }
        return $notes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchEvents(
        int $limit,
        ?int $sinceAuditId,
        ?int $sinceAgentActivityId,
        ?int $actorUserId = null,
        ?int $agentProfileId = null
    ): array
    {
        $events = [];
        try {
            $conditions = [];
            $params = [];
            if ($sinceAuditId !== null && $sinceAuditId > 0) {
                $conditions[] = 'l.id > :since_id';
                $params[':since_id'] = $sinceAuditId;
            }
            if ($actorUserId !== null && $actorUserId > 0) {
                $conditions[] = 'l.actor_user_id = :actor_user_id';
                $params[':actor_user_id'] = $actorUserId;
            }
            $where = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';
            $stmt = $this->pdo->prepare('
                SELECT l.id, l.actor_type, l.actor_user_id, l.actor_label,
                       l.event_type, l.event_name, l.resource_type, l.resource_id,
                       l.created_at, u.name AS actor_user_name
                FROM core_audit_log l
                LEFT JOIN users u ON u.id = l.actor_user_id
                ' . $where . '
                ORDER BY l.id DESC
                LIMIT ' . $limit
            );
            $stmt->execute($params);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $events[] = $this->normalizeAuditEvent($row);
            }
        } catch (\Throwable) {
        }

        try {
            $conditions = [];
            $params = [];
            if ($sinceAgentActivityId !== null && $sinceAgentActivityId > 0) {
                $conditions[] = 'aal.id > :since_id';
                $params[':since_id'] = $sinceAgentActivityId;
            }
            if ($actorUserId !== null && $actorUserId > 0) {
                $conditions[] = 'ak.user_id = :actor_user_id';
                $params[':actor_user_id'] = $actorUserId;
            }
            if ($agentProfileId !== null && $agentProfileId > 0) {
                $conditions[] = 'aal.agent_profile_id = :agent_profile_id';
                $params[':agent_profile_id'] = $agentProfileId;
            }
            $where = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';
            $stmt = $this->pdo->prepare('
                SELECT aal.id, aal.agent_name, aal.agent_profile_id, aal.correlation_id,
                       aal.event_type, aal.resource, aal.status_code, aal.created_at,
                       ak.user_id AS actor_user_id, u.name AS actor_user_name,
                       ap.name AS agent_profile_name
                FROM agent_activity_log aal
                LEFT JOIN api_keys ak ON ak.id = aal.api_key_id
                LEFT JOIN users u ON u.id = ak.user_id
                LEFT JOIN agent_profiles ap ON ap.id = aal.agent_profile_id
                ' . $where . '
                ORDER BY aal.id DESC
                LIMIT ' . $limit
            );
            $stmt->execute($params);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $events[] = $this->normalizeAgentEvent($row);
            }
        } catch (\Throwable) {
        }

        usort($events, static function (array $left, array $right): int {
            return (strtotime((string) ($right['created_at'] ?? '')) ?: 0)
                <=> (strtotime((string) ($left['created_at'] ?? '')) ?: 0);
        });

        return array_slice($events, 0, $limit);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeAuditEvent(array $row): array
    {
        $eventName = (string) ($row['event_name'] ?? '');
        $eventType = (string) ($row['event_type'] ?? '');
        $resourceType = (string) ($row['resource_type'] ?? '');
        $resourceId = (string) ($row['resource_id'] ?? '');
        $summary = function_exists('audit_humanize_event')
            ? audit_humanize_event($eventName, $eventType, $resourceType)
            : 'Actividad registrada';

        return [
            'id' => 'audit-' . (int) ($row['id'] ?? 0),
            'source' => 'audit',
            'source_id' => (int) ($row['id'] ?? 0),
            'actor_type' => strtolower((string) ($row['actor_type'] ?? 'system')),
            'actor_user_id' => (int) ($row['actor_user_id'] ?? 0),
            'actor_name' => trim((string) ($row['actor_user_name'] ?? '')) ?: trim((string) ($row['actor_label'] ?? '')),
            'summary' => $summary,
            'event_type' => $eventType,
            'event_name' => $eventName,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'resource_url' => function_exists('audit_resource_url') ? audit_resource_url($resourceType, $resourceId) : '',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'attention' => str_contains(strtolower($eventName . ' ' . $eventType), 'fail'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeAgentEvent(array $row): array
    {
        $resource = (string) ($row['resource'] ?? '');
        $eventType = (string) ($row['event_type'] ?? '');
        $summary = function_exists('audit_agent_activity_summary')
            ? audit_agent_activity_summary(['event_type' => $eventType, 'resource' => $resource])
            : 'Actividad del agente';
        $statusCode = (int) ($row['status_code'] ?? 200);

        return [
            'id' => 'agent-' . (int) ($row['id'] ?? 0),
            'source' => 'agent',
            'source_id' => (int) ($row['id'] ?? 0),
            'actor_type' => 'agent',
            'actor_user_id' => (int) ($row['actor_user_id'] ?? 0),
            'agent_profile_id' => (int) ($row['agent_profile_id'] ?? 0),
            'actor_name' => trim((string) ($row['agent_profile_name'] ?? '')) ?: trim((string) ($row['agent_name'] ?? '')) ?: trim((string) ($row['actor_user_name'] ?? '')) ?: 'Agente IA',
            'summary' => $summary,
            'event_type' => $eventType,
            'event_name' => $resource,
            'resource_type' => 'agent',
            'resource_id' => '',
            'resource_url' => '',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'correlation_id' => (string) ($row['correlation_id'] ?? ''),
            'status_code' => $statusCode,
            'attention' => $statusCode >= 400,
        ];
    }

    /**
     * @param list<array<string, mixed>> $events
     */
    private function maxCursor(array $events, string $source): int
    {
        $max = 0;
        foreach ($events as $event) {
            if (($event['source'] ?? '') === $source) {
                $max = max($max, (int) ($event['source_id'] ?? 0));
            }
        }
        return $max;
    }
}
