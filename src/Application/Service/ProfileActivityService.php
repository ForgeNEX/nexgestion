<?php
declare(strict_types=1);

namespace App\Application\Service;

use PDO;

/**
 * Read model for the activity center embedded in client and prospect profiles.
 *
 * The legacy note stores remain untouched for compatibility. This service
 * presents them together with core notes and CRM interactions so profile views
 * do not need to know which table owns each historical record.
 */
final class ProfileActivityService
{
    /** @var array<string, string>|null */
    private ?array $noteCategoryColors = null;

    public function __construct(private PDO $pdo)
    {
    }

    public function fetchNotes(string $entityType, int $entityId, string $legacyProfileNote = '', int $limit = 20): array
    {
        if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect'], true)) {
            return [];
        }

        $rows = [];
        if ($entityType === 'client') {
            try {
                $stmt = $this->pdo->prepare('
                    SELECT cn.id, cn.client_id, cn.note, cn.media_id, cn.created_at,
                           cn.user_id, u.name AS user_name, u.email AS user_email,
                           u.avatar_style, u.avatar_seed,
                           \'legacy\' AS note_kind, \'manual\' AS source_type,
                           \'Nota de perfil\' AS category, NULL AS title
                    FROM client_notes cn
                    LEFT JOIN users u ON u.id = cn.user_id
                    WHERE cn.client_id = :entity_id
                    ORDER BY cn.created_at DESC, cn.id DESC
                    LIMIT ' . max(1, min($limit, 1000))
                );
                $stmt->execute([':entity_id' => $entityId]);
                $rows = array_merge($rows, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
            } catch (\Throwable $e) {
                // Older tenants may not have the legacy client note table.
            }
        }

        try {
            $relationColumn = $entityType === 'client' ? 'client_id' : 'prospect_id';
            $stmt = $this->pdo->prepare('
                SELECT n.id, n.' . $relationColumn . ' AS ' . $relationColumn . ',
                       n.content AS note, n.media_id, n.created_at,
                       n.created_by_user_id AS user_id, u.name AS user_name,
                       u.email AS user_email, u.avatar_style, u.avatar_seed,
                       \'core\' AS note_kind, n.source_type, n.source_ref, n.category, n.title
                FROM core_notes n
                LEFT JOIN users u ON u.id = n.created_by_user_id
                WHERE n.' . $relationColumn . ' = :entity_id
                ORDER BY COALESCE(n.updated_at, n.created_at) DESC, n.id DESC
                LIMIT ' . max(1, min($limit, 1000))
            );
            $stmt->execute([':entity_id' => $entityId]);
            $rows = array_merge($rows, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (\Throwable $e) {
            // Core notes are optional in partially migrated installations.
        }

        if ($entityType === 'prospect' && trim($legacyProfileNote) !== '') {
            $rows[] = [
                'id' => 0,
                'prospect_id' => $entityId,
                'note' => trim($legacyProfileNote),
                'media_id' => null,
                'created_at' => null,
                'user_id' => null,
                'user_name' => 'Perfil del lead',
                'user_email' => null,
                'avatar_style' => null,
                'avatar_seed' => null,
                'note_kind' => 'profile',
                'source_type' => 'manual',
                'source_ref' => null,
                'category' => 'Nota de perfil',
                'title' => 'Nota del perfil',
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $aTs = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
            $bTs = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
            if ($aTs === $bTs) {
                return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
            }
            return $bTs <=> $aTs;
        });

        return array_slice($rows, 0, max(1, min($limit, 1000)));
    }

    public function countNotes(string $entityType, int $entityId, string $legacyProfileNote = ''): int
    {
        if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect'], true)) {
            return 0;
        }

        $total = 0;
        if ($entityType === 'client') {
            try {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM client_notes WHERE client_id = :entity_id');
                $stmt->execute([':entity_id' => $entityId]);
                $total += (int) $stmt->fetchColumn();
            } catch (\Throwable $e) {
            }
        }

        try {
            $relationColumn = $entityType === 'client' ? 'client_id' : 'prospect_id';
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM core_notes WHERE ' . $relationColumn . ' = :entity_id');
            $stmt->execute([':entity_id' => $entityId]);
            $total += (int) $stmt->fetchColumn();
        } catch (\Throwable $e) {
        }

        if ($entityType === 'prospect' && trim($legacyProfileNote) !== '') {
            $total++;
        }

        return max(0, $total);
    }

    public function fetchNotesPage(string $entityType, int $entityId, string $legacyProfileNote = '', int $page = 1, int $perPage = 8): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $limit = min(1000, ($page * $perPage));
        return array_slice($this->fetchNotes($entityType, $entityId, $legacyProfileNote, $limit), ($page - 1) * $perPage, $perPage);
    }

    public function fetchInteractions(string $entityType, int $entityId, int $limit = 25): array
    {
        if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect'], true)) {
            return [];
        }

        $relationColumn = $entityType === 'client' ? 'client_id' : 'prospect_id';
        try {
            $stmt = $this->pdo->prepare('
                SELECT ci.id, ci.' . $relationColumn . ' AS ' . $relationColumn . ',
                       ci.interaction_type, ci.outcome, ci.summary, ci.next_step,
                       ci.next_step_at, ci.source, ci.created_by_user_id,
                       ci.source_entity_type, ci.source_entity_id,
                       ci.source_parent_type, ci.source_parent_id, ci.source_ref,
                       ci.created_at, u.name AS user_name, u.email AS user_email
                FROM crm_interactions ci
                LEFT JOIN users u ON u.id = ci.created_by_user_id
                WHERE ci.' . $relationColumn . ' = :entity_id
                ORDER BY ci.created_at DESC, ci.id DESC
                LIMIT ' . max(1, min($limit, 1000))
            );
            $stmt->execute([':entity_id' => $entityId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function countInteractions(string $entityType, int $entityId): int
    {
        if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect'], true)) {
            return 0;
        }

        try {
            $relationColumn = $entityType === 'client' ? 'client_id' : 'prospect_id';
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM crm_interactions WHERE ' . $relationColumn . ' = :entity_id');
            $stmt->execute([':entity_id' => $entityId]);
            return max(0, (int) $stmt->fetchColumn());
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function fetchInteractionsPage(string $entityType, int $entityId, int $page = 1, int $perPage = 8): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $limit = min(1000, ($page * $perPage));
        return array_slice($this->fetchInteractions($entityType, $entityId, $limit), ($page - 1) * $perPage, $perPage);
    }

    public function attachInteractionSource(int $interactionId, array $source): bool
    {
        if ($interactionId <= 0) {
            return false;
        }

        $entityType = $this->normalizeSourcePart($source['source_entity_type'] ?? '', 50);
        $entityId = max(0, (int) ($source['source_entity_id'] ?? 0));
        $parentType = $this->normalizeSourcePart($source['source_parent_type'] ?? '', 50);
        $parentId = max(0, (int) ($source['source_parent_id'] ?? 0));
        $ref = $this->normalizeSourcePart($source['source_ref'] ?? '', 255);
        if ($entityType === '' || $entityId <= 0) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare('
                UPDATE crm_interactions
                SET source_entity_type = :source_entity_type,
                    source_entity_id = :source_entity_id,
                    source_parent_type = :source_parent_type,
                    source_parent_id = :source_parent_id,
                    source_ref = :source_ref
                WHERE id = :id
            ');
            $stmt->execute([
                ':source_entity_type' => $entityType,
                ':source_entity_id' => $entityId,
                ':source_parent_type' => $parentType !== '' ? $parentType : null,
                ':source_parent_id' => $parentId > 0 ? $parentId : null,
                ':source_ref' => $ref !== '' ? $ref : null,
                ':id' => $interactionId,
            ]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function buildTimeline(array $notes, array $interactions, int $limit = 12): array
    {
        $items = [];
        foreach ($notes as $note) {
            $content = trim((string) ($note['note'] ?? ''));
            if ($content === '') {
                continue;
            }
            $items[] = [
                'kind' => 'note',
                'id' => (int) ($note['id'] ?? 0),
                'note_kind' => trim((string) ($note['note_kind'] ?? 'core')) ?: 'core',
                'title' => trim((string) ($note['title'] ?? '')) ?: 'Nota del perfil',
                'body' => $content,
                'created_at' => (string) ($note['created_at'] ?? ''),
                'actor' => trim((string) ($note['user_name'] ?? '')) ?: 'Sistema',
                'source' => trim((string) ($note['source_type'] ?? 'manual')) ?: 'manual',
                'category' => trim((string) ($note['category'] ?? '')),
                'category_color' => $this->noteCategoryColor((string) ($note['category'] ?? '')),
                'source_ref' => trim((string) ($note['source_ref'] ?? '')),
            ];
            $sourceLink = $this->buildNoteSourceLink($note);
            $items[array_key_last($items)]['source_url'] = $sourceLink['url'];
            $items[array_key_last($items)]['source_label'] = $sourceLink['label'];
        }
        foreach ($interactions as $interaction) {
            $summary = trim((string) ($interaction['summary'] ?? ''));
            if ($summary === '') {
                continue;
            }
            $items[] = [
                'kind' => 'interaction',
                'id' => (int) ($interaction['id'] ?? 0),
                'interaction_type' => strtolower(trim((string) ($interaction['interaction_type'] ?? 'general'))) ?: 'general',
                'interaction_color' => $this->interactionColor((string) ($interaction['interaction_type'] ?? 'general')),
                'title' => $this->interactionTitle((string) ($interaction['interaction_type'] ?? 'general')),
                'body' => $summary,
                'created_at' => (string) ($interaction['created_at'] ?? ''),
                'actor' => trim((string) ($interaction['user_name'] ?? '')) ?: $this->sourceActor((string) ($interaction['source'] ?? '')),
                'source' => trim((string) ($interaction['source'] ?? 'manual')) ?: 'manual',
                'category' => trim((string) ($interaction['outcome'] ?? 'pendiente')),
                'next_step' => trim((string) ($interaction['next_step'] ?? '')),
                'source_entity_type' => trim((string) ($interaction['source_entity_type'] ?? '')),
                'source_entity_id' => max(0, (int) ($interaction['source_entity_id'] ?? 0)),
                'source_parent_type' => trim((string) ($interaction['source_parent_type'] ?? '')),
                'source_parent_id' => max(0, (int) ($interaction['source_parent_id'] ?? 0)),
                'source_ref' => trim((string) ($interaction['source_ref'] ?? '')),
            ];
            $sourceLink = $this->buildSourceLink($interaction);
            $items[array_key_last($items)]['source_url'] = $sourceLink['url'];
            $items[array_key_last($items)]['source_label'] = $sourceLink['label'];
        }

        usort($items, static function (array $a, array $b): int {
            $aTs = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
            $bTs = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
            return $bTs === $aTs
                ? ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0))
                : $bTs <=> $aTs;
        });

        return array_slice($items, 0, max(1, min($limit, 100)));
    }

    private function noteCategoryColor(string $category): string
    {
        $raw = trim($category);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $raw) === 1) {
            return strtoupper($raw);
        }

        $key = mb_strtolower($raw !== '' ? $raw : 'general', 'UTF-8');
        $managedColors = $this->loadNoteCategoryColors();
        if (isset($managedColors[$key])) {
            return $managedColors[$key];
        }

        return [
            'general' => '#FDE68A',
            'ideas' => '#DDD6FE',
            'seguimiento' => '#BAE6FD',
            'clientes' => '#BBF7D0',
            'urgente' => '#FECDD3',
        ][$key] ?? '#FDE68A';
    }

    /** @return array<string, string> */
    private function loadNoteCategoryColors(): array
    {
        if ($this->noteCategoryColors !== null) {
            return $this->noteCategoryColors;
        }

        $this->noteCategoryColors = [];
        try {
            // El módulo Notas también conserva el color de categorías
            // inactivas para poder pintar notas históricas correctamente.
            $stmt = $this->pdo->query('SELECT name, color FROM core_note_categories');
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $name = mb_strtolower(trim((string) ($row['name'] ?? '')), 'UTF-8');
                $color = strtoupper(trim((string) ($row['color'] ?? '')));
                if ($name !== '' && preg_match('/^#[0-9A-F]{6}$/', $color) === 1) {
                    $this->noteCategoryColors[$name] = $color;
                }
            }
        } catch (\Throwable $e) {
            // La ficha sigue funcionando en instalaciones que aún no tienen
            // la tabla de categorías del módulo Notas.
        }

        return $this->noteCategoryColors;
    }

    private function buildSourceLink(array $interaction): array
    {
        $sourceType = strtolower(trim((string) ($interaction['source_entity_type'] ?? '')));
        $sourceId = max(0, (int) ($interaction['source_entity_id'] ?? 0));
        $parentType = strtolower(trim((string) ($interaction['source_parent_type'] ?? '')));
        $parentId = max(0, (int) ($interaction['source_parent_id'] ?? 0));
        $clientId = max(0, (int) ($interaction['client_id'] ?? 0));
        $prospectId = max(0, (int) ($interaction['prospect_id'] ?? 0));

        if (in_array($sourceType, ['mail_message', 'mail_thread'], true)) {
            $threadId = $parentType === 'mail_thread' && $parentId > 0 ? $parentId : $sourceId;
            if ($threadId > 0 && $clientId > 0) {
                return [
                    'url' => 'router.php?view=clientes&action=mail_thread_detail&id=' . $clientId . '&tab=correos&thread_id=' . $threadId,
                    'label' => 'Abrir correo',
                ];
            }
            if ($threadId > 0 && $prospectId > 0) {
                return [
                    'url' => 'router.php?view=prospectos&action=mail_thread_detail&id=' . $prospectId . '&thread_id=' . $threadId,
                    'label' => 'Abrir correo',
                ];
            }
        }

        if (in_array($sourceType, ['ticket', 'ticket_message'], true)) {
            $ticketId = $parentType === 'ticket' && $parentId > 0 ? $parentId : $sourceId;
            if ($ticketId > 0) {
                return [
                    'url' => 'admin.php?view=tickets_view&id=' . $ticketId,
                    'label' => 'Abrir ticket',
                ];
            }
        }

        return ['url' => '', 'label' => ''];
    }

    private function buildNoteSourceLink(array $note): array
    {
        $sourceRef = strtolower(trim((string) ($note['source_ref'] ?? '')));
        if (!preg_match('/^agent:[^:]+:(mail_message|mail_thread|ticket):(\d+)$/', $sourceRef, $match)) {
            return ['url' => '', 'label' => ''];
        }

        $sourceType = (string) $match[1];
        $sourceId = max(0, (int) $match[2]);
        $clientId = max(0, (int) ($note['client_id'] ?? 0));
        $prospectId = max(0, (int) ($note['prospect_id'] ?? 0));
        if (in_array($sourceType, ['mail_message', 'mail_thread'], true)) {
            if ($clientId > 0) {
                return ['url' => 'router.php?view=clientes&action=mail_thread_detail&id=' . $clientId . '&tab=correos&thread_id=' . $sourceId, 'label' => 'Abrir correo'];
            }
            if ($prospectId > 0) {
                return ['url' => 'router.php?view=prospectos&action=mail_thread_detail&id=' . $prospectId . '&tab=correos&thread_id=' . $sourceId, 'label' => 'Abrir correo'];
            }
        }
        if ($sourceType === 'ticket' && $sourceId > 0) {
            return ['url' => 'admin.php?view=tickets_view&id=' . $sourceId, 'label' => 'Abrir ticket'];
        }

        return ['url' => '', 'label' => ''];
    }

    private function normalizeSourcePart(mixed $value, int $maxLength): string
    {
        return mb_substr(trim((string) $value), 0, max(1, $maxLength), 'UTF-8');
    }

    private function interactionTitle(string $type): string
    {
        return match (strtolower(trim($type))) {
            'email' => 'Correo registrado',
            'llamada' => 'Llamada registrada',
            'reunion' => 'Reunión registrada',
            'visita' => 'Visita registrada',
            'chat' => 'Conversación registrada',
            default => 'Interacción registrada',
        };
    }

    private function interactionColor(string $type): string
    {
        return match (strtolower(trim($type))) {
            'llamada' => '#BAE6FD',
            'email' => '#DDD6FE',
            'reunion' => '#BBF7D0',
            'visita' => '#FDE68A',
            'chat' => '#A5F3FC',
            default => '#CBD5E1',
        };
    }

    private function sourceActor(string $source): string
    {
        $normalized = strtolower(trim($source));
        if ($normalized === 'ai' || str_starts_with($normalized, 'agent')) {
            return 'Agente IA';
        }
        if ($normalized === 'sistema' || $normalized === 'system') {
            return 'Sistema';
        }
        return 'Equipo';
    }
}
