<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Layout;

use PDO;

final class LayoutEngine
{
    private const MAX_GRID_ROWS = 100;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function loadLayout(string $scope, int $scopeEntityId, int $userId, ?int $groupId, string $breakpoint = 'desktop'): array
    {
        $scope = $this->normalizeScope($scope);
        $breakpoint = $this->normalizeBreakpoint($breakpoint);
        if ($scope === '' || $userId <= 0) {
            return ['ok' => false, 'error' => 'Parámetros de layout inválidos.', 'layout' => []];
        }

        $scopeEntityId = max(0, $scopeEntityId);
        $order = [];
        if (($groupId ?? 0) > 0) {
            $order[] = ['user_id' => $userId, 'group_id' => (int) $groupId, 'scope_entity_id' => $scopeEntityId];
            $order[] = ['user_id' => $userId, 'group_id' => (int) $groupId, 'scope_entity_id' => 0];
        }
        $order[] = ['user_id' => $userId, 'group_id' => null, 'scope_entity_id' => $scopeEntityId];
        $order[] = ['user_id' => $userId, 'group_id' => null, 'scope_entity_id' => 0];
        if (($groupId ?? 0) > 0) {
            $order[] = ['user_id' => null, 'group_id' => (int) $groupId, 'scope_entity_id' => $scopeEntityId];
            $order[] = ['user_id' => null, 'group_id' => (int) $groupId, 'scope_entity_id' => 0];
        }
        $order[] = ['user_id' => null, 'group_id' => null, 'scope_entity_id' => $scopeEntityId];
        $order[] = ['user_id' => null, 'group_id' => null, 'scope_entity_id' => 0];

        foreach ($order as $candidate) {
            $stmt = $this->pdo->prepare('
                SELECT layout_json
                FROM core_layouts
                WHERE scope = :scope
                  AND scope_entity_id = :scope_entity_id
                  AND breakpoint = :breakpoint
                  AND ' . ($candidate['user_id'] === null ? 'user_id IS NULL' : 'user_id = :user_id') . '
                  AND ' . ($candidate['group_id'] === null ? 'group_id IS NULL' : 'group_id = :group_id') . '
                ORDER BY updated_at DESC, id DESC
                LIMIT 1
            ');
            $params = [
                ':scope' => $scope,
                ':scope_entity_id' => (int) $candidate['scope_entity_id'],
                ':breakpoint' => $breakpoint,
            ];
            if ($candidate['user_id'] !== null) {
                $params[':user_id'] = (int) $candidate['user_id'];
            }
            if ($candidate['group_id'] !== null) {
                $params[':group_id'] = (int) $candidate['group_id'];
            }
            $stmt->execute($params);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                continue;
            }
            $parsed = $this->parseLayoutPayload($decoded);
            return ['ok' => true, 'error' => null, 'layout' => $parsed['items'], 'meta' => $parsed['meta']];
        }

        return ['ok' => true, 'error' => null, 'layout' => [], 'meta' => ['columns' => null]];
    }

    /**
     * Resuelve en servidor la selección visible de una superficie en modo
     * `mountSelection()`, para que el primer HTML ya llegue con los bloques
     * correctos y no parpadee antes del montaje.
     *
     * Con `capacity = 0` conserva el modo abierto del Dashboard global: respeta
     * el orden persistido, no recorta y no rellena (ocultar todo es una
     * elección legítima del usuario). Con `capacity > 0` aplica semántica de
     * slots: ordena por `y` — el único campo que `sanitizeLayoutItems`
     * conserva y que el runtime usa como índice de slot —, recorta al tope y
     * rellena con los defaults para que un payload antiguo o incompleto nunca
     * deje un hueco ni supere la capacidad.
     *
     * @param list<string> $catalogIds Ids declarados por la vista, ya filtrados por permisos.
     * @param list<string> $defaultIds Orden de slots por defecto.
     * @param list<string> $hideUntilLayoutVersion Ids que una nueva composición
     *        retira de preferencias heredadas. Una vez guardada la revisión
     *        actual, la elección explícita de la persona vuelve a prevalecer.
     * @return list<string> Ids visibles, en orden de slot.
     */
    public function resolveSelection(
        string $scope,
        int $scopeEntityId,
        int $userId,
        ?int $groupId,
        array $catalogIds,
        array $defaultIds,
        int $capacity = 0,
        string $breakpoint = 'desktop',
        array $hideUntilLayoutVersion = [],
        int $layoutVersion = 0
    ): array {
        $capacity = max(0, $capacity);
        $catalog = [];
        foreach ($catalogIds as $catalogId) {
            $catalogId = trim((string) $catalogId);
            if ($catalogId !== '') {
                $catalog[$catalogId] = true;
            }
        }

        $defaults = [];
        foreach ($defaultIds as $defaultId) {
            $defaultId = trim((string) $defaultId);
            if ($defaultId !== '' && isset($catalog[$defaultId]) && !in_array($defaultId, $defaults, true)) {
                $defaults[] = $defaultId;
            }
        }

        $selection = $defaults;
        $stored = [];
        $storedLayoutVersion = 0;
        if ($userId > 0 && $catalog !== []) {
            try {
                $loaded = $this->loadLayout($scope, $scopeEntityId, $userId, $groupId, $breakpoint);
                $stored = is_array($loaded['layout'] ?? null) ? $loaded['layout'] : [];
                $storedLayoutVersion = max(0, (int) (($loaded['meta']['layout_version'] ?? 0)));
            } catch (\Throwable $e) {
                $stored = [];
            }
        }

        if ($stored !== []) {
            $hiddenByCompositionMigration = [];
            if ($layoutVersion > 0 && $storedLayoutVersion < $layoutVersion) {
                foreach ($hideUntilLayoutVersion as $widgetId) {
                    $widgetId = trim((string) $widgetId);
                    if ($widgetId !== '' && isset($catalog[$widgetId])) {
                        $hiddenByCompositionMigration[$widgetId] = true;
                    }
                }
            }
            $visible = [];
            $sequence = 0;
            foreach ($stored as $item) {
                $sequence++;
                if (!is_array($item) || ($item['visible'] ?? true) === false) {
                    continue;
                }
                $widgetId = trim((string) ($item['widget_id'] ?? ''));
                if ($widgetId === '' || !isset($catalog[$widgetId]) || isset($visible[$widgetId]) || isset($hiddenByCompositionMigration[$widgetId])) {
                    continue;
                }
                $visible[$widgetId] = ['slot' => (int) ($item['y'] ?? $sequence), 'order' => $sequence];
            }
            if ($capacity > 0) {
                uasort($visible, static function (array $a, array $b): int {
                    return $a['slot'] <=> $b['slot'] ?: $a['order'] <=> $b['order'];
                });
            }
            $selection = array_keys($visible);
        }

        if ($capacity > 0) {
            foreach ($defaults as $defaultId) {
                if (count($selection) >= $capacity) {
                    break;
                }
                if (!in_array($defaultId, $selection, true)) {
                    $selection[] = $defaultId;
                }
            }
            foreach (array_keys($catalog) as $catalogId) {
                if (count($selection) >= $capacity) {
                    break;
                }
                if (!in_array($catalogId, $selection, true)) {
                    $selection[] = $catalogId;
                }
            }
            $selection = array_slice($selection, 0, $capacity);
        }

        return array_values($selection);
    }

    public function saveLayout(string $scope, int $scopeEntityId, int $userId, ?int $groupId, string $breakpoint, array $layout, array $meta = []): array
    {
        $scope = $this->normalizeScope($scope);
        $breakpoint = $this->normalizeBreakpoint($breakpoint);
        if ($scope === '' || $userId <= 0) {
            return ['ok' => false, 'error' => 'Parámetros de layout inválidos.'];
        }
        $scopeEntityId = max(0, $scopeEntityId);
        $cleanLayout = $this->sanitizeLayoutItems($layout);
        $normalizedMeta = $this->sanitizeMeta($meta);
        $payload = json_encode([
            'items' => array_values($cleanLayout),
            'meta' => $normalizedMeta,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return ['ok' => false, 'error' => 'No se pudo serializar el layout.'];
        }

        $groupParam = $groupId > 0 ? (int) $groupId : null;
        $deleteStmt = $this->pdo->prepare('
            DELETE FROM core_layouts
            WHERE scope = :scope
              AND scope_entity_id = :scope_entity_id
              AND breakpoint = :breakpoint
              AND user_id = :user_id
              AND ' . ($groupParam === null ? 'group_id IS NULL' : 'group_id = :group_id') . '
        ');
        $deleteParams = [
            ':scope' => $scope,
            ':scope_entity_id' => $scopeEntityId,
            ':breakpoint' => $breakpoint,
            ':user_id' => $userId,
        ];
        if ($groupParam !== null) {
            $deleteParams[':group_id'] = $groupParam;
        }
        $deleteStmt->execute($deleteParams);

        $stmt = $this->pdo->prepare('
            INSERT INTO core_layouts (scope, scope_entity_id, user_id, group_id, breakpoint, layout_json, created_at, updated_at)
            VALUES (:scope, :scope_entity_id, :user_id, :group_id, :breakpoint, :layout_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $stmt->execute([
            ':scope' => $scope,
            ':scope_entity_id' => $scopeEntityId,
            ':user_id' => $userId,
            ':group_id' => $groupParam,
            ':breakpoint' => $breakpoint,
            ':layout_json' => $payload,
        ]);

        return ['ok' => true, 'error' => null];
    }

    public function resetLayout(string $scope, int $scopeEntityId, int $userId, string $breakpoint): array
    {
        $scope = $this->normalizeScope($scope);
        $breakpoint = $this->normalizeBreakpoint($breakpoint);
        if ($scope === '' || $userId <= 0) {
            return ['ok' => false, 'error' => 'Parámetros de reset inválidos.'];
        }
        $scopeEntityId = max(0, $scopeEntityId);
        $stmt = $this->pdo->prepare('
            DELETE FROM core_layouts
            WHERE scope = :scope
              AND scope_entity_id = :scope_entity_id
              AND user_id = :user_id
              AND breakpoint = :breakpoint
        ');
        $stmt->execute([
            ':scope' => $scope,
            ':scope_entity_id' => $scopeEntityId,
            ':user_id' => $userId,
            ':breakpoint' => $breakpoint,
        ]);
        return ['ok' => true, 'error' => null];
    }

    public function saveGlobalDefault(string $scope, string $breakpoint, array $layout, array $meta = []): array
    {
        $scope = $this->normalizeScope($scope);
        $breakpoint = $this->normalizeBreakpoint($breakpoint);
        if ($scope === '') {
            return ['ok' => false, 'error' => 'Parámetros de layout global inválidos.'];
        }

        $cleanLayout = $this->sanitizeLayoutItems($layout);
        $normalizedMeta = $this->sanitizeMeta($meta);
        $payload = json_encode([
            'items' => array_values($cleanLayout),
            'meta' => $normalizedMeta,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return ['ok' => false, 'error' => 'No se pudo serializar el layout global.'];
        }

        $deleteStmt = $this->pdo->prepare('
            DELETE FROM core_layouts
            WHERE scope = :scope
              AND scope_entity_id = 0
              AND breakpoint = :breakpoint
              AND user_id IS NULL
              AND group_id IS NULL
        ');
        $deleteStmt->execute([
            ':scope' => $scope,
            ':breakpoint' => $breakpoint,
        ]);

        $stmt = $this->pdo->prepare('
            INSERT INTO core_layouts (scope, scope_entity_id, user_id, group_id, breakpoint, layout_json, created_at, updated_at)
            VALUES (:scope, 0, NULL, NULL, :breakpoint, :layout_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $stmt->execute([
            ':scope' => $scope,
            ':breakpoint' => $breakpoint,
            ':layout_json' => $payload,
        ]);

        return ['ok' => true, 'error' => null];
    }

    public function resolveWidgets(string $scope, mixed $gestorModulos, ?int $groupId = null): array
    {
        $scope = $this->normalizeScope($scope);
        if ($scope === '' || !is_object($gestorModulos) || !method_exists($gestorModulos, 'obtenerMontajes')) {
            return [];
        }
        try {
            $mounts = $gestorModulos->obtenerMontajes('layout.widgets', $groupId);
        } catch (\Throwable $e) {
            return [];
        }

        $widgets = [];
        foreach ($mounts as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $widgetScope = strtolower(trim((string) ($mount['scope'] ?? '')));
            if ($widgetScope !== '' && $widgetScope !== $scope && $widgetScope !== 'all' && $widgetScope !== '*') {
                continue;
            }
            $widgetId = strtolower(trim((string) ($mount['id'] ?? '')));
            if ($widgetId === '' || !preg_match('/^[a-z0-9_\-]+$/', $widgetId)) {
                continue;
            }
            $defaults = is_array($mount['defaults'] ?? null) ? $mount['defaults'] : [];
            $constraints = is_array($mount['constraints'] ?? null) ? $mount['constraints'] : [];
            $widgets[$widgetId] = [
                'widget_id' => $widgetId,
                'title' => trim((string) ($mount['title'] ?? $widgetId)),
                'slug' => (string) ($mount['slug'] ?? ''),
                'path' => (string) ($mount['path'] ?? ''),
                'scope' => $widgetScope !== '' ? $widgetScope : $scope,
                'defaults' => [
                    'x' => max(0, (int) ($defaults['x'] ?? 0)),
                    'y' => max(0, (int) ($defaults['y'] ?? 0)),
                    'w' => max(1, min(12, (int) ($defaults['w'] ?? 4))),
                    'h' => max(1, min(self::MAX_GRID_ROWS, (int) ($defaults['h'] ?? 3))),
                    'span' => max(1, min(4, (int) ($defaults['span'] ?? 1))),
                    'span_desktop' => max(1, min(4, (int) ($defaults['span_desktop'] ?? $defaults['spanDesktop'] ?? $defaults['span'] ?? 1))),
                    'span_tablet' => max(1, min(4, (int) ($defaults['span_tablet'] ?? $defaults['spanTablet'] ?? $defaults['span'] ?? 1))),
                    'span_mobile' => max(1, min(4, (int) ($defaults['span_mobile'] ?? $defaults['spanMobile'] ?? 1))),
                ],
                'constraints' => [
                    'minW' => max(1, min(12, (int) ($constraints['minW'] ?? 2))),
                    'maxW' => max(1, min(12, (int) ($constraints['maxW'] ?? 12))),
                    'minH' => max(1, min(self::MAX_GRID_ROWS, (int) ($constraints['minH'] ?? 1))),
                    'maxH' => max(1, min(self::MAX_GRID_ROWS, (int) ($constraints['maxH'] ?? 24))),
                ],
            ];
        }
        return array_values($widgets);
    }

    private function normalizeScope(string $scope): string
    {
        $scope = strtolower(trim($scope));
        if ($scope === '') {
            return '';
        }
        return preg_match('/^[a-z0-9_\-:.]+$/', $scope) ? $scope : '';
    }

    private function normalizeBreakpoint(string $breakpoint): string
    {
        $breakpoint = strtolower(trim($breakpoint));
        return in_array($breakpoint, ['desktop', 'tablet', 'mobile'], true) ? $breakpoint : 'desktop';
    }

    private function sanitizeLayoutItems(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $widgetId = strtolower(trim((string) ($item['widget_id'] ?? '')));
            if ($widgetId === '' || !preg_match('/^[a-z0-9_\-]+$/', $widgetId)) {
                continue;
            }
            $out[] = [
                'widget_id' => $widgetId,
                'x' => max(0, (int) ($item['x'] ?? 0)),
                'y' => max(0, (int) ($item['y'] ?? 0)),
                'w' => max(1, min(12, (int) ($item['w'] ?? 4))),
                'h' => max(1, min(self::MAX_GRID_ROWS, (int) ($item['h'] ?? 3))),
                'span' => max(1, min(4, (int) ($item['span'] ?? 1))),
                'visible' => (bool) ($item['visible'] ?? true),
            ];
        }
        return $out;
    }

    private function sanitizeMeta(array $meta): array
    {
        $columnsRaw = $meta['columns'] ?? null;
        $columns = null;
        if ($columnsRaw !== null && $columnsRaw !== '') {
            // Layouts legacy used 1-4 columns. Interactive grids use their
            // actual coordinate system (12 desktop columns, 8 tablet columns).
            $columns = max(1, min(12, (int) $columnsRaw));
        }
        $compactMode = (bool) ($meta['compact_mode'] ?? false);
        $layoutVersion = max(1, min(100, (int) ($meta['layout_version'] ?? 1)));
        $gridPolicyVersion = max(0, min(100, (int) ($meta['grid_policy_version'] ?? 0)));
        $heightPolicyVersion = max(0, min(100, (int) ($meta['height_policy_version'] ?? 0)));
        return [
            'columns' => $columns,
            'compact_mode' => $compactMode,
            'layout_version' => $layoutVersion,
            'grid_policy_version' => $gridPolicyVersion,
            'height_policy_version' => $heightPolicyVersion,
        ];
    }

    private function parseLayoutPayload(array $decoded): array
    {
        $isAssoc = array_keys($decoded) !== range(0, count($decoded) - 1);
        if (!$isAssoc) {
            return [
                'items' => $this->sanitizeLayoutItems($decoded),
                'meta' => ['columns' => null],
            ];
        }
        $itemsRaw = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $metaRaw = is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [];
        return [
            'items' => $this->sanitizeLayoutItems($itemsRaw),
            'meta' => $this->sanitizeMeta($metaRaw),
        ];
    }
}
