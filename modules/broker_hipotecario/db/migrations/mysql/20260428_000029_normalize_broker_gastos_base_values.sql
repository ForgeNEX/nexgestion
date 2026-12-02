UPDATE broker_gastos_predefinidos
SET base = CASE
    WHEN LOWER(TRIM(base)) IN ('hipoteca_solicitada', 'hipoteca') THEN 'hipoteca'
    WHEN LOWER(TRIM(base)) IN ('precio_compraventa', 'compraventa', 'precio') THEN 'compraventa'
    ELSE 'escrituracion'
END;
