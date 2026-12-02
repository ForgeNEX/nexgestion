# Changelog · Coaching

## Normalización UIX · Ficha, panel y mounts — 2026-09-25

- los seis modales de `views/engagement.php` usan CoreField/CoreButton y
  mantienen los hooks CorePines; el adjunto usa CoreFilePond sin cambiar el
  input, multipart, límite de 12 MB ni action;
- `views/panel.php` y los tres mounts adoptan insignias, icon tiles, progreso y
  acentos Theme V2; se elimina el helper de paleta local sin consumidores;
- `tools/coaching_engagement_uix_contract_test.js` protege payloads, mounts,
  permisos, HTMX y los contratos de panel/mounts;
- auditor focal: panel/ficha/mounts, campos, botones, insignias y paleta: 0
  desviaciones. Smoke visual autenticado pendiente.

## Normalización UIX · Panel

- `views/panel.php` adopta CoreField en los seis controles de alta y CoreButton
  en el CTA de cabecera, el enlace de apertura y las acciones del modal;
- se conservan los hooks CorePines, CoreSelect/CoreDatepicker, el payload,
  permisos y la semántica HTMX.

## 0.3.0 · Ejecución y evolución

- añadidos compromisos vinculados a objetivos y sesiones, con estado, prioridad,
  fecha, responsable y enlace opcional a una tarea real del CRM;
- las sesiones admiten resultado, asistencia, agenda, notas privadas, resumen
  compartible, decisiones, próximos pasos y valoración;
- el dashboard muestra pendientes, vencimientos y acciones bloqueadas;
- los check-ins comparan línea base y última respuesta usando el snapshot de
  versión del formulario;
- añadido el informe `coaching.evolucion` al catálogo común de Informes.

## 0.2.1 · Vista operativa de objetivos

- los accesos rápidos del panel desplazan la vista mediante botones internos,
  sin hashes que puedan caer en el portal del CRM;
- los objetivos se muestran en modo lectura al abrir el expediente;
- `Editar progreso` abre el modal CorePines con objetivo, indicador, fecha,
  progreso y estado precargados para guardar la actualización en el mismo
  expediente.

## 0.2.0 · Check-ins y bitácora

- añadidos check-ins sobre formularios publicados del core;
- añadidas notas externas y documentos asociados al expediente mediante las
  capacidades nativas del CRM;
- añadidos modales CorePines para crear check-ins, notas y documentos.

## 0.1.1 · Vistas y modales

- separado el resumen del flujo de alta: el dashboard ya no muestra el
  formulario completo y abre `Nuevo acompañamiento` en un modal CorePines;
- añadidos modales CorePines para crear objetivos y programar sesiones desde la
  ficha del acompañamiento;
- conservado el ajuste inline de progreso para revisiones repetitivas.

## 0.1.0 · MVP

- creado el módulo externo `coaching`;
- añadidos expedientes, objetivos, progreso y sesiones;
- incorporados dashboard, ficha de expediente y mounts de framework;
- añadida proyección de sesiones al calendario global;
- añadido recorrido de datos de ejemplo para inspección visual;
- limitado el alcance a coaching personal y empresarial no clínico.
