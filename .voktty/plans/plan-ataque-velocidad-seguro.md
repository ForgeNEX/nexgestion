# Plan de ataque seguro para recuperar velocidad

## Objetivo

Eliminar trabajo de esquema, purgas y consultas repetidas del camino web sin borrar datos, romper instalaciones antiguas ni cambiar la experiencia funcional del CRM.

## Reglas de seguridad

- No purgar jobs, notificaciones ni registros durante la optimización.
- Toda modificación de esquema debe ser una migración idempotente ejecutada fuera de las peticiones web.
- Mantener una ruta de rollback por fase y detenerse si aumentan errores 5xx, timeouts o fallos de contratos.
- Conservar las mejoras ya aplicadas en `GestorModulos` y `topbar_icons`.

## Tareas

- [x] **1. Crear baseline reproducible.** Se tomó baseline estática y de base de datos; queda pendiente la medición autenticada de p50/p95 porque no hay servidor PHP/NGINX escuchando en este entorno.

- [x] **2. Sacar el bootstrap de esquema de `db.php` del tráfico web.** El DDL, las reparaciones y el seed quedan limitados a CLI/instalación o a `WEB_SCHEMA_BOOTSTRAP` explícito; la instalación nueva conserva migraciones idempotentes.

- [x] **3. Sacar el bootstrap de Knowledge del sidebar.** Se añadió la migración MySQL/SQLite y el sidebar comprueba tablas preparadas sin ejecutar DDL ni backfill en HTTP.

- [x] **4. Desacoplar la purga de notificaciones del SSE.** SSE solo consulta novedades y mantiene heartbeat; la purga se ejecuta en cron y queda limitada a una vez por minuto en topbar/contador como respaldo.

- [x] **5. Reducir el coste del sidebar.** El badge personal de tickets se cachea 15 segundos por usuario y se reutiliza también en el shell de administración; las métricas existentes conservan su TTL.

- [ ] **6. Reparar la cola antes de drenarla.** El código vigente ya usa `delivered_at` y las pruebas confirman que no referencia `accepted_at`; los logs con ese error son históricos. Los 628 jobs se han conservado intactos. Falta una ejecución controlada del backlog, que requiere autorizar el posible envío de correos externos y vigilar `failed_at`, intentos y errores.

- [x] **7. Optimizar assets globales solo después del backend.** GridStack y su runtime dejaron de cargarse globalmente porque las vistas ya disponen de `CRMAssetLoader`/fallback bajo demanda; Tagify, Lucide y CoreChat quedan sin cambios hasta completar cobertura autenticada.

- [ ] **8. Verificación final y decisión de despliegue.** Ejecutar lint PHP, contratos existentes, prueba aislada de sincronización, smoke tests autenticados, EXPLAIN de consultas críticas, Lighthouse/DevTools y comparación p95. Desplegar por fases con rollback preparado. Verificar: mejora medible, cero aumento de errores, permisos intactos, SSE estable y modales/navegación sin cambios secundarios.

## Criterios de éxito

- Ninguna petición web normal ejecuta DDL ni reparaciones de datos.
- SSE no realiza purgas repetidas por conexión.
- La carga inicial y la navegación HTMX mejoran en p95, no solo en tamaño de código.
- No se eliminan datos ni jobs y las pruebas funcionales permanecen en cero fallos.

## Orden recomendado

Ejecutar 1 antes de cualquier cambio; después 2 y 3; luego 4 y 6; finalmente 5 y 7. La tarea 8 siempre debe ser la última.
