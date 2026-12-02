# CRM Perfiles - Cambios Ejecutados (2026-04-29, histórico)

> El constructor descrito aquí fue retirado. Para cualquier implementación actual, usar exclusivamente [DASHBOARD_GRIDSTACK_CONTRACT.md](DASHBOARD_GRIDSTACK_CONTRACT.md).

Este documento resume los cambios aplicados en perfiles de `Clientes` y `Prospectos` antes de continuar con nuevas iteraciones.

## 1) Core de layout editable por usuario

- Se consolidó el core de constructor de vistas con persistencia por usuario en `user_settings`.
- Claves activas:
  - `ui_layout_dashboard_v1`
  - `ui_layout_client_profile_v1`
  - `ui_layout_prospect_profile_v1`
- El editor reutilizable de esa fecha fue retirado y sustituido por el contrato GridStack actual.
- Se habilitó guardado seguro de claves `ui_layout_*` en:
  - `actions/usuarios/save_setting.php`

## 2) Perfil de Cliente: mejoras UX y constructor

- El botón de edición de layout pasó a modo minimalista junto a “Volver a clientes”.
- Se eliminó el bloque grande de “Constructor de vista” dentro del contenido.
- Se corrigió el comportamiento para que el orden guardado aplique correctamente a todos los bloques (incluyendo faltantes añadidos después).
- Ajustes UX en vista general:
  - reducción de CTA grandes repetitivos,
  - flujo de etiquetas/staff más directo,
  - notas con `media_id` oculto y selección vía picker.

Archivo principal:
- `views/clientes.php`

## 3) Perfil de Prospecto: integración de constructor + correcciones

- Se integró el editor de layout en cabecera del detalle (`modo=detalle`) con botón minimalista.
- Se corrigieron warnings por variables fuera de contexto al acceder a prospectos:
  - `$prospectProfileLayoutSaved`
  - `$detail_id`
  - `$list_context_suffix`
- Se eliminó una inserción incorrecta de bloque de layout que había quedado en otro modo de vista.

Archivo principal:
- `views/prospectos.php`

## 4) Etiquetas en Prospectos: nuevo flujo combobox/chips

- Reemplazo de checkboxes por selector unificado:
  - input con `datalist`,
  - chips seleccionados,
  - `label_ids[]` en inputs hidden para mantener contrato backend.
- Aplicado en:
  - formulario completo de prospecto,
  - modal rápido de prospecto.
- Se retiró la dependencia JS de `data-label-checkbox`.

Archivo principal:
- `views/prospectos.php`

## 5) Mejora de teclado en etiquetas (Prospectos)

- `Enter`: selecciona coincidencia exacta sin enviar formulario.
- `Tab`: autoselecciona coincidencia exacta y continúa al siguiente campo.

Archivo principal:
- `views/prospectos.php`

## 6) Notas de Cliente: botón “Adjuntar archivo”

- Se corrigió la apertura del modal de medios en `modo=detalle` de clientes.
- Causa corregida: el detalle hacía `return` antes de incluir el parcial global del media picker.
- Solución: incluir el parcial en el detalle antes de retornar:
  - `views/partials/media_picker_modal.php`

Archivo principal:
- `views/clientes.php`

## 7) Estado actual de paridad Cliente vs Prospecto

- `Clientes` sigue siendo más completo en bloques de `vista_general`.
- `Prospectos` ya incluye base fuerte (`profile_base`, `ai_summary`, `tasks`, `campaigns`, `labels`, `notes`, `interactions`) pero aún no tiene paridad completa con todos los widgets/tabs de cliente.
- Próximo paso recomendado: fase de paridad de bloques clave antes de ampliar bloques avanzados de seguimiento.
