UPDATE broker_gastos_predefinidos
SET base = CASE
    WHEN lower(trim(base)) IN ('hipoteca_solicitada', 'hipoteca') THEN 'hipoteca'
    WHEN lower(trim(base)) IN ('precio_compraventa', 'compraventa', 'precio') THEN 'compraventa'
    ELSE 'escrituracion'
END;
