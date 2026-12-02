INSERT INTO custom_field_definitions (
    owner_module_slug, entity_type, field_key, label, field_type,
    is_required, options_json, settings_json, is_active, sort_order
) VALUES (
    'energia', 'client', 'iban_cliente', 'IBAN habitual del cliente', 'text',
    0, NULL, '{"sensitive":true,"mask":"last4","transfer_on_conversion":false}', 1, 240
)
ON DUPLICATE KEY UPDATE id = id;
