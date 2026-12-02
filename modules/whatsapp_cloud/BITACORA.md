# whatsapp · BITÁCORA

## Relevo 2026-09-14 — Hermes no veía las conversaciones

- Hecho: arreglado el adaptador de la API (`helpers.php`: `u.nombre` → `u.name`, `:q` repetido) y los INSERT del webhook (`includes/helpers.php`: `:now` repetido). Detalle y prueba en `CHANGELOG.md`.
- Sin resolver: el 403 de `router.php?view=wa_contactos` en la consola del navegador. Ningún código del módulo devuelve 403 en esa vista y el usuario es administrador, así que lo decide el core antes de cargar la vista. Siguiente paso: leer el cuerpo de esa respuesta en DevTools → Network y comprobar en Gestión → Módulos que `whatsapp` está habilitado.
- Ojo: en una API key, el usuario asociado solo ve todas las conversaciones si está en `wa_agentes` como `admin` o con `ve_todas=1`; si no, ve solo las suyas y las sin asignar.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php whatsapp`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Estado (2026-09-08)

Versión 1.0.0 construida por dos sesiones en paralelo con reparto por ficheros:

- Sesión A: `manifest.json`, `db/`, `actions/_guard.php`, `includes/{helpers,whatsapp_api,ai_helper,export_helper}.php`, `views/inbox.php`, `actions/inbox_*` y `actions/ai_*`, `public/webhook.php`, `mounts/`, `hooks/`.
- Sesión B: `includes/ui_common.php`, `includes/dashboard_stats.php`, `views/{contactos,etiquetas,dashboard,configuracion}.php` con sus acciones, XLSX real en `export_helper.php`, `README.md`, `CHANGELOG.md`, `help/`.

## Cómo probar sin el core (harness fakeroot)

No hay `router.php` en `/workspace`. El harness vive en el scratchpad de la sesión B
(`…/scratchpad/fakeroot`): stubs de `db.php` (SQLite + tablas núcleo `users`, `clients`,
`prospects`, `tasks`, `events`, `core_notes`, `settings`), `helpers.php` (`s`, `app_env`,
`app_public_url`, `core_notify`…), `auth.php`, `src/Modulos/GestorModulos.php`,
`src/AI/AIEngine.php`, `views/partials/module_hero.php` y un `router.php` que despacha por el
par (vista, acción) como el core real, con `modules/whatsapp` enlazado a `/workspace/whatsapp`.

```bash
cd <scratchpad>/fakeroot && php -S 127.0.0.1:8089 -t . &
curl 'http://127.0.0.1:8089/router.php?view=wa_contactos'
curl -X POST 'http://127.0.0.1:8089/router.php?view=wa_etiquetas&action=etiqueta_save&ajax=1' -d 'nombre=Prueba&color=%2325D366'
```

`preview.db` se recrea al borrarlo (seed demo: 3 usuarios, 3 clientes, 1 prospecto, 6 contactos,
6 conversaciones, 17 mensajes). Si el scratchpad desaparece, el harness se reconstruye en
minutos siguiendo esta descripción.

## Auditoría final (8-sep-2026, ambas sesiones)

`php -l` limpio en todo el módulo; 0 pares (vista, acción) sin declarar; permisos y métodos de cada
`wa_action_bootstrap` coherentes con el manifest; sin `window.confirm`; las 5 vistas cargan sin
avisos; `inbox_sync` (4 modos), `inbox_send` sin conexión (estado `failed` con motivo), `ai_summary`,
`dashboard_data`, exportaciones y el webhook (handshake, deduplicación por id y estados) probados
en el harness. Bug corregido al final: `public/webhook.php` anulaba `$pdo` al inicio y no lo
recuperaba de `$GLOBALS` cuando el core ya había incluido `db.php`. También se cerró el hueco de la clasificación IA:
`wa_ai_clasificar_y_guardar()` se invoca desde el webhook en los 3 primeros mensajes entrantes
(si `ai_clasificacion_enabled=1`), además de la acción manual `ai_classify`.

## Siguiente paso exacto

1. Probar en el CRM real: instalación MySQL, registro del webhook en Meta y envío de prueba.
2. Fase 2: plantillas aprobadas para fuera de la ventana de 24 h y envío de adjuntos.
