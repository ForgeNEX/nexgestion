-- Retirada operativa del IA Core legacy.
-- Los snapshots ai_* se conservan hasta aprobar una política de retención.
DELETE FROM settings
WHERE `key` IN (
    'ai_enabled',
    'ai_provider',
    'ai_base_url',
    'ai_model',
    'ai_model_fast',
    'ai_model_pro',
    'ai_api_key',
    'ai_features_json',
    'ai_token_mode'
);
