-- Fase 1 · el almacen del core alcanza a lo que los modulos ya hacen por su cuenta.
--
-- DOS COLUMNAS Y UNA TABLA. Nada mas, y en concreto NO se toca
-- `uq_custom_field_entity_key (entity_type, field_key)`: ese indice no es lo que
-- deja fuera a docuinmo ni a gestion_documental. Lo que los deja fuera es que el
-- almacen del core esta DIRECCIONADO POR CLAVE en cinco capas -el `name` del
-- control, el mapa de `saveEntityValues()`, el de `getEntityValues()`, el JSON de
-- `data-custom-fields` y el JavaScript del listado-, asi que dos definiciones con
-- la misma clave caerian en una sola casilla del POST y una de las dos se
-- perderia EN SILENCIO. Levantar el indice sin re-direccionar las cinco capas
-- reabriria, a mayor escala, el descarte silencioso que el lote 1 cerro.
--
-- `section_key` es NOT NULL a proposito: en una clave unica MySQL y SQLite
-- tratan cada NULL como distinto, asi que una columna nulable dentro de un
-- indice unico habria ANULADO la unicidad que hoy existe. Con un valor por
-- defecto constante toda fila que ya existia queda en `general`, que es
-- exactamente el comportamiento de hoy -una sola seccion- dicho con un nombre.
--
-- `custom_field_sections` es METADATO OPCIONAL: una seccion existe porque una
-- definicion la nombra, y esta tabla solo aporta etiqueta y orden cuando hay
-- fila. Por eso la migracion no siembra ninguna: sin filas, la zona sigue
-- pintando lo mismo que antes.
--
-- Y SOLO LLEVA ETIQUETA Y ORDEN. No hay `is_active`: una seccion apagada tendria
-- que dejar de pintar sus campos, y eso es esconder datos por la puerta de atras
-- -la visibilidad por campo es otra fase, con su permiso-. Lo que ya apaga un
-- campo es `custom_field_definitions.is_active`. Una columna que nadie lee es
-- exactamente el defecto de `prov_custom_fields.validacion_json`, y no se repite
-- en el mismo lote que lo senala.
ALTER TABLE custom_field_definitions
    ADD COLUMN IF NOT EXISTS section_key VARCHAR(64) NOT NULL DEFAULT 'general' AFTER entity_type,
    ADD COLUMN IF NOT EXISTS validation_json LONGTEXT NULL AFTER settings_json;

UPDATE custom_field_definitions
   SET section_key = 'general'
 WHERE section_key IS NULL OR TRIM(section_key) = '';

CREATE TABLE IF NOT EXISTS custom_field_sections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(64) NOT NULL,
    section_key VARCHAR(64) NOT NULL,
    label VARCHAR(120) NOT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_custom_field_section (entity_type, section_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
