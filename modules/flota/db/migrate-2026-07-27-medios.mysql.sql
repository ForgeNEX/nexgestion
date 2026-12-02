-- FLOTA · Migración 27-jul-2026: documentos indexados en la mediateca del
-- core (Medios / core_media) en vez de storage/docs/ propio del módulo.
-- Ejecutar UNA VEZ en producción (MySQL/MariaDB) antes de desplegar el
-- módulo actualizado: doc_upload ya intenta guardar media_id y sin la
-- columna cae al INSERT de compatibilidad (sin media_id), así que no rompe
-- si se tarda en aplicar, pero los documentos nuevos no quedarán enlazados
-- a su fila de core_media hasta que se aplique.

ALTER TABLE fl_documentos
    ADD COLUMN media_id INT NULL AFTER created_by;
