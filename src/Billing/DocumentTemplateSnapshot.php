<?php

require_once __DIR__ . '/DocumentContext.php';

final class DocumentTemplateSnapshot
{
    public static function freeze(PDO $pdo): string
    {
        $context = BillingDocumentContext::load($pdo);
        $snapshot = DocumentTemplateCatalog::snapshot(
            (string) (($context['runtime']['default_template_key'] ?? DocumentTemplateCatalog::DEFAULT_KEY)),
            (array) ($context['business'] ?? []),
            (array) ($context['runtime'] ?? [])
        );
        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('No se pudo congelar la plantilla corporativa.');
        }
        return $encoded;
    }

    /** @return array<string,mixed> */
    public static function decode(mixed $snapshot): array
    {
        $decoded = json_decode((string) $snapshot, true);
        return is_array($decoded) ? $decoded : [];
    }
}
