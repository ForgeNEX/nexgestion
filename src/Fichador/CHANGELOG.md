# Changelog — Fichador

## 2026-09-23 · v0.3.2

- El kiosco funciona desde su URL pública sin enrolar tablets ni usar cookies de dispositivo. Conserva el interruptor CRM/kiosco y la identificación individual por código de empleado y PIN con bloqueo de intentos. Los registros históricos de dispositivos no se eliminan.
- Reportes incorpora un mapa de calor de seis meses con navegación temporal y estados de jornada trabajada, ausencia pendiente/aprobada y coincidencia de ambas.

## 2026-09-23 · v0.3.1

- El sidebar presenta un grupo Fichador con accesos separados a Fichar, Mis turnos, Reportes, Exportar y Administrar. Las vistas y acciones web de turnos, reportes y exportación tienen permisos independientes; se mantienen los identificadores de las rutas anteriores con la nueva autorización de su sección.
- Los formularios web de ausencia y copia mensual viven en Reportes, las descargas propias en Exportar y la descarga global en Administrar. El panel renderiza únicamente la sección solicitada.

## 2026-07-31

- Fichajes web y móvil: persistencia transaccional compartida, bloqueo de concurrencia y segunda validación de la máquina de estados para impedir fichajes duplicados bajo peticiones simultáneas.
- Cierres diarios: corregidos horarios partidos, jornadas nocturnas, pausas planificadas, ausencias aprobadas, segmentos abiertos y cálculo de minutos nocturnos/extra.
- Autocierre: los eventos automáticos de fin de pausa y salida quedan registrados en la cadena hash y el job solo marca la ejecución como completada si todos los cierres terminan correctamente.
- Administración: ajustes, revisiones de ausencia, horarios, empleados y turnos son atómicos; se rechazan fechas/horas inválidas y referencias inexistentes.
- Exportación: corregida la ruta del CSV administrativo y neutralizadas celdas de texto potencialmente interpretables como fórmulas.
- Compatibilidad SQLite: corregidos los `upsert` de ajustes y permisos que podían provocar error 500 en instalación o configuración.
- Integridad: la auditoría hash ya no trunca silenciosamente el análisis y una cadena parcialmente informada no se sobrescribe de forma automática.
- Custodia legal: la desinstalación continúa sin borrar tablas ni registros del fichador.

## 2026-09-23

- Canales de fichaje CRM/kiosco configurables; kiosco público con tablet enrolada y revocable, PIN personal, bloqueo de intentos, origen protegido en cadena hash y controles de ubicación.
- El autocierre deja jornadas abiertas como incompletas sin fabricar salidas. RRHH puede añadir una corrección auditada y recalcular el día.
- Ausencias por horas, pausas retribuidas configurables y hasta ocho tramos en plantillas; se conserva el cálculo de jornadas partidas y nocturnas.
- Tiempo parcial explícito, clasificación mensual revisada de minutos ordinarios/complementarios, copia descargable y confirmación de recepción. Los resúmenes se invalidan cuando cambian los cierres.
- Exportación de entradas con evidencia de corrección y origen, ausencias con rango horario y resumen mensual. GPS desactivado por defecto en nuevas instalaciones y no almacenado si la política no lo exige.

## 2026-07-30

- RRHH: al seleccionar en «Usuario» a alguien que ya es empleado, el formulario recupera ahora su ficha completa (código postal, localidad, notas...); antes solo precargaba nombre, email y dirección y obligaba a reescribir CP y localidad.
- RRHH: corregida pérdida de datos al editar un empleado — «Fecha de baja» y «Notas internas» no viajaban al formulario de edición y se guardaban vacías (NULL) en cada edición.

## 2026-07-23

- Administración: las cinco gráficas del resumen migran de ApexCharts a `CRMECharts` (Apache ECharts) mediante `data-crm-chart="echarts"`; el módulo ya no inyecta ni sondea un vendor propio y conserva la carga diferida y el remonte seguro del core tras swaps HTMX.
- Custodia legal: la desinstalación ya no borra las tablas de fichaje; DNI/NIE, nombre y apellidos se validan y bloquean antes de fichar (salvo NIE→DNI auditado), y cada fichaje nuevo guarda su identidad legal instantánea dentro de la cadena hash v2.
- Cierre de tenant: el Control Plane genera antes de destruirlo un paquete de Fichador cifrado AES-256-GCM, con manifiesto HMAC y clave gestionada por host (`CP_LEGAL_ARCHIVE_KEY`); sin archivo verificable no hay purga.

## 2026-07-21 — v0.2.0

- Nueva acción `export_report` (GET/POST): CSV de fichajes, resumen diario y turnos; el empleado descarga siempre solo lo suyo y `scope=all` exige `fichador_admin.gestionar` (RD-ley 8/2019: registro a disposición y conservación 4 años).
- Panel empleado: tarjetas «Mis horas» (hoy/semana/mes), tabla «Mis próximos turnos (14 días)» y botones de descarga CSV propios.
- Geolocalización arreglada: pre-solicitud del permiso al cargar la vista (el diálogo del navegador aparece al entrar), detección de contexto no seguro (sin HTTPS/localhost el navegador nunca muestra el diálogo, ahora se avisa), listener delegado en `document` con captura (gana la carrera a HTMX: antes el POST podía salir sin coordenadas) y caché de posición de 60 s.
- KPI «Sin salida» ahora cuenta jornadas de días anteriores cuyo último evento no fue `out` (antes duplicaba «Trabajando ahora»).
- Admin reestructurado: «Plantillas de horario» y «Alta/edición de empleado» pasan de Cumplimiento a RRHH; formularios vuelven a su pestaña tras guardar (`&section=`).
- Edición inline: botones «Editar» en plantillas de horario y empleados RRHH con prefill del formulario; alta de empleado gana campo «Fecha de baja».
- Revisión de ausencias: un solo formulario por fila con campo «Motivo» (`review_notes`, antes la UI nunca lo enviaba) y botones Aprobar/Rechazar.
- Cierres: bloque «Exportar registro de jornada (todos)» con rango y tipo de datos.
- `_guard.php` degrada a modo preview cuando no existe el core en basePath (patrón email_studio); `require` de `db.php` del core condicionado a `is_file` en vistas y acciones.
- Eliminadas 3 capturas de pantalla PNG extraviadas en `actions/`.

## 2026-07-19

- Añadido contrato `staff_mobile` v1 para el companion Flutter.
- Incorporado adaptador móvil para fichaje, ausencias y reportes propios.
- La validación server-side conserva geolocalización, geovalla, secuencia y hash encadenado.
