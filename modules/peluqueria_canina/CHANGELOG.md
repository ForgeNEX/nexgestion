# Changelog · peluqueria_canina

## Sin cambio de versión — 2026-09-22 · UI staff normalizada

- Formularios, acciones e insignias de las cuatro vistas staff, la
  configuración y el panel de cliente migran a las primitivas del core.
- El módulo pasa de 57 a 0 desvíos en el auditor de UI, sin regrabar su línea
  base.
- La convergencia de instalaciones heredadas pasa a
  `db/migrations/*/20260922_000001_add_public_tokens_and_indexes.sql`; ninguna
  acción ejecuta DDL ni conserva shims visuales.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 7 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **35** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel:** quedan **39** controles con piel a mano sin correspondencia mecánica con las cadenas migradas; deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `tmp/ (capturas de pantalla)` movida a `modules/_legacy_storage/peluqueria_canina/` (reversible). El código ya escribía por `app_module_upload_dir('peluqueria_canina', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.
