<?php

declare(strict_types=1);

if (!function_exists('contracts_signature_core_invoke')) {
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $serverOverrides
     * @return array<string, mixed>
     */
    function contracts_signature_core_invoke(
        string $actionId,
        array $query = [],
        array $post = [],
        string $method = 'POST',
        array $serverOverrides = []
    ): array {
        global $pdo;
        $basePath = realpath(__DIR__ . '/../../../');
        if (!$basePath || !$pdo instanceof \PDO) {
            return ['ok' => false, 'error' => 'Contexto de aplicación no disponible.'];
        }

        require_once $basePath . '/src/Modulos/CapabilityInvoker.php';

        try {
            $gestorModulos = new \App\Modulos\GestorModulos($pdo, $basePath);
            $invoker = new \App\Modulos\CapabilityInvoker($gestorModulos);
            return $invoker->invoke(
                'crm.signatures.core',
                $actionId,
                $query,
                $post,
                $method,
                $serverOverrides
            );
        } catch (\Throwable $exception) {
            error_log('[contracts] signature capability error: ' . $exception->getMessage());
            return ['ok' => false, 'error' => 'La capability de firmas no está disponible.'];
        }
    }
}

if (!function_exists('contracts_signature_core_idempotency_key')) {
    function contracts_signature_core_idempotency_key(string $fallback): string
    {
        $header = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        if ($header !== '') {
            return $header;
        }

        $posted = trim((string) ($_POST['idempotency_key'] ?? ''));
        return $posted !== '' ? $posted : $fallback;
    }
}

