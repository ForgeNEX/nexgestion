# WP Connector - Guía Operativa y Técnica

## 1) Flujo funcional actual

### 1. Configuración del sitio
- Desde `WP Connector · Admin` se guarda:
  - `site_key`
  - `base_url`
  - credenciales API (`auth_user`, `auth_secret`)
  - `webhook_secret`
  - `mode` (`pull`, `push`, `hybrid`)
- Al guardar, se crea/actualiza sitio y se encola el scheduler del módulo.

### 2. Conectividad
- `test_connection` valida:
  - `GET /wp-json`
  - `GET /wp-json/wc/v3/system_status`
- Si Woo API falla, se devuelve error específico con HTTP code.

### 3. Pull incremental
- `pull_now` y el scheduler llaman `wp_connector_pull_site()`.
- Endpoints usados:
  - `/wp-json/wc/v3/customers`
  - `/wp-json/wc/v3/orders`
- Control incremental por checkpoints:
  - `customers_updated_after`
  - `orders_updated_after`

### 4. Webhook inbound
- Endpoint: `modules/wp_connector/public/webhook.php`
- Requiere:
  - query `site_key`
  - header `X-WP-Signature` (HMAC SHA256 sobre raw body)
  - `X-Event-Id` (recomendado)
  - `X-WP-Event`
- Se guarda evento como `received` en `wp_connector_webhook_events`.
- `receive_webhook` (manual) o scheduler (automático) procesa pendientes.

### 5. Scheduler automático
- Job: `App\Jobs\WPConnectorSyncJob`.
- Ejecuta:
  - pull en sitios activos de modo `pull`/`hybrid` si venció intervalo
  - procesamiento de webhooks pendientes
  - auto-reprogramación

## 2) Dependencia con cron general

Este módulo depende del worker global del CRM.

Comando worker:

```bash
php bin/worker.php --once --max-jobs=50
```

Cron recomendado:

```cron
* * * * * php /ruta/crm/bin/worker.php --once --max-jobs=50
```

## 3) Modelo de datos

Tablas del módulo:
- `wp_connector_sites`
- `wp_connector_sync_runs`
- `wp_connector_webhook_events`
- `wp_connector_checkpoints`
- `wp_connector_client_map`
- `wp_connector_order_map`

## 4) Mapeos actuales

### Customers -> clients
- Busca cliente por `wp_connector_client_map`.
- Si no existe, intenta dedupe por email.
- Si no encuentra, crea cliente nuevo en `clients`.
- Luego actualiza/crea map en `wp_connector_client_map`.

### Orders -> order_map
- Upsert por (`site_id`, `external_order_id`).
- Guarda estado, total, moneda y payload JSON.
- Vincula `local_client_id` si existe mapeo de customer.

## 5) Seguridad
- Firma HMAC obligatoria en webhook si hay `webhook_secret` configurado.
- Idempotencia por `event_id` único.
- Se recomienda rotar secretos periódicamente.

## 6) Troubleshooting rápido

### Error de conexión Woo
- Verificar `auth_user` y `auth_secret`.
- Verificar permisos REST en WooCommerce.
- Confirmar que `/wp-json/wc/v3/system_status` responde con 2xx.

### Pull sin datos
- Revisar `wp_connector_sync_runs.stats_json`.
- Revisar checkpoints en `wp_connector_checkpoints`.
- Probar `pull_now` manual y verificar errores HTTP.

### Webhooks no aplican cambios
- Revisar si firma HMAC coincide (`X-WP-Signature`).
- Revisar cola en `wp_connector_webhook_events` (`received`, `failed`).
- Ejecutar `receive_webhook` manual para inspección.

### Desinstalación falla por FK
- Ya corregido en SQL uninstall: borra en orden child->parent y desactiva FK checks en MySQL durante el drop.

## 7) Extensiones pendientes recomendadas
- Push CRM -> WP de clientes (alta/actualización).
- Config por sitio de entidades activas (`customers`, `orders`).
- Panel de reproceso selectivo de fallidos.
- Alertas por desincronización (edad de último pull, errores consecutivos).
