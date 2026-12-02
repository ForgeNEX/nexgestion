# BITACORA · blog


## Relevo 2026-09-13 — verificación contra MySQL real

- Hecho: install idempotente y barrido de vistas/acciones contra MariaDB 10.11 real sin errores SQL; corregido `fputcsv` sin `escape`.
- Límite: acciones probadas con payload mínimo (validaciones y lecturas), no formularios completos.
- Siguiente paso exacto: comprobar a ojo en el CRM real (sigue pendiente del relevo del 11-sep).

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php blog`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

Estado actual (2026-07-17):

- v1.0.0 construida y verificada end-to-end en el harness de preview
  (`php -S` + router.php): las 7 vistas renderizan; acciones de blog/post/
  taxonomía/estado/duplicado/export probadas por HTTP; API pública probada
  (like idempotente, unlike, view, share); embed.js validado con node.
- Extracción de tema probada contra una web real (Tailwind, modo oscuro):
  paleta, fondo, superficie derivada y fuentes títulos/cuerpo correctas.
- Las acciones IA recorren todo el pipeline y devuelven error legible si la
  cuenta DeepSeek no tiene saldo (estado actual del entorno).

## 🎯 Causa raíz del 500 en producción (crm_dehesa) — corregida 17-jul-2026

`router.php?view=blog_panel` devolvía 500 en el core real mientras el preview
daba 200. Causa: **las tablas `blog_*` no existían en la BD de producción**
(el core solo ejecuta `install_sql_mysql` al ACTIVAR el módulo; el módulo
estaba en disco y enrutado, pero su esquema nunca se creó) → la primera query
de `panel.php` lanzaba `PDOException 1146 Table 'crm_dehesa.blog_blogs'
doesn't exist` → fatal → página 500 del core. Reproducido en el harness
MySQL con una BD sin las tablas.

Fix (dos capas, en `includes/helpers.php`):
1. `bg_ensure_schema($pdo)` — detecta la ausencia y aplica el install SQL del
   propio módulo según el driver (idempotente, una vez por request). Llamado
   desde las 7 vistas y desde `actions/_guard.php`.
2. `bg_schema_notice()` — si no se puede instalar (usuario de BD sin
   `CREATE`), la UI muestra un aviso explicativo en lugar de un 500 opaco.
Verificado: BD vacía → la vista autoinstala las 7 tablas y renderiza;
usuario sin CREATE → aviso legible + error al log.

## Portabilidad SQLite→MySQL — corregida 17-jul-2026

Producción es MySQL y todo el módulo se había escrito contra el preview
SQLite. Añadidos helpers `bg_is_mysql`, `bg_sql_now`, `bg_sql_days_ago`,
`bg_sql_nocase`, `bg_sql_insert_ignore` y sustituidas TODAS las ocurrencias
de `datetime('now')`, `COLLATE NOCASE` e `INSERT OR IGNORE` (11 sitios en 9
ficheros). Ninguna de esas tres existe en MySQL: habrían dado 500 en cuanto
se guardara o duplicara algo. También `hx-boost="false"` en los 7
`target="_blank"` (si no, htmx inyecta el documento standalone en la SPA y
rompe con la re-declaración de scripts del core) y lectura de `blog_id`
tolerante a GET y POST en las acciones.

Verificado contra **MariaDB 10.11 real** (harness reconstruido, ver abajo):
`install.mysql.sql` carga limpio (7 tablas), las 7 vistas y las 18 acciones
pasan sin un solo error SQL, y regresión SQLite completa OK.

## Harness de pruebas (reconstruir si se pierde /tmp)

- **MariaDB sin root:** descargar los .deb de MariaDB 10.11 del archive de
  Ubuntu con `curl` + deps (`liburing2`, `libnuma1`), `dpkg-deb -x` a un
  prefix local, symlink de `my_print_defaults`, `mariadb-install-db` y
  `mariadbd --socket=… --port=3307`. Receta completa en la memoria del
  proyecto (`corecons-gestion-obras-progress`).
- **fakeroot (forma de producción):** dir con `db.php` (PDO MySQL),
  `helpers.php`/`auth.php` con las FIRMAS reales del core
  (`auth_get_current_user(PDO $pdo)`), `src/Modulos/GestorModulos.php`
  (namespace `App\Modulos`), `src/AI/AIEngine.php` y `modules/blog` como
  COPIA (no symlink: PHP resuelve symlinks y se pierde la detección por
  ruta). Runners: `test_views_mysql.php`, `test_actions_mysql.php`.
- **embed en DOM real:** `embed-dom-test.mjs` (jsdom + fetch al preview):
  portada, navegación por hash, like persistido, share y vuelta.

**Regla:** este módulo va a MySQL en producción. Antes de cerrar cualquier
trabajo futuro, pasar el barrido MySQL + fakeroot, no solo el preview SQLite,
y hacer grep de `datetime('now'|COLLATE NOCASE|INSERT OR IGNORE|strftime(`.

Pendiente / notas:

- El editor rico usa execCommand (deprecado pero universal); si el core
  incorpora CoreRichEditor en módulos, migrar.
- `blog_save` acepta permiso `crear` o `editar` (una acción cubre ambas).
- Si el snippet se sirve por CDN/caché, `blog/embed` lleva no-cache; revisar
  política del proxy en producción.
