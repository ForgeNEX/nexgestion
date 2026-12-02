# Bitácora — Fichador

## Estado actual (2026-09-23, v0.3.0)

Implementados canales CRM/kiosco, acceso público sin alta de tablet y PIN personal revocable, corrección auditada, cierre sin salidas ficticias, ausencias por horas, pausas retribuidas, tramos personalizados y copia mensual revisada para tiempo parcial. El panel y CSV propios permanecen disponibles cuando se desactiva el canal CRM. Nuevos fichajes usan cadena hash v3; no se reescriben fichajes históricos. Reportes muestra CalHeatmap de seis meses navegables.

Verificados SQLite, regresiones de jornada/kiosco/GPS, lint PHP, manifiesto del módulo y línea base UI. MySQL y HTTP autenticado del alias quedan por comprobar en tenant de pruebas; el validador global también falla por cambios ajenos en `crm_gestion_obras`.

Siguiente paso exacto: en un tenant MySQL de pruebas, instalar/actualizar Fichador, sincronizar el alias `fichador/kiosco`, abrirlo desde una tablet sin alta previa y probar las tres políticas de canal, el PIN, una corrección, el mapa de Reportes y la copia mensual de tiempo parcial.

## Estado actual (2026-07-31, v0.2.0)

Barrido completo verificado end-to-end en el preview (`php -S` + curl): clock in/out/pausas con máquina de estados, geo obligatoria/precisión/geocerca, ausencias (alta + revisión con motivo), ajustes, horarios/empleados/turnos con edición inline, cierre diario y autocierre, exportaciones CSV (propias y admin `scope=all`) y cadena hash consistente. El módulo está cableado en el router/db del preview (vistas y acciones derivadas del manifest, sidebar «Control horario», seed RRHH demo).

La geolocalización se pre-solicita al cargar el panel; si la página no está en contexto seguro (HTTPS o localhost) el navegador no muestra el diálogo de permiso jamás — el panel ahora lo detecta y lo avisa en el banner de estado.

El módulo publica el renderer móvil `time_clock_v1` mediante el dispatcher genérico `/staff/modules/{slug}/{operation}`. La app Flutter debe mostrarlo solo si `GET /staff/modules` entrega el descriptor.

Las gráficas del resumen administrativo usan ahora el contrato declarativo `CRMECharts` del core (Apache ECharts), sin ApexCharts ni carga manual de vendors.

La identidad laboral exigida para fichar queda en `time_clock_staff` y se replica como instantánea en cada fichaje nuevo. Las tablas se conservan al desinstalar; al eliminar un tenant, el Control Plane debe conservar el paquete cifrado de Fichador generado antes de su purga.

## Navegación y permisos web (v0.3.1)

El módulo declara cinco vistas directas en el sidebar bajo su icono de reloj: Fichar, Mis turnos, Reportes, Exportar y Administrar. `panel.php` sirve únicamente la sección pedida. Las acciones de ausencia, copia mensual y descarga propia se autorizan por los permisos de sus secciones; la descarga global usa el permiso de gestión. Tras actualizar un tenant instalado, el administrador debe conceder los permisos nuevos a cada grupo ordinario según su función. No se modifican las operaciones del companion móvil.

El barrido del 31 de julio endureció el módulo sin alterar esa custodia: fichajes concurrentes serializados, validación real de fechas/horas/geoposición, operaciones administrativas atómicas y exportaciones CSV seguras. El cierre diario quedó cubierto para jornada continua, partida, nocturna, ausencia aprobada y segmentos abiertos; los autocierres generan eventos auditables en vez de limitarse a modificar resúmenes.

La verificación aislada sobre SQLite cubrió panel, administración, exportación, validaciones negativas, cadena hash y dos peticiones de entrada concurrentes. Solo una entrada fue aceptada, la cadena terminó sin bifurcaciones y no se observaron respuestas 500. También pasan el lint PHP completo, la validación de manifiestos, la auditoría de rutas de almacenamiento y las pruebas de regresión del módulo.

## Siguiente comprobación recomendada

Con un tenant MySQL de pruebas, repetir la concurrencia de fichaje y un cierre nocturno completo antes de desplegar. Validar además alta de identidad DNI/NIE, bloqueo de modificación, eliminación del usuario y exportación posterior. Antes de habilitar purgas, configurar `CP_LEGAL_ARCHIVE_KEY` (base64 urlsafe de 32 bytes) y ensayar una purga controlada verificando el manifiesto del archivo.
