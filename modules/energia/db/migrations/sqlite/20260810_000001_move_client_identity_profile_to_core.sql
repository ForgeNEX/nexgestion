DELETE FROM custom_field_definitions
WHERE owner_module_slug = 'energia'
  AND entity_type = 'client'
  AND field_key IN ('tipo_documento_identidad', 'nacionalidad', 'iban_cliente');
