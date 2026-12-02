-- Pool de tenants en caliente: inventario de slots de reserva y mapa entre la
-- clave de recurso (permanente, opaca) y el cliente que acaba ocupandola.
--
-- Ver PROMPTS/planes/plan-pool-tenants-onboarding-instantaneo.md.
--
-- Retrocompatibilidad: `tenants.resource_key` nace NULL para todo lo que ya
-- existe, y la resolucion es COALESCE(resource_key, slug). Un tenant antiguo
-- sigue resolviendo a su directorio de siempre, asi que no hay nada que
-- migrar, ni renombrar, ni parar.

CREATE TABLE IF NOT EXISTS tenant_pool_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    resource_key VARCHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'filling',
    crm_image VARCHAR(255) NOT NULL DEFAULT '',
    tenant_port VARCHAR(20) NOT NULL DEFAULT '',
    modules_preloaded TEXT NULL,
    fill_job_id BIGINT UNSIGNED NULL,
    filled_at DATETIME NULL,
    claimed_at DATETIME NULL,
    claimed_tenant_id BIGINT UNSIGNED NULL,
    retired_at DATETIME NULL,
    last_error TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_pool_slots_resource_key (resource_key),
    KEY idx_tenant_pool_slots_status (status),
    KEY idx_tenant_pool_slots_claimed_tenant (claimed_tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El mapa que el panel web ensena: que clave de recurso lleva cada cliente.
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS resource_key VARCHAR(64) NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS pool_slot_id BIGINT UNSIGNED NULL;

CREATE INDEX IF NOT EXISTS idx_tenants_resource_key ON tenants (resource_key);

-- Y en la solicitud, para que el job de alta sepa si tiene que desplegar o
-- solo reclamar, y contra que slot.
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS pool_slot_id BIGINT UNSIGNED NULL;
