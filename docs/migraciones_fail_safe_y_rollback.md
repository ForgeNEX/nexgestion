# Migraciones: Fail-Safe y Rollback Operativo

## Qué hace ahora el sistema

- Core (`schema_migrations`) y módulos (`module_schema_migrations`) guardan:
  - `status` (`applied` / `failed`)
  - `checksum`
  - `error_message`
  - `last_attempted_at`
- Si hay una migración en `failed`, el runner **detiene** nuevas migraciones.
- Se aplica transacción por archivo de migración para evitar parciales.

## Flujo de recuperación recomendado

1. Revisar error en logs (`MigrationRunner` / `GestorModulos`).
2. Corregir SQL de la migración fallida o preparar una nueva migración compensatoria.
3. Verificar estado en tabla:
   - Core: `schema_migrations`
   - Módulos: `module_schema_migrations`
4. Tras corregir:
   - Opción A: actualizar fila `failed` a `applied` solo si el cambio ya quedó aplicado manualmente.
   - Opción B: eliminar fila `failed` para reintentar ejecución automática del archivo.
5. Reejecutar arranque/app para que el runner vuelva a intentar pendientes.

## Drift de una migración ya aplicada

Un aviso `Drift detected in already applied migration` significa que el
checksum del archivo desplegado no coincide con el checksum guardado en
`schema_migrations`. No debe resolverse borrando la fila ni ejecutando de
nuevo el SQL histórico.

Procedimiento obligatorio:

1. Confirmar si el cambio es solo de finales de línea. El runner ya acepta LF,
   CRLF y CR equivalentes.
2. Si cambió el contenido, restaurar la intención mediante una migración nueva
   y dejar intacto el archivo histórico.
3. Si el archivo histórico ya fue modificado en una versión publicada, crear
   una migración de reconciliación de metadata que actualice únicamente los
   checksums antiguos conocidos, con `WHERE migration`, `status = 'applied'` y
   una lista cerrada de hashes. Nunca aceptar cualquier checksum.
4. Repetir la reparación para MySQL y SQLite, probarla sobre una base aislada y
   verificar que el checksum final coincide con el archivo desplegado.

Caso reparado en este repositorio:

- `20260601_000085_grant_booking_to_usuarios.sql` fue modificado después de
  aplicarse.
- `20260731_000130_ensure_booking_module_registration.sql` conserva el efecto
  funcional trasladado.
- `20260804_000131_reconcile_booking_migration_checksum.sql` reconcilia solo
  los hashes históricos conocidos y no reejecuta `000085`.

## Entry points Docker

`bin/migrate_core_and_modules.php` es el dueño explícito de la ejecución de
migraciones. Define `NEXGESTION_MIGRATION_ENTRYPOINT` antes de cargar `db.php`,
por lo que el bootstrap no ejecuta el runner una segunda vez. Los scripts de
sincronización que solo cargan `db.php` mantienen la ejecución automática
configurada por `MIGRATIONS_AUTO_RUN`.

## Nota de gobierno

- No editar migraciones ya aplicadas en producción (el checksum detecta drift).
- Preferir migraciones nuevas de corrección sobre reescritura de históricas.
- Una IA debe leer este documento antes de crear o modificar migraciones.
- Una migración aplicada es un registro histórico inmutable: cambios de
  negocio, seeds o permisos posteriores siempre reciben un nuevo timestamp y
  una pareja MySQL/SQLite.
- Un update correcto debe terminar sin `Drift detected` ni migraciones
  `failed`; el mensaje `OK` por sí solo no basta como verificación.
