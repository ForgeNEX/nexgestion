# Mapa del futuro — qué queda

Fecha: 2026-09-08. Base: `HEAD` en `19e7cc3`, rama `feature/zulip-ticket-notifications`.

Este documento responde a una sola pregunta: **qué queda y en qué orden**. No sustituye a
`INDICE.md`, que dice qué documentos existen, ni a los planes, que dicen cómo se hace cada
cosa. Ordena lo pendiente por bloqueo, coste e impacto.

Sale de auditar los 37 planes de `activos/` contra el árbol el 2026-09-08, no contra sus
propias casillas. Tres se archivaron; quedan 34. Cada plan lleva su veredicto y su
siguiente paso exacto en un bloque `auditoria-planes` bajo su título.

Punto de partida medido sobre los 37: **1 cumplido**, **5 superados**, **21 cumplidos en
parte**, **6 vigentes** y **4 cumplidos en código a la espera sólo de un smoke**. Ningún
plan resultó abandonado sin rastro, pero hay tres cuya vigencia depende de una decisión y
están marcados en la §5.

---

## 0. Tres cosas que no son planes y van primero

1. **`docker/.env.tools` está versionado con secretos reales** — `SMTP_HOST`, `SMTP_USER`,
   `SMTP_PASS` y un `MODULE_STORE_SHARED_SECRET` de 64 caracteres, desde el commit
   `b2c4406`. Contradice literalmente el «hecho cuando» de
   `activos/plan-hardening-docker-operaciones.md`. `.gitignore` no ayuda: el fichero ya
   estaba trackeado. Sacarlo del índice **no basta**; el secreto está en el historial y la
   rotación es obligatoria. Afecta al canal Store↔tenants de todos los tenants.
2. **Cuatro guardas de UI existen y nadie las ejecuta** —
   `tests/ui_button_handwritten_guard_test.php`, `ui_badge_handwritten_guard_test.php`,
   `ui_selected_handwritten_guard_test.php` y `ui_tab_bar_single_origin_guard_test.php` no
   están en `composer.json`. Diez lotes de unificación recién hechos quedan sin trinquete.
   Un trinquete que nadie ejecuta no es un trinquete. Coste: cuatro líneas.
3. **Nueve volcados de memoria en la raíz del repositorio** — `core.333486` y siguientes,
   creados el 2026-09-08 a las 21:21 (~3 GB aparentes, 681 MB en disco). No los he borrado.
   Indican un proceso PHP que está reventando; merece diagnóstico, no sólo limpieza.

---

## 1. Qué está bloqueado, y por qué

### Bloqueado por algo que no es código

| Plan | Bloqueo | Lo desbloquea |
| --- | --- | --- |
| `plan-escuela-natacion.md` | Aprobación de DPO/responsable y tres decisiones sin responder desde julio: sedes, credencial QR, política de ausencias | El usuario |
| `plan-universalizacion-tablas-corelist.md` | Siete decisiones de producto sobre pérdidas de capacidad | El usuario |
| `plan-web-publica-flask-control-plane.md` | Decidir si la iniciativa sigue viva; luego NPMplus/Cloudflare/DNS y Search Console | El usuario, y después operación |
| `plan-hardening-docker-operaciones.md` | Rotación real de SMTP y del secreto compartido | Operación, con ventana |
| `plan-control-plane-clientes-directos.md` | Host desplegado, OAuth Google verificado, claves Stripe live | Operación |
| `plan-reenfoque-partner-ecosistema.md` (PEC-170) | Dump o base de staging con datos legacy | Operación |
| `plan-app-lock-pin.md` | Toolchain Flutter, dispositivo y tenant vivo | Entorno |

### Bloqueado sólo por un smoke autenticado — el código está a cero

Estos cinco no necesitan que nadie programe nada. Necesitan una sesión, un navegador y una
tarde. Son los cierres más baratos que hay sobre la mesa:

- `plan-identidad-google-multitenant.md` — guardar Configuración › General con el registro
  Google desmarcado, verificar rechazo, activarlo y comprobar que sólo crea cuenta portal.
- `plan-natacion-uix-v2.md` — el smoke ya está redactado al final de
  `modules/escuela_natacion/BITACORA.md`.
- `plan-taller-listados-corelist-v2.md` — `TR-LIST-150`, seis listados en escritorio y tableta.
- `plan-experiencia-errores-empresarial.md` — `http_error_radar.php` contra staging más tres
  casos autenticados.
- `plan-mini-dashboard-core-cuatro-bloques.md` — `CRMUI-600`. Es el más caro de los cinco:
  14 superficies × 4 anchos × 2 temas = 112 comprobaciones.

Aviso con precedente: el smoke de `plan-energia-uix-v2.md` (`UIX-500B`) **no** es un
trámite. Los dos anteriores encontraron defectos reales —recorte de modales, `grid`
anulando `hidden`, secciones eléctricas y de gas visibles para todo suministro—. El
histórico dice que este destapa cosas.

---

## 2. Barato y de alto impacto — por aquí se empieza

Ordenado por relación entre lo que cuesta y lo que protege o arregla.

1. **Cablear las cuatro guardas de UI en `composer.json`.** Cuatro líneas. Protege diez
   lotes de trabajo recién terminado. Sin esto, la unificación se deshace sola.
2. **`git rm --cached docker/.env.tools` y rotar credenciales.** Pequeño en el repositorio,
   obligatorio por seguridad.
3. **Guard de `CP_SECRET_KEY` y pinear `requirements.txt`** (`docker/control_plane/app.py:1055`).
   Hoy el control plane arranca con `dev-secret-change-me` sin protestar y sus dependencias
   no tienen versión fija ni auditoría de CVE. ~1 día.
4. **Ampliar `guard:core-list:v2-pilots` a las siete superficies v2 no cubiertas.** Presupuestos,
   facturación, gastos, formularios ×2, conocimiento y pizarras están migradas pero sin
   guard estricto. Hacerlo **antes** de tocar Clientes y Prospectos, para que la migración
   pendiente no degrade lo ya cerrado.
5. **Cierre incondicional del importador CSV de Tareas** (`views/tareas.php:3064`). El modal
   se cierra con `hx-on::after-request` sin comprobar `event.detail.successful`: se cierra
   igual aunque la importación falle. Es un bug de datos visible, identificado hace un mes y
   nunca convertido en lote.
6. **Exigir Nacionalidad para NIE en Prospectos** (`actions/prospectos/create.php` y
   `update.php`). Clientes ya lo valida en servidor; Prospectos no. Tres líneas por acción,
   y la prueba actual consagra la brecha en lugar de cerrarla.
7. **Borrar el popover muerto** `views/partials/clientes/lista.php:47-93`. Son 47 líneas de
   código inerte al que además se le está dando mantenimiento.
8. **Primera prueba del catálogo de Informes.** `ReportCatalog` no aparece en ningún fichero
   de `tests/`: el Centro de Informes, con 5 proveedores core y 6 mounts de módulo, no tiene
   ni una regresión. ~80 líneas.
9. **Registrar la prueba de `taller_reparaciones` en `composer.json`.** Una línea; hoy la
   regresión focal depende de que alguien la recuerde.
10. **Documentar `/portal/modules/{slug}/{operation}` en `api/portal-openapi.json`.** La ruta
    existe y funciona; no está en el contrato. ~20 líneas.
11. **Tres filas en `matriz-adopcion-uix-framework.md`** (`buttons`, `selected-state`,
    `badges`) y corregir su exclusión caducada de badges.

---

## 3. Caro — hay que decidir si se hace

**Internacionalización.** El mayor pendiente del repositorio, y sigue exactamente a cero un
mes después: `src/I18n/` no existe, ningún módulo tiene catálogo, no hay `crm_t()`. Tamaño
honesto: **~39.400 líneas con texto español acentuado** (33.064 en `modules/`, 2.969 en
`views/`, 3.412 en `src/`+`actions/`+`api/`), **81 paquetes de módulo**, **388 ficheros con
`number_format()`**, **2.078 referencias direccionales en CSS** sólo para la fase RTL, y
cuatro aplicaciones satélite con toolchains distintos. Antes de dimensionar nada hay que
regenerar el inventario: sus cifras son de agosto y ya no reproducen (decía 76 módulos, hoy
81; decía 89 ficheros con `lang=` fijo, hoy el mismo barrido da 350).

**CoreList en Clientes y Prospectos (`CL-600`).** Los dos ficheros más grandes del core:
182 KB y 385 KB. Es la pieza que más cosas desbloquea (ver §4) y la más pesada.

**`plan-crm-first-onboarding-modulos-gratuitos.md`.** Cero de diez tareas, verificado por
ausencia. Estructural: contrato de perfil en ~15 manifiestos, onboarding externo de 3-4
pantallas, gate en `admin.php`, cambios en el provisioning del Control Plane, ~6 pruebas.

**Familia ERP.** Cuatro fases cerradas de doce; ocho pendientes. Lo cerrado está bien
cerrado y es verificable sin base de datos (43 tablas comprobadas contra el SQL de
instalación).

**Gramática de fila de las tablas (`plan-universalizacion-tablas-corelist.md`).** Quince
superficies. Su lote 1 es sólo documental y barato, pero abre siete decisiones de producto.

**Monolitos.** `RPR-20260809-010` sigue diferido y **ha empeorado**: `GestorModulos` pasó de
7.528 a 7.826 líneas, `views/prospectos.php` de 5.785 a 5.837, `views/tareas.php` de 5.189 a
5.244. Unas 20.900 líneas en cuatro ficheros, creciendo. El documento que lo coordina,
`revision/REFACTOR_MONOLITOS.md`, está a 2026-05-07 y cita un fichero que ya no existe.

**Dependencias con advisories.** `RPR-20260809-003`: `composer.lock` conserva exactamente
las mismas versiones un mes después. Ninguna se ha movido.

---

## 4. Qué depende de qué

```
CL-600  (Clientes y Prospectos a CoreList v2)
  ├── plan-frontera-hero-toolbar.md, lotes 5 y 6
  ├── plan-universalizacion-tablas-corelist.md, lote 5
  └── CL-500 ── BOOKING-LEAD-100 (vincular reserva con prospecto)

plan-corepines-pineui.md (4 vistas de módulo: energia ×3, taller ×1)
  └── apaga sola la piel heredada `core-pines-tabs` acotada en 03daa44

inventario-corepines-pineui.md (archivado)
  └── residuo Spotlight ── UIX-900 en plan-uix-universalizacion-core.md

UIX-1100 (registrar buttons / selected-state / badges)
  └── las tres filas que faltan en matriz-adopcion-uix-framework.md

plan-corepines-modernizacion-primitivas.md
  └── no depende de nada; su premisa (Tailwind v3) ya está caducada y hay que reescribirla
```

Nada más está encadenado. El resto del trabajo barato de §2 se puede hacer en cualquier
orden y en paralelo.

---

## 5. Decisiones que sólo puede tomar el usuario

1. **¿Sigue viva la web pública Flask?** El árbol que el plan manda inventariar,
   `docker/control_plane/nexgestion` (152 ficheros), fue borrado en `690e0a5` **un día
   después** de aprobarse el plan. O se reconstruye el inventario desde el historial, o el
   plan se retira.
2. **¿Se retira o se reescribe `plan-reparaciones-dirigidas-multimodelo.md`?** Su maquinaria
   apunta a modelos que ya no existen (`gpt-5.6-luna/terra/sol`, cero apariciones en
   `AGENTS.md`, `CLAUDE.md` ni continuidad) y su esquema `RPR-*` no se usa desde el
   2026-08-10. El *espíritu* sí sigue vivo en las entradas de septiembre.
3. **¿Se arranca i18n o se aparca explícitamente?** Llevar un mes a cero sin decirlo tiene
   coste: el inventario se degrada solo y hay que rehacerlo cada vez.
4. **Las siete decisiones de capacidad** de `plan-universalizacion-tablas-corelist.md`.
5. **Las tres decisiones de Escuela de Natación** —sedes, credencial QR, ausencias— y la
   aprobación de DPO, pendientes desde julio.
6. **¿`CoreThree` recibe un consumidor o se retira?** `assets/js/core-three.js` quedó huérfano
   al pasar el visor de taller a Canvas 2D: cero consumidores en todo el árbol.

---

## 6. Higiene de gobierno detectada de paso

- **Cinco esquemas de identificador conviven sin registro único**: `RPR-*`, `MNT-*`, `ERP-*`,
  `CRMUI-*`, `MD4-*`.
- **El ledger canónico no recibe hallazgos desde el 2026-08-10** pese a más de treinta
  commits. Todo el trabajo `CRMUI-*`/`MD4-*` se registra sólo en `BITACORA_SESION.md`, fuera
  de `registro-hallazgos-mantenimiento.md`.
- **Varios planes describen pantallas que ya no existen.** El caso claro es
  `plan-taller-ficha-orden-navegable.md`: promete ocho pestañas y un visor 3D a la derecha;
  hay seis pestañas y un blueprint 2D a la izquierda, y la divergencia está justificada en el
  CHANGELOG del módulo. El código va por delante del documento, no al revés.

---

## Sincronizacion de modulos en lecturas: medido 2026-09-09, NO se hace

El perfilado de la API de agentes dejo como mayor ahorro pendiente dejar de
ejecutar `GestorModulos::sincronizar()` en peticiones de lectura: **47 ms y 260
sentencias por instancia**. La hipotesis de trabajo era que faltaba sembrar
permisos en los caminos que crean grupos en crudo, y que con eso la puerta
quedaria demostrable.

**Esa hipotesis es falsa, y esta medido.** No se ha escrito codigo para ella y no
debe escribirse sin releer esto.

**La cifra real**: 9 sentencias `INSERT INTO groups` fuera de `tests/`, en 7
ficheros, 6 caminos logicos. Cero en `modules/`. Y los dos hechos que la tumban:

1. **Ningun camino no-UI crea un grupo personalizado.** Los cinco crean solo
   grupos stock -Administrador, Usuarios, Clientes- y los seis estan guardados
   por una comprobacion de existencia: solo insertan si el grupo stock no esta.
   El unico grupo que puede quedar sin sembrar es el que crea la UI, y la UI ya
   siembra.
2. **Forzar la siembra QUITARIA permisos.** Medido sobre `sqlite::memory:` con el
   bootstrap real: aplicar `copiarConfiguracionAccesoGrupo` -la siembra de
   `create.php`- al Administrador **retira 133 permisos concedidos y concede 0**,
   y sobre los grupos stock reales es rechazada por plantilla protegida. El
   codigo lo dice: `reconciliarGruposLegacyDesdeUsuarios()` excluye por nombre a
   administrador, usuarios y clientes, porque los stock se siembran por su
   plantilla dedicada, que necesita los manifiestos.

Y esos caminos no pueden pedirlos: `db.php`, `install.php` y
`bin/provision_tenant.php` **no referencian `GestorModulos` en ninguna linea**.
`db.php` no puede -depende de su `$pdo`, `$shouldBootstrapSchema` es cierto en
todo CLI, y `sincronizar()` escribe dispatchers en disco-.

**Lo que si es cierto y queda como siguiente paso**: hoy `sincronizar()` corre en
cada peticion y es lo unico que da a los grupos stock sus 157/24 filas tras un
bootstrap. Si se deja de correr por peticion, hay que llamarlo **una vez
explicitamente** al final de `install.php` y de `bin/provision_tenant.php` -ambos
tienen autoloader y corren una sola vez-, no meter siembra nueva en `db.php` ni
en la migracion SQL, que crea un grupo stock y no debe sembrar.

Eso es una linea por fichero y no toca logica de permisos. Es la condicion previa
para cerrar el ahorro de 47 ms, y es una decision del usuario porque cambia
cuando se materializan los permisos de un tenant nuevo.
