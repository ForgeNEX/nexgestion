# Integraciones Externas Core

## Objetivo
Estandarizar llamadas API salientes (Apify, WordPress, etc.) con:
- Cliente HTTP común.
- Secretos cifrados en base de datos.
- Ejecución asíncrona por cola.
- Logs técnicos de éxito/error.
- Cuotas por proveedor (rate limit por minuto).

## Piezas
- `App\Integration\ExternalApiClient`
- `App\Integration\SecretVault`
- `App\Integration\ExternalApiJob`
- `App\Integration\ExternalApiBatchJob`
- `App\Integration\IntegrationDispatcher`

## Guardar secreto
```php
app_secret_vault()->put('apify', 'api_token', 'apify_api_xxx', (int)($_SESSION['user_id'] ?? 0));
```

## Lanzar llamada asíncrona
```php
app_integrations()->dispatchExternalCall(
    'apify',
    'dataset.sync',
    'https://api.apify.com/v2/datasets',
    [
        'method' => 'GET',
        'headers' => [
            // Se puede mezclar header fijo y secretos resueltos por vault
            'Accept' => 'application/json',
        ],
        'secret_refs' => [
            // nombre_header => secret_key (guardado en vault)
            'Authorization' => 'api_token',
        ],
        'retries' => 2,
        'timeout_sec' => 30,
    ],
    'default'
);
```

Nota: para `Authorization` suele guardarse ya con prefijo `Bearer ...` en el secreto.

## Lanzar lote concurrente (una sola ejecución de job)
```php
app_integrations()->dispatchExternalBatch(
    'multi_api',
    'nightly.sync',
    [
        [
            'method' => 'GET',
            'url' => 'https://api.apify.com/v2/datasets',
            'headers' => ['Accept' => 'application/json'],
            'secret_refs' => ['Authorization' => 'apify_token'],
        ],
        [
            'method' => 'GET',
            'url' => 'https://miwp.com/wp-json/wc/v3/orders',
            'headers' => ['Accept' => 'application/json'],
            'secret_refs' => ['Authorization' => 'wp_token'],
        ],
    ],
    6, // concurrencia máxima dentro del batch
    'default'
);
```

También puedes usar `ExternalApiClient::requestMany()` directamente si necesitas concurrencia en proceso.

## Cuotas por proveedor (anti picos)
Configurar límite global por API/proveedor:
```php
app_integrations()->setProviderRateLimit('apify', 300, true);     // 300 req/min
app_integrations()->setProviderRateLimit('wordpress', 180, true); // 180 req/min
```

Helper equivalente:
```php
app_integration_rate_limiter()->upsertLimit('woocommerce', 120, true);
```

Override puntual por job:
```php
app_integrations()->dispatchExternalCall(
    'apify',
    'dataset.sync',
    'https://api.apify.com/v2/datasets',
    [
        'method' => 'GET',
        'max_requests_per_min' => 500
    ]
);
```

Si se excede cuota, el job falla y reintenta por backoff de cola.

## Worker
Requiere worker activo:
```bash
php bin/worker.php --queue=default --sleep=2 --max-jobs=20
```

## Trazabilidad
Cada ejecución guarda un registro en `core_integration_logs` con:
- `provider`, `operation`, `endpoint`, `method`
- estado HTTP, intentos, duración
- error y extracto de respuesta
