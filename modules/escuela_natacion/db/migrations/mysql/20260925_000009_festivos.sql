-- Días no lectivos (festivos y cierres) por periodo: el horario de uso diario no proyecta clases esos días.

ALTER TABLE mod_swim_periods ADD COLUMN IF NOT EXISTS closed_dates_json TEXT NULL;
