<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/** Derives CI coverage from the owners of public module capabilities. */
final class PublicCapabilityCoverageCatalog
{
    /** @return array<int,array{capability:string,contract:string,resource_uri:string,recipes:array<int,string>,rule:string,fixture:string,validator:string}> */
    public static function all(): array
    {
        $contracts = (new PublicContractCatalog())->all();
        $byId = [];
        foreach ($contracts as $contract) $byId[(string) $contract['id']] = $contract;
        $coverage = [];

        $hooks = (array) (($byId['module.hooks']['definition'] ?? []));
        foreach (['mounts', 'providers', 'hooks'] as $kind) {
            foreach ((array) ($hooks[$kind] ?? []) as $point) {
                if (!is_array($point) || !is_string($point['id'] ?? null) || $point['id'] === '') continue;
                $coverage[] = self::entry(
                    "{$kind}:{$point['id']}", 'module.hooks', $byId,
                    self::recipesFor((string) ($byId['module.hooks']['resource_uri'] ?? '')),
                    (string) ($point['purpose'] ?? ''),
                    'tests/audit_mcp_public_contracts_test.php'
                );
            }
        }

        foreach ((array) (($byId['module.assets']['definition']['assets'] ?? [])) as $asset) {
            if (!is_array($asset) || ($asset['availability'] ?? '') !== 'public' || !is_string($asset['id'] ?? null)) continue;
            $coverage[] = self::entry(
                "asset:{$asset['id']}", 'module.assets', $byId,
                self::recipesFor((string) ($byId['module.assets']['resource_uri'] ?? '')),
                (string) ($asset['rule'] ?? ''),
                'tests/audit_mcp_public_contracts_test.php'
            );
        }

        foreach ((array) (($byId['module.ui']['definition']['primitive_catalog'] ?? [])) as $primitive) {
            if (!is_array($primitive) || !is_string($primitive['id'] ?? null) || $primitive['id'] === '') continue;
            $coverage[] = self::entry(
                "primitive:{$primitive['id']}", 'module.ui', $byId,
                self::recipesFor((string) ($byId['module.ui']['resource_uri'] ?? '')),
                (string) ($primitive['error_policy'] ?? ''),
                'tests/audit_mcp_public_contracts_test.php'
            );
        }

        $packaging = (array) (($byId['module.packaging']['definition'] ?? []));
        $coverage[] = self::entry(
            'policy:module-packaging', 'module.packaging', $byId,
            array_values(array_filter((array) ($packaging['workflow'] ?? []), 'is_string')),
            implode(' ', array_filter((array) ($packaging['invariants'] ?? []), 'is_string')),
            'tests/module_package_signature_service_test.php'
        );

        usort($coverage, static fn(array $left, array $right): int => $left['capability'] <=> $right['capability']);
        return $coverage;
    }

    /** @param array<string,array<string,mixed>> $contracts @return array{capability:string,contract:string,resource_uri:string,recipes:array<int,string>,rule:string,fixture:string,validator:string} */
    private static function entry(string $capability, string $contractId, array $contracts, array $recipes, string $rule, string $fixture): array
    {
        return [
            'capability' => $capability,
            'contract' => $contractId,
            'resource_uri' => (string) ($contracts[$contractId]['resource_uri'] ?? ''),
            'recipes' => $recipes,
            'rule' => trim($rule),
            'fixture' => $fixture,
            'validator' => 'scripts/audit_mcp_public_contracts.php',
        ];
    }

    /** @return array<int,string> */
    private static function recipesFor(string $resourceUri): array
    {
        $profiles = [];
        $resolver = new ModuleRecipeResolver();
        foreach (ModuleRecipeResolver::profiles() as $profile) {
            $recipe = $resolver->resolve($profile);
            if (in_array($resourceUri, (array) ($recipe['required_resources'] ?? []), true)) $profiles[] = $profile;
        }
        return $profiles;
    }
}
