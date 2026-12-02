<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use PDO;

/** Builds a stable, non-sensitive compatibility snapshot for external module agents. */
final class ModulePlatformContextProvider
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, mixed> */
    public function describe(string $mcpProtocolVersion, int $maxRequestBytes): array
    {
        $contracts = (new PublicContractCatalog())->all();
        $guides = (new PublicModuleGuideCatalog())->all();
        $contractVersions = array_map(static fn(array $contract): array => [
            'id' => $contract['id'],
            'version' => $contract['version'],
            'resource_uri' => $contract['resource_uri'],
            'definition' => $contract['definition'],
        ], $contracts);
        $guideVersions = array_map(static fn(array $guide): array => [
            'id' => $guide['id'],
            'version' => $guide['version'],
            'uri' => $guide['uri'],
            'contract_ids' => $guide['contract_ids'],
        ], $guides);
        $assets = array_values(array_filter(PublicModuleExtensionCatalog::assets(), static fn(array $asset): bool => ($asset['availability'] ?? '') === 'public'));
        $extensionPoints = [];
        foreach (PublicModuleExtensionCatalog::extensionPoints() as $kind => $points) {
            $extensionPoints[$kind] = array_values(array_map(static fn(array $point): array => [
                'id' => $point['id'],
                'kind' => $point['kind'],
                'manifest_key' => $point['manifest_key'],
            ], $points));
        }

        $fingerprintPayload = [
            'contracts' => $contractVersions,
            'guides' => $guideVersions,
            'profiles' => ModuleRecipeResolver::profiles(),
        ];
        $encoded = json_encode($fingerprintPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'schema_version' => 1,
            'contract_fingerprint' => hash('sha256', is_string($encoded) ? $encoded : ''),
            'crm' => ['version' => defined('APP_VERSION') ? APP_VERSION : 'unknown'],
            'mcp' => ['protocol_version' => $mcpProtocolVersion, 'max_request_bytes' => $maxRequestBytes],
            'runtime' => [
                'php_version' => PHP_VERSION,
                'php_version_id' => PHP_VERSION_ID,
                'database_driver' => strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)),
                'supported_database_drivers' => array_values(array_intersect(['mysql', 'sqlite'], PDO::getAvailableDrivers())),
                'locale' => setlocale(LC_CTYPE, 0) ?: 'C',
                'timezone' => date_default_timezone_get(),
            ],
            'module_profiles' => ModuleRecipeResolver::profiles(),
            'public_capabilities' => [
                'contracts' => array_map(static fn(array $contract): array => [
                    'id' => $contract['id'],
                    'version' => $contract['version'],
                    'resource_uri' => $contract['resource_uri'],
                ], $contracts),
                'guides' => $guideVersions,
                'assets' => $assets,
                'extension_points' => $extensionPoints,
            ],
            'security' => [
                'contains_secrets' => false,
                'contains_host_paths' => false,
                'manual_module_installation' => true,
            ],
        ];
    }

    /** @param array<int, array{id:string,version:string}> $knownContracts
     *  @return array<string, mixed>
     */
    public function changesSince(string $sinceFingerprint, array $knownContracts = []): array
    {
        $context = $this->describe('2025-06-18', 262144);
        $currentFingerprint = (string) $context['contract_fingerprint'];
        $currentContracts = (array) ($context['public_capabilities']['contracts'] ?? []);
        $currentById = [];
        foreach ($currentContracts as $contract) {
            if (is_array($contract) && is_string($contract['id'] ?? null)) $currentById[$contract['id']] = $contract;
        }
        $knownById = [];
        foreach ($knownContracts as $contract) {
            if (is_string($contract['id'] ?? null) && is_string($contract['version'] ?? null)) $knownById[$contract['id']] = $contract;
        }

        $changed = !hash_equals($currentFingerprint, strtolower($sinceFingerprint));
        $added = [];
        $changedContracts = [];
        foreach ($currentById as $id => $contract) {
            if (!isset($knownById[$id])) {
                $added[] = $contract;
                continue;
            }
            if (($knownById[$id]['version'] ?? '') !== ($contract['version'] ?? '')) {
                $changedContracts[] = $contract;
            }
        }
        $removed = [];
        foreach ($knownById as $id => $contract) {
            if (!isset($currentById[$id])) $removed[] = ['id' => $id, 'version' => $contract['version']];
        }

        return [
            'changed' => $changed,
            'current_fingerprint' => $currentFingerprint,
            'diff_available' => $knownContracts !== [],
            'changes' => [
                'added_contracts' => $changed ? $added : [],
                'version_changed_contracts' => $changed ? $changedContracts : [],
                'removed_contracts' => $changed ? $removed : [],
            ],
            'refresh_required' => $changed,
            'refresh_resources' => $changed ? array_values(array_unique(array_merge(
                array_column($currentContracts, 'resource_uri'),
                array_column((array) ($context['public_capabilities']['guides'] ?? []), 'uri')
            ))) : [],
            'next_actions' => $changed
                ? ['resources/read para refresh_resources', 'get_platform_context', 'resolve_module_recipe antes de empaquetar o escribir.']
                : ['El snapshot local sigue siendo compatible; continuar con validate_module o empaquetado local.'],
        ];
    }
}
