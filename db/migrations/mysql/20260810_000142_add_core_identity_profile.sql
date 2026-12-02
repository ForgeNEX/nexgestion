ALTER TABLE clients
    ADD COLUMN IF NOT EXISTS document_type VARCHAR(24) NULL AFTER dni,
    ADD COLUMN IF NOT EXISTS nationality VARCHAR(120) NULL AFTER document_type,
    ADD COLUMN IF NOT EXISTS iban VARCHAR(34) NULL AFTER nationality;

ALTER TABLE prospects
    ADD COLUMN IF NOT EXISTS document_type VARCHAR(24) NULL AFTER dni,
    ADD COLUMN IF NOT EXISTS nationality VARCHAR(120) NULL AFTER document_type,
    ADD COLUMN IF NOT EXISTS iban VARCHAR(34) NULL AFTER nationality;

UPDATE clients c
LEFT JOIN custom_field_definitions d_doc ON d_doc.entity_type = 'client' AND d_doc.field_key = 'tipo_documento_identidad'
LEFT JOIN custom_field_values v_doc ON v_doc.field_id = d_doc.id AND v_doc.entity_type = 'client' AND v_doc.entity_id = c.id
LEFT JOIN custom_field_definitions d_nat ON d_nat.entity_type = 'client' AND d_nat.field_key = 'nacionalidad'
LEFT JOIN custom_field_values v_nat ON v_nat.field_id = d_nat.id AND v_nat.entity_type = 'client' AND v_nat.entity_id = c.id
LEFT JOIN custom_field_definitions d_iban ON d_iban.entity_type = 'client' AND d_iban.field_key = 'iban_cliente'
LEFT JOIN custom_field_values v_iban ON v_iban.field_id = d_iban.id AND v_iban.entity_type = 'client' AND v_iban.entity_id = c.id
SET c.document_type = CASE LOWER(TRIM(COALESCE(v_doc.value_text, '')))
        WHEN 'pasaporte' THEN 'passport'
        WHEN 'passport' THEN 'passport'
        WHEN 'dni' THEN 'dni'
        WHEN 'nie' THEN 'nie'
        WHEN 'cif' THEN 'cif'
        ELSE c.document_type
    END,
    c.nationality = CASE WHEN NULLIF(TRIM(COALESCE(v_nat.value_text, '')), '') IS NOT NULL THEN TRIM(v_nat.value_text) ELSE c.nationality END,
    c.iban = CASE WHEN NULLIF(TRIM(COALESCE(v_iban.value_text, '')), '') IS NOT NULL THEN UPPER(REPLACE(TRIM(v_iban.value_text), ' ', '')) ELSE c.iban END
WHERE (c.document_type IS NULL OR c.document_type = '')
   OR (c.nationality IS NULL OR c.nationality = '')
   OR (c.iban IS NULL OR c.iban = '');

DELETE v FROM custom_field_values v
INNER JOIN custom_field_definitions d ON d.id = v.field_id
WHERE d.owner_module_slug = 'energia'
  AND d.entity_type = 'client'
  AND d.field_key IN ('tipo_documento_identidad', 'nacionalidad', 'iban_cliente');

DELETE FROM custom_field_definitions
WHERE owner_module_slug = 'energia'
  AND entity_type = 'client'
  AND field_key IN ('tipo_documento_identidad', 'nacionalidad', 'iban_cliente');
