UPDATE broker_expedientes
SET honorarios_fijos = (
    SELECT
        CASE
            WHEN json_valid(s.datos_json) AND json_extract(s.datos_json, '$.honorarios') IS NOT NULL
                THEN CAST(json_extract(s.datos_json, '$.honorarios') AS REAL)
            WHEN json_valid(s.datos_json) AND json_extract(s.datos_json, '$.honorarios_inmo') IS NOT NULL
                THEN CAST(json_extract(s.datos_json, '$.honorarios_inmo') AS REAL)
            ELSE NULL
        END
    FROM broker_simulaciones s
    WHERE s.id = broker_expedientes.simulacion_id
)
WHERE simulacion_id IS NOT NULL
  AND (honorarios_fijos IS NULL OR honorarios_fijos = 0);

UPDATE broker_expedientes
SET honorarios_porcentaje = ROUND((honorarios_fijos / precio_compraventa) * 100, 2)
WHERE simulacion_id IS NOT NULL
  AND (honorarios_porcentaje IS NULL OR honorarios_porcentaje = 0)
  AND honorarios_fijos IS NOT NULL
  AND honorarios_fijos > 0
  AND precio_compraventa IS NOT NULL
  AND precio_compraventa > 0;
