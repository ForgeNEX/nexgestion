# Grupo Huerta ERP (`huerta_erp`)

ERP operativo de **Instalaciones y Mantenimientos Huerta SLU** (Tarragona), empresa colaboradora de
operadoras que instala fibra óptica y abre una línea de reformas y averías. Sigue el organigrama del
cliente (`docs/referencias/organigrama_grupo_huerta.png`):

```
                          GRUPO HUERTA ERP  (portada: hue_flujo)
  FIBRA                        REFORMAS                         ADMINISTRACIÓN
  Teleco / Obremo  tec_ordenes Clientes      hue_clientes       RRHH      hue_rrhh, hue_trabajadores, hue_ausencias
  Técnicos         tec_tecnicos Obras        hue_proyectos      Nóminas   hue_nominas, hue_partes, hue_costes_mo
  Producción       tec_produccion Materiales hue_pedidos/tarifas PRL/EPI  hue_prl (+ EPI en tec_almacen)
  Conciliación     tec_conciliacion Averías  tec_reformas
            ↓ CONTABILIDAD (hue_contabilidad, hue_finanzas, hue_certificaciones, hue_facturas_proveedor)
            → FACTURACIÓN (la del CORE: no se duplica) → COBROS (hue_tesoreria) → RENTABILIDAD (tec_dashboard)
  Transversal: ALMACÉN Y VEHÍCULOS (tec_almacen, tec_equipos, tec_vehiculos) · CAMPO: app del técnico (tec_mi_jornada)
```

Versión 1.0.0 (25-sep-2026). Contrato de construcción: `BUILD_SPEC.md`.

## Qué resuelve (necesidades literales de la clienta)

| Necesidad | Dónde |
|---|---|
| A las 8:00, los ~15 técnicos en un mapa: dónde está cada uno, su zona y sus órdenes; ver cómo se cierran casi en tiempo real | `tec_control` (Leaflet + sondeo `control_datos` cada `refresco_segundos`) |
| Las operadoras asignan órdenes a cada técnico en su portal; la empresa guarda usuario/contraseña de cada técnico | `tec_tecnicos` › Credenciales (AES-256-GCM, «ver»/«copiar»/«abrir portal»), conector API por técnico (`api_por_tecnico`) |
| API de Teleco/Obremo (pedida) — plan B: volcar el Excel del correo | `includes/tec_conectores.php` (REST genérico configurable), `public/webhook.php`, `public/cron.php`; importador `ordenes_importar` (formato `plantillas/planificacion_ordenes.csv`) |
| Órdenes por comercializadora (Pepephone, Yoigo, Marblanca…) | `tec_comercializadoras` + detección por prefijo del ID (PP…, ATC-…, WD_…) |
| Productividad a mes vencido en Excel + hoja física | `tec_produccion` (hoja «PRODUCCION ORANGE» digital, importable/exportable) y `tec_conciliacion` (liquidación MasOrange vs lo registrado) |
| App del técnico: producción con solo **ID + tipo**, y **traspasar equipos entre compañeros** | `tec_mi_jornada` (móvil) |
| Cada furgoneta es un subalmacén; cada equipo localizado siempre | `tec_almacen`, `tec_equipos` (`includes/tec_almacen.php`: máquina de estados + movimientos) |
| Reformas/averías con Teleco y Endesa asignadas por operadora | `tec_reformas` (SLA, cita, visitas, partidas, fotos, firma, presupuesto, certificación mensual) |
| Obras de reforma, partidas, materiales, costes y margen | fork adaptado de `crm_gestion_obras` (`hue_*`) |
| RRHH, nóminas, PRL/EPI | `hue_rrhh`, `hue_nominas`, `hue_trabajadores`, `hue_prl`, `hue_ausencias`, `hue_partes`, `hue_costes_mo` |
| Vehículos + combustible + fichador con geolocalización | `tec_vehiculos` (patrón `transfers`: bloqueos con solapes, asignaciones, FullCalendar) conectado al **fichador del core** |
| Rentabilidad por cliente, técnico, actividad, obra y mes | `tec_dashboard` (+ `hue_contabilidad` cuenta de resultados de gestión) |

## Vistas (45)

Menú (sidebar propio agrupado por el organigrama, `mounts/sidebar_link.php`): `hue_flujo` · FIBRA
`tec_control`, `tec_ordenes`, `tec_produccion`, `tec_conciliacion`, `tec_tecnicos`, `tec_horarios` ·
REFORMAS `hue_clientes`, `hue_presupuestos`, `hue_proyectos`, `tec_reformas`, `hue_proveedores`,
`hue_tarifas`, `hue_pedidos` · ADMINISTRACIÓN `hue_rrhh`, `hue_trabajadores`, `hue_nominas`,
`hue_partes`, `hue_costes_mo`, `hue_ausencias`, `hue_prl` · ALMACÉN Y VEHÍCULOS `tec_almacen`,
`tec_equipos`, `tec_vehiculos` · CONTABILIDAD `hue_contabilidad`, `hue_finanzas`,
`hue_certificaciones`, `hue_facturas_proveedor` · COBROS `hue_tesoreria` · RENTABILIDAD
`tec_dashboard` · CAMPO `tec_mi_jornada` · AJUSTES `tec_ajustes`, `hue_config`.
Fichas internas (`menu:false`): `hue_cliente_detalle`, `hue_presupuesto_form`, `hue_presupuesto_detalle`,
`hue_banco_precios`, `hue_proyecto_form`, `hue_proyecto_detalle`, `hue_trabajador_detalle`,
`hue_proveedor_detalle`, `hue_comparador`, `hue_pedido_detalle`, `hue_catalogo`, `hue_plantillas`.
Las fichas de técnico (`tec_tecnicos&id=N`) y de avería (`tec_reformas&id=N`) viven en su vista.

Permisos especiales: `tec_tecnicos.credenciales` (ver contraseñas de portales), `tec_produccion.validar`,
`tec_reformas.certificar`. **Grupo «Técnicos»**: darle solo `tec_mi_jornada.ver` (y el fichador del core).
Cada técnico debe tener su usuario del CRM enlazado en su ficha (`tec_tecnicos.user_id`).

## Acciones

256 pares (vista, acción) en `manifest.json`; guard `actions/_guard.php` (`tec_action_bootstrap`) para
acciones `tec_*`/nuevas y `actions/_guard_obras.php` (`huerta_erp_action_bootstrap`) para el fork.
Todas devuelven array (JSON con `&ajax=1`); exportaciones XLSX reales (`hue_export_emit`).

## Endpoints públicos

| Alias | Fichero | Autenticación |
|---|---|---|
| `huerta/webhook` | `public/webhook.php` (POST JSON: `orden`, `ordenes[]`) | `?token=`/`X-Huerta-Token` = `tec_ajustes.webhook_token`, o firma HMAC-SHA256 `X-Huerta-Signature` (secreto de la operadora o el token) |
| `huerta/cron` | `public/cron.php` | `?token=` = `tec_ajustes.cron_token`; sincroniza operadoras con conector `api_rest` vencidas y vuelca posiciones del fichador |
| `huerta/portal` | `public/portal.php` | email + código por cliente (HMAC de `hue_portal_secret`) — portal de obras/presupuestos/pagos |
| `huerta/status` | `public/status.php` | estado del módulo (sin datos personales) |

URLs y tokens en Ajustes técnicos › Integraciones (con ejemplo de crontab y payload).

## Integraciones con el core

- **Fichador del core** (solo lectura, `includes/tec_fichador.php`, `includes/hue_fichador.php`): estado de hoy,
  hora de entrada y posición del fichaje (columnas geo autodetectadas), minutos trabajados/extra
  (`time_clock_daily_summary`), ausencias; enlace por `user_id`. El módulo **no ficha** ni escribe en `time_clock_*`.
- **Facturación del core**: enlaces «Emitir en facturación del core»; la vista se configura en
  Configuración › Parámetros (`core_facturacion_vista`, por defecto `invoices` — confirmar el id real).
  Certificaciones y averías certificadas se marcan como facturadas con el nº de factura del core.
- `calendar.providers`: bloqueos/vencimientos de vehículos y citas de averías. `dashboard.widgets`:
  «Técnicos · Hoy» y cobros pendientes. `client.profile.panels`: obras y presupuestos del cliente.
- `core_notify` para traspasos entre técnicos, asignaciones y citas.
- Cliente/prospecto: las obras, presupuestos y cobros del fork enlazan `client_id` de `clients`; las órdenes
  de operadora guardan el cliente final como texto (no son clientes del CRM).

## Datos

~80 tablas `tec_*`/`hue_*`. `db/install.*.sql` se GENERA con `python3 tools/gen_sql.py` (tablas `tec_*`
definidas en el generador + `db/parts/*.sql`: obras (fork), admin (RRHH/nóminas), contabilidad, demo).
Siembra: operadoras Teleco/Obremo/Endesa, 15 comercializadoras, baremo MOI de la liquidación MasOrange
(precios y puntos a 0: los fija la empresa en Ajustes › Baremo) + baremo de reformas, almacén principal.

Credenciales cifradas con AES-256-GCM; clave = variable de entorno `TEC_SECRET_KEY` si existe (recomendado),
si no, una clave aleatoria guardada en `tec_ajustes.clave_cifrado`.

Subidas fuera del paquete con `app_module_upload_dir('huerta_erp', área)`: `reformas` (fotos/firmas/partes),
`tickets` (combustible), `rrhh` (documentos y nóminas PDF), `obras`.

## Plantillas y referencias del cliente

`plantillas/liquidacion_masorange_2026_08.csv` (Excel mensual de la operadora, transcrito),
`plantillas/hoja_produccion_orange.csv` (hoja física), `plantillas/planificacion_ordenes.csv` (volcado de
órdenes, con datos ficticios). Imágenes originales en `docs/referencias/`.

## Instalación

1. Gestión → Módulos → «Grupo Huerta ERP» → Instalar.
2. Permisos por grupo (Oficina/Gerencia: todo; Técnicos: `tec_mi_jornada.ver`).
3. Ajustes técnicos: operadoras (y su API cuando la den), baremo con precios y puntos, zonas, técnicos con su
   usuario del CRM; Configuración › Parámetros: vista de facturación del core.
4. Opcional: Ajustes técnicos › Demostración → cargar datos de demostración (se borran con un clic).

## Adopción UIX

- Botones, campos, insignias y pestañas: `adopted` (primitivas `ui_*` del core vía `tec_btn/tec_field/tec_badge`
  y `hue_btn/hue_kpis/...`).
- Mapa (Leaflet vía `CRMAssetLoader.load('geo')`), calendario (FullCalendar), tablero de averías,
  rejilla de la hoja física, firma en canvas: `exception` (motores especializados).
- Gráficas: `CRMECharts` (`data-crm-chart`).
- Superficies de dominio (`.tec-*`, tarjetas estilo portal): `compatible`.

## Alineación con el contrato del core

Ids de vista y permisos sin dígitos; `permissions` no vacíos; `public_endpoints[].file` con `public/`;
hooks devuelven callable; bootstrap público `dirname(__DIR__, 3)/db.php`; guards con `compartido()`;
navegación con `hx-target="#main-content"` (auditado sobre 500 URLs renderizadas); placeholders PDO únicos
(auditado); verificado en SQLite y MariaDB 10.11 estricto (install ×2, 45 vistas, 256 acciones, 700 URLs).

## Origen del código

- `tec_*`: nuevo (fibra, técnicos, almacén, vehículos —patrón `transfers`—, rentabilidad, app).
- `hue_*` de reformas/compras/RRHH/finanzas: fork de `crm_gestion_obras` 1.0.0 renombrado
  (`go_→hue_`, `obras_→hue_`), podado (sin comercial, postventa, IA, facturas ni fichajes propios) y adaptado.
  Documentación original en `docs/OBRAS_BUILD_SPEC.md` y `docs/OBRAS_PATTERNS.md`.
- `hue_rrhh`, `hue_nominas`: portado de `recursos_humanos` sobre `hue_trabajadores`.
