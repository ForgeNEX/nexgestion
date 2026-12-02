-- SQLite no soporta FULLTEXT. SearchService usa LIKE como fallback automático.
-- Esta migración existe solo para mantener la paridad de numeración entre drivers.
SELECT 1;
