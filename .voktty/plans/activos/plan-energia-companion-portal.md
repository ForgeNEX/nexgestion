# Energía en companion staff y portal cliente

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Cuatro de cinco tareas hechas; la
> quinta a medias y sin guarda.
> Evidencia: dispatcher autenticado (`api/resources/PortalModulesResource.php:22-24` con
> `PortalSession::requireClient()`, ruta en `api/index.php:528`); la garantia de "operacion
> no declarada" se cumple de verdad en `src/Modulos/GestorModulos.php:2015-2023`, que solo
> devuelve el adaptador si la operacion Y el metodo estan en `manifest.portal_mobile.operations`;
> pertenencia y 404 reales en `modules/energia/api/portal_mobile.php:10-12,16,24,28,31`, con
> DTO de nueve campos explicitos, sin CUPS ni IBAN; pantalla staff y portal en
> `app_android_flutter/lib/features/portal/portal_energy_screen.dart` y
> `features/home/home_screen.dart:346,498`.
> FALTA:
> - `api/portal-openapi.json` documenta 17 rutas `/portal/...` y NINGUNA es
>   `/portal/modules/{slug}/{operation}`. La ruta existe y no esta documentada.
> - `scripts/validate_module_manifests.php:188-251` valida exhaustivamente `staff_mobile`
>   pero NO valida `portal_mobile`: el contrato declarativo del plan no tiene guarda.
> - `portal_mobile` no aparece en ningun fichero de `tests/`.
> SIGUIENTE PASO EXACTO: anadir la entrada `"/portal/modules/{slug}/{operation}"` a
> `api/portal-openapi.json` con el formato ya usado por `"/portal/budgets/{id}/decision"`.
> TAMANO: ~20 lineas de JSON, ~60 lineas de validacion replicando la de `staff_mobile` y
> ~70 de prueba. Dos endpoints implicados.
<!-- /auditoria-planes -->

## Objetivo

Publicar una experiencia móvil nativa de cartera energética para staff y de
consulta segura de suministros propios para clientes, sin reutilizar HTML web
ni exponer datos económicos o técnicos sensibles.

## Alcance acordado

- Staff: kanban/lista de cartera, detalle operativo y transiciones autorizadas.
- Portal: lista y detalle readonly de contratos vinculados al `client_id` del
  token.
- Fuera del primer lote: liquidaciones, catálogos, administración, edición por
  cliente, CUPS, IBAN, comisiones, documentos y solicitudes de renovación.

## Tareas

- [ ] Definir `portal_mobile` declarativo y su dispatcher autenticado por
  `PortalSession`; verificar que un módulo no puede ejecutar operaciones no
  declaradas.
- [ ] Añadir el adaptador portal de Energía con DTO reducido y pertenencia por
  `client_id`; verificar que un contrato ajeno devuelve 404.
- [ ] Añadir `energy_contracts_v1` al contrato staff y el adaptador de cartera;
  verificar alcance comercial/director/gerente y permisos por operación.
- [ ] Implementar las pantallas Flutter de staff y `Mis suministros` en portal;
  verificar vacío, carga, error y navegación a detalle.
- [ ] Actualizar OpenAPI, rutas, documentación de módulo y pruebas; ejecutar
  lint PHP, contratos focales, `dart format`, `flutter analyze` y smoke local.

## Decisión

Se extiende el framework con contratos declarativos en vez de añadir ramas de
Energía a `PortalResource`: otros módulos podrán publicar lectura portal bajo
la misma frontera. El DTO portal se construye en el adaptador del módulo y no
serializa la fila contractual ni `datos_json` completos.
