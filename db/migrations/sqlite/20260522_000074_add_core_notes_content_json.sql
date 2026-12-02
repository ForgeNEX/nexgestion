-- Add structured payload for block editors in core notes.
ALTER TABLE core_notes ADD COLUMN content_json TEXT NULL;
