UPDATE settings
SET `value` = '{"customer_summary":true,"prospect_summary":true,"ticket_summary":true}'
WHERE `key` = 'ai_features_json'
  AND `value` = '{"customer_summary":true}';
