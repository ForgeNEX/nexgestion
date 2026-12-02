# Plan: almacenamiento persistente de módulos

## Objetivo

Garantizar que los ficheros operativos no se escriban dentro de `modules/<slug>` ni de `modules_custom/<slug>`, porque ambos árboles contienen código reemplazable.

## Contrato

- Las subidas nuevas de módulos se guardan bajo `uploads/media/<slug>/<area>` mediante `app_module_upload_dir()` o se registran en `app_media()` cuando corresponde a la mediateca.
- `modules_custom` es exclusivamente código y manifiesto del módulo instalado; no es almacenamiento de datos.
- Las rutas históricas de módulos se mantienen como compatibilidad de lectura durante la migración, pero no se permiten nuevas escrituras allí.

## Verificación

1. `php scripts/audit_module_storage_paths.php` no encuentra rutas locales prohibidas.
2. `php scripts/validate_module_manifests.php` incluye la auditoría.
3. Se ejecutan los lints de todos los PHP modificados y `graphify update .`.
4. Antes de la primera actualización del core se ejecuta `php scripts/migrate_legacy_module_storage.php --apply` para extraer datos heredados de `modules/`.
