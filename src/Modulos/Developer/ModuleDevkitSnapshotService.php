<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use PDO;
use RuntimeException;

/** Produces the portable, public module-development snapshot consumed outside the CRM. */
final class ModuleDevkitSnapshotService
{
    public const FORMAT = 'nexgestion-module-devkit/v1';

    public function __construct(private PDO $pdo, private string $sdkPath)
    {
    }

    /** @return array<string,mixed> */
    public function build(string $mcpProtocolVersion, int $maxRequestBytes): array
    {
        $sdk = file_get_contents($this->sdkPath);
        if (!is_string($sdk)) {
            throw new RuntimeException('El SDK público de módulos no está disponible.');
        }
        $context = (new ModulePlatformContextProvider($this->pdo))->describe($mcpProtocolVersion, $maxRequestBytes);
        $contracts = (new PublicContractCatalog())->all();
        $moduleSpec = null;
        foreach ($contracts as $contract) {
            if (($contract['id'] ?? '') === 'module.spec') {
                $moduleSpec = $contract;
                break;
            }
        }
        if ($moduleSpec === null) {
            throw new RuntimeException('El contrato público module.spec no está disponible.');
        }
        $recipes = [];
        $resolver = new ModuleRecipeResolver();
        foreach (ModuleRecipeResolver::profiles() as $profile) {
            $recipes[$profile] = $resolver->resolve($profile);
        }

        return [
            'format' => self::FORMAT,
            'version' => 1,
            'contract_fingerprint' => $context['contract_fingerprint'],
            'target' => ['crm' => $context['crm'], 'mcp' => $context['mcp']],
            'package_policy' => ModulePackageSignatureService::fromEnvironment()->policy(),
            'module_spec' => $moduleSpec,
            'contracts' => $contracts,
            'recipes' => $recipes,
            'sdk' => ['path' => 'nexgestion-module.py', 'sha256' => hash('sha256', $sdk), 'content' => $sdk],
            'local_commands' => [
                'validate <module> --snapshot module-devkit.json [--module-spec module-spec.json]',
                'smoke <module> <output.zip> --snapshot module-devkit.json',
                'compatibility module-devkit.json --endpoint <mcp-url> [--token <token>]',
                'pack <module> <output.zip>',
                'inspect <output.zip>',
                'attest <output.zip> --endpoint <mcp-url> [--token <token>]',
            ],
            'security' => [
                'contains_secrets' => false,
                'contains_host_paths' => false,
                'manual_module_installation' => true,
                'mcp_accepts_module_binary' => false,
            ],
        ];
    }
}
