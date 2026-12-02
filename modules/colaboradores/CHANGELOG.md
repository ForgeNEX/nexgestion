# Changelog · colaboradores

## Sin cambio de versión — 2026-09-25 · perfil UIX y lectura/escritura

- `views/perfil.php`: campos, selects, botones, badges, estado activo de
  pestañas y colores de estado adoptan primitivas/tonos del core. Los estados
  conservan el tono configurado a través de una traducción semántica, sin
  emitir clases de paleta guardadas por el módulo.
- La vista `.ver` conserva lectura, pero no publica controles de mutación;
  `.editar` controla campos, cargas y acciones según el permiso granular real.
  `col_section_settings.gestionar` controla el engranaje de configuración;
  ninguna capacidad se infiere de otra.
- Test nuevo `tests/colaboradores_perfil_contract_test.php`: renderiza las ocho
  pestañas con `.ver`, `.editar` y `col_section_settings.gestionar` y protege el
  target HTMX, acciones/campos, búsqueda GET y controles de escritura.
- Sin cambios en manifest, acciones, esquema, rutas ni payloads. La carga
  especializada de Medios queda pendiente de contrastar con CoreFilePond.



## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 63 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **43** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 57 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **77** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **5 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.
