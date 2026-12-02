<?php
declare(strict_types=1);

namespace App\Agent;

final class AgentScopeResolver
{
    /**
     * @return string[]
     */
    public static function acceptedScopes(string $scope): array
    {
        $scope = strtolower(trim($scope));
        if ($scope === '') {
            return [];
        }

        return match ($scope) {
            'corechat:read' => ['corechat:read', 'corechat:write', 'corechat:admin', 'agent:read'],
            'corechat:write' => ['corechat:write', 'corechat:admin', 'agent:memory:write'],
            'corechat:admin' => ['corechat:admin', 'agent:memory:write'],
            'mailboxes:read' => ['mailboxes:read', 'mailboxes:reply', 'mailboxes:manage', 'emails:read'],
            'mailboxes:reply' => ['mailboxes:reply', 'mailboxes:manage', 'emails:send'],
            'mailboxes:manage' => ['mailboxes:manage'],
            'campaigns:read' => ['campaigns:read', 'campaigns:write', 'agent:read'],
            'campaigns:write' => ['campaigns:write'],
            'communications:read' => ['communications:read', 'communications:write', 'agent:read'],
            'communications:write' => ['communications:write'],
            'forms:read' => ['forms:read', 'forms:write', 'forms:publish', 'agent:read'],
            'forms:write' => ['forms:write', 'forms:publish'],
            'forms:publish' => ['forms:publish'],
            'forms:responses:read' => ['forms:responses:read', 'forms:responses:write', 'forms:publish', 'agent:read'],
            'forms:responses:write' => ['forms:responses:write', 'forms:publish'],
            'knowledge:read' => ['knowledge:read', 'knowledge:write', 'knowledge:publish', 'agent:read'],
            'knowledge:write' => ['knowledge:write', 'knowledge:publish'],
            'knowledge:publish' => ['knowledge:publish'],
            default => [$scope],
        };
    }

    public static function hasScope(array $scopes, string $requiredScope): bool
    {
        $normalized = array_values(array_unique(array_map(
            static fn(mixed $scope): string => strtolower(trim((string) $scope)),
            is_array($scopes) ? $scopes : []
        )));

        foreach (self::acceptedScopes($requiredScope) as $candidate) {
            if (in_array($candidate, $normalized, true)) {
                return true;
            }
        }

        return false;
    }

    public static function hasAllScopes(array $scopes, array $requiredScopes): bool
    {
        foreach ($requiredScopes as $requiredScope) {
            if (!self::hasScope($scopes, (string) $requiredScope)) {
                return false;
            }
        }

        return true;
    }
}
