# Changelog · inventario


## Sin cambio de versión — 2026-09-25 · contrato UIX del escáner

- `views/escanear.php` consume primitivas CoreForm/CoreButton/CoreSelectable y CorePines Modal; sus eventos quedan bajo la raíz del fragmento y la cámara/listeners se liberan durante `htmx:beforeCleanupElement`.
- El permiso exacto `inventario_escanear.editar` controla movimientos, deshacer, guardado automático y alta rápida. `.ver` conserva lookup, cámara y lectura de stock. Los guards de servidor continúan como autoridad.
- Se corrige la declaración duplicada `const` que producía `SyntaxError` en `beep()` y se endurece el escape de datos interpolados en resultados dinámicos.
- Auditor focal: la vista pasa de 62 detecciones estrictas a cero; el módulo queda en 163 hallazgos UIX agregados (deuda de otras superficies), sin rebaseline.
- Sin cambios de manifest, actions, rutas, métodos, nombres de campos/payloads, respuestas ni semántica HTMX. Regresión en `tests/inventario_escanear_contract_test.php`.



## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 49 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **72** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 46 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **76** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/resumen.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.
