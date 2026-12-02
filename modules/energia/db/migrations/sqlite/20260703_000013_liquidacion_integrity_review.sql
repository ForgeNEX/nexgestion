ALTER TABLE mod_energia_liquidaciones ADD COLUMN integrity_review_notes TEXT DEFAULT NULL;
ALTER TABLE mod_energia_liquidaciones ADD COLUMN integrity_reviewed_by INTEGER DEFAULT NULL;
ALTER TABLE mod_energia_liquidaciones ADD COLUMN integrity_reviewed_at TEXT DEFAULT NULL;
