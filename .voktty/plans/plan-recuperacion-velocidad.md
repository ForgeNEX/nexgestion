# Plan de recuperación de velocidad del CRM

## Objetivo

Reducir la latencia de carga y navegación eliminando trabajo repetido del camino normal, conservando la sincronización y los permisos sin cambios funcionales.

## Tareas

- [x] Reutilizar en memoria la identidad del grupo Administrador y evitar escrituras idénticas en `settings` → verificado con la prueba aislada de sincronización.
- [x] Sustituir las comprobaciones de permisos/accesos fila a fila por precargas agrupadas → verificado con SQLite: existentes conservados y faltantes creados.
- [x] Evitar actualizaciones masivas idénticas del grupo Administrador → aplicado con condiciones de cambio.
- [x] Limitar la purga de notificaciones de la topbar y usar su ruta de fragmento específica → aplicado y validado por sintaxis.
- [x] Ejecutar pruebas de contratos, sintaxis PHP y revisión del diff → completado sin errores.

## Límites

No se tocarán datos existentes, migraciones, colas ni la arquitectura de módulos. El backlog de jobs queda señalado para operación/monitorización, pero no se purgará automáticamente.

## Hecho cuando

- La sincronización conserva altas y reparaciones de permisos.
- Una petición normal no ejecuta miles de `SELECT` individuales para permisos existentes.
- La topbar conserva su comportamiento y reduce trabajo repetido.
- Las pruebas y validaciones pasan.
