-- SQLite almacena el rol como TEXT, por lo que `gerente` no requiere cambiar
-- el esquema. Esta migración versiona explícitamente la ampliación semántica.
SELECT 1;
