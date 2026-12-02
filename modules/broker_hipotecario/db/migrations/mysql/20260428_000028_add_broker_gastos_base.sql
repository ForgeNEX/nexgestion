ALTER TABLE broker_gastos_predefinidos
    ADD COLUMN IF NOT EXISTS base ENUM('escrituracion','hipoteca','compraventa')
    NOT NULL DEFAULT 'escrituracion'
    AFTER valor;
