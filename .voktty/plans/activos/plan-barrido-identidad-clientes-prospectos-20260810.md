# Barrido de identidad y experiencia de alta: Clientes y Prospectos

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Clientes cerrado; Prospectos NO,
> y hay una brecha de servidor que el plan no declara.
> Evidencia de lo hecho: `db/migrations/mysql/20260810_000142_add_core_identity_profile.sql`
> anade `document_type`, `nationality` e `iban` a `clients` y `prospects`, hace backfill
> desde los campos personalizados de Energia y BORRA esas definiciones; existe el par
> SQLite; `views/partials/clientes/lista.php:2043-2044` delega en
> `window.CoreIdentityProfile.apply(...)`, con motor en `assets/js/core-identity-profile.js`;
> la fase 5 esta probada en `tests/custom_field_identity_contract_test.php:78-89`.
> FALTA:
> - Fase 4, coincidiendo con su casilla: `views/prospectos.php:4431-4530` mantiene su propia
>   `identityDocumentOptionKind()` y `syncIdentityDocumentFields()`, invocadas en :4527,
>   :5376, :5397 y :5692. Cero referencias a `CoreIdentityProfile` en ese fichero.
> - BRECHA DE SERVIDOR NO DECLARADA EN EL PLAN: `actions/clients/create.php:83` aplica
>   `IdentityProfile::requiresNationality($document_type)`, pero `actions/prospectos/create.php`
>   y `update.php` NO lo hacen. La propia prueba lo consagra:
>   `tests/core_identity_profile_matrix_test.php:47-54` exige `requiresNationality` solo
>   para las dos acciones de clientes. Un NIE de prospecto puede guardarse sin nacionalidad.
> - `tests/core_identity_profile_ui_test.js` cubre solo el modal de Cliente (:74-75); no hay
>   ninguna asercion sobre el modal de Prospecto.
> SIGUIENTE PASO EXACTO: sustituir `syncIdentityDocumentFields()` en `views/prospectos.php:4440`
> por `window.CoreIdentityProfile.apply({...})` con los ids `prospect-type`,
> `prospect-document-type` y `prospect-nationality`, y exigir Nacionalidad para NIE en las
> dos acciones de Prospectos.
> TAMANO: 1 vista (~100 lineas JS a borrar, ~20 a escribir), 2 acciones PHP de 3 lineas cada
> una, 2 ficheros de prueba a ampliar. Tres campos implicados.
<!-- /auditoria-planes -->

Estado: en ejecución — 2026-08-10 · formularios comerciales nativos en Clientes/Prospectos, pendiente smoke de guardado y deduplicación del helper de Prospectos

## Objetivo

Conseguir que crear, editar y consultar Clientes y Prospectos compartan un
contrato coherente de identidad, sin estados imposibles ni diferencias
visuales/funcionales entre Persona, Autónomo y Empresa.

## Inventario inicial

| Superficie | Evidencia | Riesgo | Decisión |
| --- | --- | --- | --- |
| `views/partials/clientes/lista.php` | `client-type` controla wrappers y campos de identidad, pero `setSingleSelectValue()` sólo cambia el `<select>` nativo; no sincroniza de forma garantizada el CoreSelect montado. | Al crear/editar, la UI puede conservar Persona aunque el valor lógico sea Empresa. Razón social y opciones CIF quedan desfasadas. | Centralizar la sincronización nativo/CoreSelect y ejecutar la proyección de estado después de cada mount, reset, edición y cambio. Resuelto con catálogo/valor canónico en `CoreSelect`. |
| `views/partials/clientes/lista.php` | El filtro de documento se ejecuta en `syncIdentityDocumentFields()`, con clasificación por texto/valor y opciones dependientes del tipo. | Un documento incompatible puede quedar seleccionado o visible si el widget no recibe el estado actualizado. | Mantener una única fuente de verdad: Empresa sólo CIF; Persona/Autónomo DNI, NIE o Pasaporte; limpiar valores incompatibles. |
| `views/prospectos.php` | La identidad se estaba resolviendo mediante custom fields creados por Energia y el flujo seguía leyendo valores nativos después del mount de Virtual Select. | La presencia del módulo alteraba el contrato del core y el remount podía dejar Prospectos sin opciones o mezclar tipos de documento. | La identidad pasa a columnas core de Clientes/Prospectos; `CoreSelect` conserva catálogo/valor entre remounts y los custom fields sólo renderizan extensiones reales. |
| `modules/energia/db/migrations/*profile*` | Energia registraba `tipo_documento_identidad`, `nacionalidad` e `iban_cliente` como campos propios. | Clientes/Prospectos dependían de un módulo externo para identidad y el uninstall podía retirar datos necesarios. | Migración core `20260810_000142_add_core_identity_profile.sql` hace backfill y elimina esas definiciones; Energia conserva sólo `clasificacion_energia`. |
| Ambos modales | La clasificación de identidad está duplicada en las vistas y los cambios de tipo tienen rutas de actualización distintas. | Nuevos arreglos pueden corregir una superficie y romper la otra. | Reducir la divergencia y cubrir el mismo flujo en create/edit/view. |
| Ambos modales | La nacionalidad debe depender de NIE, y razón social de Empresa. | Campos visibles, obligatorios o enviados en estados inválidos. | Proyección determinista: Empresa muestra razón social/CIF; Persona y Autónomo muestran nombre personal; Nacionalidad sólo con NIE. |

## Contrato funcional de aceptación

- Persona: documento DNI, NIE o Pasaporte; nacionalidad sólo al elegir NIE.
- Autónomo: documento DNI, NIE o Pasaporte; nacionalidad sólo al elegir NIE.
- Empresa: documento CIF exclusivamente; muestra Razón social; oculta nombre,
  apellidos y nacimiento; no muestra Nacionalidad.
- Crear y editar conservan el tipo, documento, nacionalidad y razón social.
- Los CoreSelect visibles y sus `<select>` nativos mantienen el mismo valor.
- Prospectos ofrece los mismos controles de identidad que Clientes y persiste
  sus valores sin perderlos en la recarga.
- Las etiquetas de documento y placeholders reflejan la opción elegida.
- No quedan errores JavaScript en apertura, reset, edición ni cambio de tipo.

## Fases

1. [x] Inventario y reproducción controlada. Capturar contratos PHP/JS y cubrir
   estados Persona/Autónomo/Empresa y DNI/NIE/Pasaporte/CIF.
2. [x] Contrato de datos core. `document_type`, `nationality` e `iban` viven en
   `clients` y `prospects`; no se comparten ni se escriben como custom fields.
   La migración hace backfill de los campos históricos de Energia.
3. [x] Piloto nativo de Clientes. Tipo y documento conservan el `<select>` real,
   `CoreIdentityProfile` proyecta la matriz y el servidor exige Nacionalidad para NIE.
4. [ ] Paridad de Prospectos. Renderiza, lee, guarda y restaura los mismos
   controles sobre motor nativo; queda sustituir su proyección local por
   `CoreIdentityProfile` sin modificar el comportamiento aceptado.
5. [x] Consumidores de Energia. Alta rápida, búsqueda, precarga contractual y
   detalle leen las columnas core; el custom field de clasificación mantiene el
   ownership del módulo y queda cubierto por la limpieza genérica de uninstall.
6. [ ] Regresión y cierre. Tests de contrato, lint/sintaxis, diff, Graphify y
   smoke funcional autenticado del modal.

## Próximo paso exacto

Recargar sin caché y comprobar que Guardar emite la petición HTMX en Crear/Editar
Cliente y Prospecto, incluyendo un custom field CoreSelect obligatorio. Si queda
limpio, sustituir la proyección local de Prospectos por `CoreIdentityProfile`
antes de ampliar la migración al resto de selectores del CRM.
