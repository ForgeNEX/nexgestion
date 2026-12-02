UPDATE broker_expedientes e
JOIN broker_simulaciones s ON s.id = e.simulacion_id
SET
  e.honorarios_fijos = CASE
    WHEN e.honorarios_fijos IS NOT NULL THEN e.honorarios_fijos
    WHEN JSON_VALID(s.datos_json)
         AND JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios')) IS NOT NULL
         AND JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios')) <> ''
      THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios')) AS DECIMAL(10,2))
    WHEN JSON_VALID(s.datos_json)
         AND JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios_inmo')) IS NOT NULL
         AND JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios_inmo')) <> ''
      THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(s.datos_json, '$.honorarios_inmo')) AS DECIMAL(10,2))
    ELSE e.honorarios_fijos
  END
WHERE e.simulacion_id IS NOT NULL;

UPDATE broker_expedientes
SET honorarios_porcentaje = ROUND((honorarios_fijos / precio_compraventa) * 100, 2)
WHERE simulacion_id IS NOT NULL
  AND (honorarios_porcentaje IS NULL OR honorarios_porcentaje = 0)
  AND honorarios_fijos IS NOT NULL
  AND honorarios_fijos > 0
  AND precio_compraventa IS NOT NULL
  AND precio_compraventa > 0;
