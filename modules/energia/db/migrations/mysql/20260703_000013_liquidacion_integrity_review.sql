ALTER TABLE mod_energia_liquidaciones
  ADD COLUMN integrity_review_notes TEXT NULL AFTER total_recuperaciones,
  ADD COLUMN integrity_reviewed_by INT NULL AFTER integrity_review_notes,
  ADD COLUMN integrity_reviewed_at DATETIME NULL AFTER integrity_reviewed_by;
