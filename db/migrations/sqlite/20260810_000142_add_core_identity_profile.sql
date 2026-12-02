ALTER TABLE clients ADD COLUMN document_type TEXT NULL;
ALTER TABLE clients ADD COLUMN nationality TEXT NULL;
ALTER TABLE clients ADD COLUMN iban TEXT NULL;
ALTER TABLE prospects ADD COLUMN document_type TEXT NULL;
ALTER TABLE prospects ADD COLUMN nationality TEXT NULL;
ALTER TABLE prospects ADD COLUMN iban TEXT NULL;

UPDATE clients
SET document_type = CASE LOWER(TRIM(COALESCE((SELECT v.value_text FROM custom_field_values v INNER JOIN custom_field_definitions d ON d.id = v.field_id WHERE d.entity_type = 'client' AND d.field_key = 'tipo_documento_identidad' AND v.entity_type = 'client' AND v.entity_id = clients.id LIMIT 1), '')))
        WHEN 'pasaporte' THEN 'passport'
        WHEN 'passport' THEN 'passport'
        WHEN 'dni' THEN 'dni'
        WHEN 'nie' THEN 'nie'
        WHEN 'cif' THEN 'cif'
        ELSE document_type
    END,
    nationality = COALESCE(NULLIF(TRIM((SELECT v.value_text FROM custom_field_values v INNER JOIN custom_field_definitions d ON d.id = v.field_id WHERE d.entity_type = 'client' AND d.field_key = 'nacionalidad' AND v.entity_type = 'client' AND v.entity_id = clients.id LIMIT 1)), ''), nationality),
    iban = COALESCE(NULLIF(UPPER(REPLACE(TRIM((SELECT v.value_text FROM custom_field_values v INNER JOIN custom_field_definitions d ON d.id = v.field_id WHERE d.entity_type = 'client' AND d.field_key = 'iban_cliente' AND v.entity_type = 'client' AND v.entity_id = clients.id LIMIT 1)), ' ', '')), ''), iban)
WHERE (document_type IS NULL OR document_type = '')
   OR (nationality IS NULL OR nationality = '')
   OR (iban IS NULL OR iban = '');

DELETE FROM custom_field_values
WHERE field_id IN (
    SELECT id FROM custom_field_definitions
    WHERE owner_module_slug = 'energia'
      AND entity_type = 'client'
      AND field_key IN ('tipo_documento_identidad', 'nacionalidad', 'iban_cliente')
);

DELETE FROM custom_field_definitions
WHERE owner_module_slug = 'energia'
  AND entity_type = 'client'
  AND field_key IN ('tipo_documento_identidad', 'nacionalidad', 'iban_cliente');
