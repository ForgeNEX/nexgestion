# Fichador del core

## Resumen
- Nombre: `Fichador`
- Slug: `fichador`
- Version: `0.3.2`
- Instalado y activado desde el arranque; no se puede desinstalar desde Módulos.
- Descripcion: Control de fichajes integrado en el CRM para miembros autenticados.

## Estructura
```text
src/Fichador/
- actions/_schema.php
- actions/clock.php
- actions/close_day.php / actions/auto_close.php (cierres diarios)
- actions/create_absence.php
- actions/export_report.php (CSV empleado/admin, incluidos resúmenes mensuales)
- actions/correct_clock.php / actions/monthly_statement.php (corrección y tiempo parcial)
- actions/manage_kiosk.php / public/kiosco.php (PIN personal y URL pública)
- actions/manage_staff.php (horarios, empleados RRHH, turnos)
- actions/review_absence.php
- actions/save_settings.php
- api/staff_mobile.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- manifest.json
- views/admin.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `src/Fichador/manifest.json`, incorporado al catálogo core por `GestorModulos`.

### Vistas
- El icono `clock` del módulo abre su grupo propio en el sidebar. Sus accesos directos son `Fichar`, `Mis turnos`, `Reportes`, `Exportar` y `Administrar`; cada vista muestra solo su contenido.
- `fichador_panel` (`Fichar`) -> `views/panel.php` | orden 205 | permisos: [ver, fichar, gestionar]. `fichar` habilita los botones del canal CRM.
- `fichador_turnos` (`Mis turnos`) -> `views/panel.php` | orden 206 | permiso: [ver].
- `fichador_reportes` (`Reportes`) -> `views/panel.php` | orden 207 | permisos: [ver, solicitar]. `solicitar` habilita el alta de ausencia.
- `fichador_exportar` (`Exportar`) -> `views/panel.php` | orden 208 | permiso: [ver].
- `fichador_admin` (`Administrar`) -> `views/admin.php` | orden 209 | permiso: [gestionar].
- Tras actualizar un tenant existente, asignar expresamente `fichador_turnos.ver`, `fichador_reportes.ver`, `fichador_reportes.solicitar` y `fichador_exportar.ver` a los grupos que los necesiten. La sincronización del manifest crea las claves nuevas desactivadas para grupos ordinarios.

### Acciones
- `clock` | view: `fichador_panel` | file: `actions/clock.php` | permiso: `fichador_panel.fichar` | methods: [POST]
- `create_absence` (ruta anterior) y `create_absence_report` (vista Reportes) | file: `actions/create_absence.php` | permiso: `fichador_reportes.solicitar` | methods: [POST]
- `export_report` (ruta anterior) y `export_report_section` (vista Exportar) | file: `actions/export_report.php` | permiso: `fichador_exportar.ver` | methods: [GET, POST] — CSV propios de fichajes/resumen/turnos/ausencias/meses.
- `export_report_admin` | vista Administrar | permiso: `fichador_admin.gestionar` | methods: [GET, POST] — exportación con `scope=all`; la acción también verifica este permiso internamente.
- `correct_clock`, `manage_kiosk`, `monthly_review` | view: `fichador_admin` | permiso: `fichador_admin.gestionar` | methods: [POST]
- `monthly_ack` (ruta anterior) y `monthly_ack_report` (vista Reportes) | permiso: `fichador_reportes.ver` | methods: [POST]
- `save_settings` | view: `fichador_admin` | file: `actions/save_settings.php` | permiso: `fichador_admin.gestionar` | methods: [POST]
- `review_absence` | view: `fichador_admin` | file: `actions/review_absence.php` | permiso: `fichador_admin.gestionar` | methods: [POST]
- `manage_staff` | view: `fichador_admin` | file: `actions/manage_staff.php` | permiso: `fichador_admin.gestionar` | methods: [POST]
- `close_day` | view: `fichador_admin` | file: `actions/close_day.php` | permiso: `fichador_admin.gestionar` | methods: [POST]
- `auto_close` | view: `fichador_admin` | file: `actions/auto_close.php` | permiso: `fichador_admin.gestionar` | methods: [POST]

### Mounts
- Sin mounts declarados.

### Kiosco público
- `public_endpoints.kiosco` publica `public/kiosco.php` por el mismo dispatcher de alias usado por Agenda (GET/POST, sin iframe). Una vez activado el alias, cualquier tablet puede abrir la URL pública; no hay alta ni cookie de dispositivo. Cada trabajador se identifica con su código de empleado y PIN personal de ocho dígitos. El PIN se guarda con `password_hash`, bloquea 15 minutos tras cinco fallos y nunca aparece en el registro de fichajes.
- La configuración permite solo CRM (web y móvil), solo kiosco o ambos. Las descargas propias y la administración siguen disponibles con su permiso. Para desplegar el alias hay que sincronizar los `public_endpoints` del tenant conforme al contrato de módulos; el módulo no crea una ruta global manual.
- La tabla histórica `time_clock_kiosk_devices` se conserva por compatibilidad con instalaciones y migraciones previas, pero ya no se consulta ni se administra. Los fichajes nuevos desde la URL pública guardan `kiosk_device_id` nulo y mantienen `entry_source=kiosk` en la cadena de auditoría.

### Reportes
- La vista Reportes muestra seis meses de jornadas y ausencias propias mediante el CalHeatmap local, con enlaces para avanzar y retroceder por bloques de seis meses. Verde indica día trabajado, ámbar ausencia pendiente, rojo ausencia aprobada y morado ambos registros. Las ausencias rechazadas no aparecen en el mapa; el listado conserva su estado.

### Companion móvil
- Declara `staff_mobile` versión `1` con renderer nativo `time_clock_v1`.
- Adaptador: `api/staff_mobile.php`, cargado exclusivamente por el dispatcher staff del core.
- Operaciones expuestas al propio trabajador:
  - `GET dashboard`: estado actual, política de ubicación, jornada, historial y ausencias.
  - `POST clock`: entrada, salida e inicio/fin de pausa.
  - `POST absence_create`: solicitud de ausencia propia.
  - `GET report`: resúmenes diarios propios de los últimos 30 días.
  - `POST records`: consulta paginada de registros propios inmutables.
  - `POST incident_create`: comunicación auditada de incidencias propias.
- La API aplica los permisos declarados en manifiesto, el estado instalado/activo y el acceso del grupo antes de ejecutar el adaptador. No expone administración, cierres, horarios ni datos de terceros.
- La ubicación se solicita en el móvil solo si el tenant exige GPS o geovalla; el servidor vuelve a comprobar precisión, perímetro, secuencia y cadena de auditoría.

## SQL del Modulo
- `db/migrations/{mysql,sqlite}/20260924_000001_fichador_core.sql` crea el esquema inicial.
- `bin/migrate_core_and_modules.php` completa el esquema idempotente con `fichador_ensure_schema()`.
- Los SQL de instalación y desinstalación bajo `src/Fichador/db/` se conservan solo como referencia histórica; el core no ejecuta la desinstalación.

## Instalacion Operativa
1. Desplegar la versión del core y ejecutar el flujo habitual de migración y sincronización.
2. Ajustar accesos y permisos de grupo en Configuración > Módulos.
3. Entrar a Fichador desde su icono propio en el menú.

## Custodia legal e identidad
- Fichador es core y el gestor impide desinstalarlo. La promoción conserva el slug, las tablas `time_clock_*`, las rutas y los permisos históricos.
- La pestaña Integraciones muestra los equipos previstos. Ningún conector físico queda activado sin prueba de modelo y firmware; el registro web, móvil y kiosco continúa operativo.
- Antes del primer fichaje, RRHH debe validar nombre, apellidos, DNI/NIE español, correo y dirección física. El nombre, apellidos y documento quedan bloqueados; solo se admite el cambio auditado de NIE a DNI.
- Cada nuevo fichaje conserva una instantánea del nombre y documento legal. La versión 3 de la cadena hash protege también origen, identificador de tablet histórica si existe y autor de corrección; las versiones 1 y 2 históricas siguen verificables.
- Al purgar un tenant desde el Control Plane, se crea antes un archivo exclusivo de Fichador bajo `legal_archives/fichador/<tenant>/`, cifrado con AES-256-GCM y con manifiesto HMAC. La purga se bloquea si falta `CP_LEGAL_ARCHIVE_KEY` o falla el archivo.
- El cliente empleador es responsable del tratamiento y de la conservación/puesta a disposición legal; NEXGestion actúa como encargado y debe custodiar/entregar el paquete conforme al contrato de encargo.

## Validacion Tecnica Recomendada
```powershell
Get-Content src/Fichador/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem src/Fichador/views -File | % { php -l $_.FullName }
Get-ChildItem src/Fichador/actions -File | % { php -l $_.FullName }
```

## Panel del empleado
- Fichar entrada/salida/pausa con validación de secuencia, geolocalización, precisión y geocerca (server-side).
- «Mis horas» (hoy/semana/mes), «Mis próximos turnos (14 días)» y descargas CSV propias (fichajes, horas por día, turnos) — RD-ley 8/2019.
- Las jornadas nocturnas se asignan al día en que comienzan y se recortan correctamente al calcular hoy, semana y mes.
- La geolocalización está desactivada por defecto en instalaciones nuevas. Solo se conserva GPS cuando RRHH activa geolocalización o geocerca; el kiosco solo pide permiso de ubicación en esos casos. Los tenants ya configurados conservan su política anterior.

## Administración (pestañas)
- Resumen: checklist de primer uso, integridad hash y cinco gráficas declarativas mediante `CRMECharts` (Apache ECharts del core).
- Fichaje y Cumplimiento: configuración de jornada/geo/geocerca/autocierre + verificación de cadena hash.
- RRHH: plantillas de horario, empleados y turnos, con edición inline (botones «Editar» con prefill).
- Cierres: recálculo diario sin crear salidas ficticias, correcciones con autor y motivo, clasificación mensual revisada para tiempo parcial y exportación CSV.
- Incidencias: aprobación/rechazo de ausencias con motivo (`review_notes`).
- Auditoría: trazabilidad filtrable y paginada (`time_clock_audit_log`).

## Integridad operativa
- Los fichajes web y móvil comparten una única persistencia transaccional. La secuencia se vuelve a comprobar dentro de la transacción para impedir dobles entradas o salidas concurrentes.
- El cierre diario admite horarios continuos, partidos, nocturnos y hasta ocho tramos personalizados. Las pausas se configuran como retribuidas o no retribuidas. Las ausencias pueden abarcar días completos o intervalos por horas.
- El autocierre recalcula el resumen, marca `is_incomplete` y nunca inventa una salida. RRHH añade una corrección posterior como evento nuevo; el CSV conserva hora efectiva, hora de creación, origen, autor, motivo y hash.
- Para tiempo parcial, RRHH marca expresamente el contrato, cierra todas las jornadas del mes y revisa la distribución manual de minutos ordinarios y complementarios. La copia mensual queda disponible al trabajador y registra su confirmación de recepción. Si cambian los cierres, la copia aparece como pendiente de nueva revisión. El exceso sobre plan no se etiqueta automáticamente como hora extraordinaria.
- Las reglas de convenio, pausas, descansos, horas complementarias pactadas y jornadas especiales requieren revisión de RRHH/asesoría antes de activar cada plantilla. El sistema aporta registros y totales; no certifica por sí solo la conformidad laboral de un convenio concreto.
- La cadena hash se recorre por identificador. Una instalación antigua se rellena automáticamente solo si toda la cadena está vacía; una cadena parcialmente informada se conserva y exige revisión manual para no reescribir evidencia.
- Las exportaciones neutralizan valores de texto que una hoja de cálculo podría interpretar como fórmulas.
- La desinstalación sigue siendo no destructiva: no se eliminan fichajes, resúmenes, identidades, incidencias ni auditorías.

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.
