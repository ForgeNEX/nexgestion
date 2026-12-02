-- Perfil sectorial de titular: opcional, reutilizable desde la ficha core del cliente.
INSERT INTO custom_field_definitions (
    owner_module_slug, entity_type, field_key, label, field_type,
    is_required, options_json, settings_json, is_active, sort_order
) VALUES
(
    'energia', 'client', 'clasificacion_energia', 'Clasificación energética del titular', 'select',
    0, '["Residencial","Negocio","Industrial","Empresa"]', '{"transfer_on_conversion":true}', 1, 241
),
(
    'energia', 'client', 'nacionalidad', 'Nacionalidad', 'text',
    0, NULL, '{"transfer_on_conversion":true}', 1, 242
),
(
    'energia', 'client', 'tipo_documento_identidad', 'Tipo de documento', 'select',
    0, '["DNI","NIE","CIF","Pasaporte"]', '{"transfer_on_conversion":true}', 1, 243
)
ON DUPLICATE KEY UPDATE id = id;
