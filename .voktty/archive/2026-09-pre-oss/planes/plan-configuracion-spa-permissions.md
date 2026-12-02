# Configuración SPA y permisos

Estado: cerrado el 2026-08-05.

## Objetivo

Estandarizar toda la superficie de Configuración para que sus navegaciones, asignaciones de permisos y guardados actualicen el shell existente mediante HTMX/SPA, sin hard refresh automático.

## Resultado

- Se auditó la superficie core de Configuración y sus mounts.
- Se definió `#config-seccion` como destino único y `window.CoreConfigSpa` como primitive común.
- Navegación, permisos de módulos y guardados relevantes conservan el shell; aplicar un tema ya no reemplaza `#main-content`.
- Se añadieron contratos estáticos y smoke runtime para prevenir regresiones.
- La arquitectura, el dominio CORE, las rutas y la continuidad quedaron actualizados.

## Verificación

`php -l`, `node --check`, `tests/configuration_spa_contract_test.php`, smoke runtime de `CoreConfigSpa` y `git diff --check` sin fallos.
