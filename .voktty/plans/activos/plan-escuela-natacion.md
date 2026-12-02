# Escuela de Natación: consolidación operativa

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. ~5 pasos cumplidos, 2 parciales y
> 2 bloqueados por decision humana.
> El modulo SUPERO ampliamente el "Estado comprobado" del plan: `manifest.json` va por v1.0.0
> con 11 vistas y 39 acciones, frente a la "maqueta" que el documento describe. Existen las
> cinco migraciones emparejadas `mysql`/`sqlite`, `hooks/lifecycle_collect.php`,
> `public/kiosco.php`, `views/sesion.php` y `views/agenda.php`. El paso 2 esta cumplido:
> `'/mod/'` tiene 0 apariciones en el modulo.
> INCUMPLIMIENTOS CONCRETOS:
> - Paso 3: el plan pide retirar o redefinir `crm_client_id`.
>   `modules/escuela_natacion/db/install.sqlite.sql:4` SIGUE declarandolo junto a
>   `payer_client_id` (:3).
> - Paso 6: el plan exige proyectar en `calendar.providers`. `calendar.providers` tiene
>   0 apariciones en el modulo; `manifest.json` trae `provides: []`.
> - LIMITE DEL PLAN VIOLADO: decia que `core_calendar_events.description` quedaba "solo como
>   compatibilidad temporal". Sigue siendo la fuente de verdad de metadatos: los marcadores
>   `[[SWIM_MODULE:...]]`, `[[SWIM_ALLOWED:...]]` y `[[SWIM_CAPACITY:4]]` viven dentro de ese
>   campo de texto y los leen `actions/delete_pool_block.php:13` y
>   `actions/update_pool_block_meta.php:17`.
> - Higiene: `manifest.json` no declara `permissions` pese a que el paso 9 lo exige, y
>   `views/cribado_backup.php` es un fichero fisico NO declarado en el manifiesto.
> BLOQUEADO POR DECISION HUMANA, no por codigo: los pasos 1 y 8 requieren aprobacion de
> responsable y DPO, y las tres decisiones de usuario -sedes, credencial QR y politica de
> ausencias- siguen sin respuesta desde julio.
> SIGUIENTE PASO EXACTO: abrir un lote unico que retire `crm_client_id` del esquema con
> migracion emparejada MySQL/SQLite, y declarar `permissions` en el manifiesto.
<!-- /auditoria-planes -->

## Objetivo

Convertir `escuela_natacion` de maqueta en un módulo operativo que gestione alumnado, grupos, profesorado, asistencia y avisos, usando el CRM como fuente de clientes pagadores, usuarios/profesores, calendario, notificaciones y cron.

## Decisiones confirmadas

- El alumno es una entidad propia del módulo; el `client` del CRM es el padre, tutor o entidad pagadora.
- El profesor es un `user` del CRM. El módulo solo conserva sus atributos académicos y disponibilidad.
- La agenda académica se proyecta en el calendario del CRM; no se crea un calendario paralelo ni tareas ficticias.
- Los recordatorios y alertas de staff usan `core_notify` / automatización modular; los vencimientos se procesan desde `bin/cron_entry.php` mediante `module.lifecycle.collect`.
- El QR de carnet identifica al alumno solo para registrar asistencia; no es un control de acceso físico ni una prueba de identidad. La pantalla táctil será una superficie pública mínima con token opaco, reglas de ventana horaria e idempotencia; `CoreQr` solo genera el QR, no sustituye el control de acceso.
- El tutor legal/pagador es la relación CRM autorizada. Para alumnado menor de 14 años, los consentimientos opcionales se recaban y prueban desde el titular de la patria potestad o tutela; para mayores de 14, se conserva igualmente la relación de tutela cuando la actividad o la ley lo requiera.
- No se activará comunicación automática a familias, imágenes, biometría, geolocalización ni tratamiento de salud hasta que exista base jurídica, información de privacidad y revisión específica del responsable/DPO.

## Estado comprobado

- Existe un CRUD inicial de alumnos, bloques basados en `core_calendar_events`, asignación de plazas y una asistencia diaria sin relación con una sesión concreta.
- La maqueta cliente en `.voktty/archive/2026-09-pre-oss/page.tsx` aporta el referente visual y funcional: tablero semanal por profesor, filtro por categoría, disponibilidad, plazas, arrastre y detalle del alumno.
- No existen aún grupos/periodos/sesiones recurrentes, disponibilidad persistente, credenciales QR, pantalla de fichaje, automatización de faltas, `CHANGELOG.md` ni `BITACORA.md` locales.
- El cron ya invoca hooks `module.lifecycle.collect`; los hooks pueden materializar de forma idempotente la falta una vez superada la tolerancia y emitir el aviso correspondiente.
- Entrega 0.3.0: existe una primera vista operativa de grupos, matrícula, sesiones y asistencia por sesión. La matrícula de menores exige una tutela comprobada por personal autorizado; las sesiones se validan contra la regla semanal y contra la agenda del profesor antes de proyectarse al calendario.
- Entrega 0.3.1: el cron del core invoca un hook que materializa faltas de sesión tras `inicio + tolerancia`; las inserciones son idempotentes y el aviso queda limitado al profesor dentro del CRM.
- Entrega 0.4.0: la agenda semanal usa FullCalendar sobre sesiones materializadas y conserva una proyección operativa sin datos identificativos del menor en las tarjetas.
- Entrega 0.5.0: la disponibilidad docente es persistente y las nuevas sesiones requieren una franja vigente que cubra completamente el horario solicitado.
- Entrega 0.5.1: la disponibilidad se lista con Tabulator y se retira por desactivación, preservando el historial y evitando dejar sesiones futuras sin cobertura.
- Entrega 0.6.0: Agenda permite crear y reasignar sesiones futuras mediante actions declaradas. La asignación docente se guarda por sesión y conserva el profesor base del grupo.
- Entrega 0.7.0: el pase de lista obtiene alumnado esperado desde matrículas activas y registra asistencia por sesión sin usar la asignación legacy de bloques.

## Protección reforzada de menores

- **Minimización:** identidad, fecha de nacimiento para grupo de edad, contacto del tutor, matrícula, asistencia y solo los datos estrictamente necesarios para prestar la actividad. No habrá fotos, vídeo, biometría, localización ni perfilado por defecto.
- **Datos de salud/necesidades:** sustituir `special_need` libre por una ficha de seguridad separada y estructurada, con acceso de necesidad de conocer, finalidad concreta, revisión/caducidad y trazabilidad. No se guardará diagnóstico ni informe clínico salvo necesidad acreditada, base jurídica válida y validación previa del responsable/DPO.
- **Tutela y consentimientos:** registrar la relación y verificación del progenitor/tutor, la base jurídica, el texto/versionado, fecha, canal y retirada. Separar matrícula/seguridad, comunicaciones, imagen y cualquier finalidad opcional: nunca condicionar el servicio a consentimientos no necesarios.
- **Permisos y auditoría:** perfiles mínimos de coordinación, profesor y recepción; el profesor ve solo su alumnado y alertas de seguridad pertinentes, nunca datos económicos ni consentimiento completo. Las consultas sensibles, cambios de tutela, asistencia manual, exportaciones, revocaciones y accesos fallidos quedan auditados sin registrar secretos QR.
- **Retención y derechos:** configurar plazos por tipo de dato, bloqueo/anonimización al finalizar la relación cuando proceda, exportación y gestión de derechos a través del tutor legitimado. El módulo debe integrar su propia relación con el flujo core de borrado/anonimización, no dejar datos huérfanos.
- **Kiosco:** pantalla sin nombre, foto, grupo, historial ni mensajes de error reveladores; respuesta genérica y borrado inmediato de memoria de pantalla. QR opaco almacenado solo como hash, revocable y regenerable; HTTPS, limitación de tasa, registro de fraude, ventana de clase y una asistencia por sesión. Para evitar suplantaciones el modo inicial será supervisado por personal; un control de acceso no supervisado requerirá segundo factor/hardware y evaluación de riesgos independiente.
- **Gobierno:** antes de producción, realizar análisis de riesgos y determinar si procede una EIPD, validar la información de privacidad, contratos con encargados y procedimiento de brechas con el responsable del tratamiento/DPO. Estas medidas técnicas no sustituyen esa revisión jurídica.

## Plan

- [ ] 1. Cerrar las decisiones de producto, protección y gobierno: periodicidad, definición de clase, recuperación, roles autorizados, plazos de conservación, base jurídica de cada finalidad, destinatario/canal de cada aviso y política de QR/kiosco. → Verificar: matriz de tratamientos y permisos aprobada por responsable/DPO y trasladada al README del módulo al implementar.
- [ ] 2. Auditar y estabilizar la base existente: contrastar manifest, SQL, acciones y vistas con el contrato modular; sustituir los endpoints legacy `/mod/...`, SQL específico de MySQL y accesos directos no documentados. → Verificar: manifest válido, todas las acciones protegidas y prueba SQLite/MySQL sin rutas legacy.
- [ ] 3. Migrar el modelo académico y de protección, preservando datos existentes: periodo/temporada, piscina o recurso, grupo, regla semanal, sesión materializada, matrícula, disponibilidad docente, tutelas verificadas y consentimientos versionados. Mantener la relación `payer_client_id`; retirar o redefinir `crm_client_id` para que no convierta al menor en cliente CRM por defecto. → Verificar: migraciones equivalentes, integridad de alumnos y asignaciones heredadas, y una matrícula puede tener varias sesiones futuras.
- [ ] 4. Rehacer el tablero operativo desde la referencia embrionaria: semana por profesor, disponibilidades, filtros por edad/nivel, cupos, conflictos, reasignación y detalle rápido del alumno, reutilizando `module_hero`, CoreSelect, CorePines y CoreList cuando corresponda. → Verificar: un coordinador crea grupo/sesión, asigna y mueve alumnos sin exceder capacidad ni disponibilidad.
- [ ] 5. Implementar asistencia por sesión: lista esperada desde matrículas, estados `presente`, `falta`, `justificada`, `tarde` y motivo/auditoría; impedir doble registro y conservar correcciones. Aplicar visibilidad mínima por rol y auditar correcciones. → Verificar: cada alumno tiene como máximo un registro por sesión y el historial muestra sesión, profesor, origen y cambio auditado.
- [ ] 6. Integrar automatización: hook `module.lifecycle.collect` idempotente que, tras la tolerancia configurada, materialice ausencias sin fichaje y notifique al profesor/coordinación; proyectar grupos y sesiones relevantes en `calendar.providers` con enlaces navegables. → Verificar: dos ejecuciones de cron no duplican faltas, tareas ni notificaciones, y el calendario consulta solo su rango.
- [ ] 7. Crear carnet y kiosco QR supervisado: la base de credenciales opacas y la auditoría mínima ya existen; falta emisión/revocación staff, QR imprimible, vista pública mínima y endpoint separado de acciones staff. Validar sesión/ventana, alumno activo, matrícula, tasa y antirreplicación; no exponer datos personales ni registrar el token. → Verificar: un escaneo válido registra una sola entrada en la sesión correcta; token revocado, fuera de horario o repetido devuelve un resultado genérico sin mutar datos.
- [ ] 8. Incorporar comunicaciones y gestión de excepciones: avisos internos accionables, lista de espera priorizada y flujo de baja/cambio/recuperación. Las comunicaciones a tutores serán opt-in cuando la finalidad no sea necesaria y permanecerán desactivadas hasta revisión del responsable/DPO. Evaluar facturación del core antes de ampliar `Finanzas`. → Verificar: cada aviso tiene destinatario, disparador, canal, base jurídica y enlace; una plaza liberada propone o ejecuta la siguiente acción sin perder trazabilidad.
- [ ] 9. Cerrar distribución, seguridad y documentación: declarar `consumes`, hooks, mounts, permisos y, si procede, `agent_api`; añadir README, CHANGELOG y BITACORA locales, matriz de roles/tratamientos, política de conservación y procedimiento de derechos. → Verificar: validadores de módulos y endpoints pasan, pruebas de migración/cron/QR/autorización pasan y la documentación permite instalar y operar el módulo sin inspeccionar el core.

## Dependencias y límites

- Reutilizar: `crm_core.clients`, usuarios staff, `calendar.providers`, `crm_core.notifications`, `crm_core.mail_runtime`, `module.lifecycle.collect`, tareas reales cuando haya trabajo humano y `CoreQr` para el renderizado.
- No reutilizar como fuente de verdad: `core_calendar_events.description` para metadatos académicos ni la asistencia diaria actual; ambos quedan como compatibilidad temporal durante la migración.
- Si la detección exacta postclase exige una primitiva de cron con hora que el hook actual no pueda garantizar, abrir una extracción mínima al core antes de crear un cron paralelo.

## Criterios de cierre

- Un menor puede estar vinculado a su pagador CRM y matriculado en uno o varios grupos sin convertirse en cliente CRM.
- Un profesor CRM solo recibe clases dentro de su disponibilidad y sin solapes.
- La asistencia representa una sesión concreta, es auditable y se completa automáticamente tras la tolerancia configurada.
- El QR funciona desde una pantalla táctil pública supervisada, sin sesión staff ni exposición de datos del menor, y no permite registros fuera de la política configurada.
- Todos los avisos, agenda y trabajos operativos se consumen de las capacidades existentes del CRM.
- El responsable del tratamiento/DPO ha aprobado la matriz de datos, roles, retención y comunicaciones antes de usar datos sensibles o contactar automáticamente a familias.

## Decisiones pendientes de usuario

1. ¿La primera entrega debe cubrir una única sede/piscina o varias sedes, vasos y carriles desde el inicio?
2. ¿El QR será un carnet estático del alumno, un QR dinámico en la app/portal, o ambos? ¿Quién puede usar el kiosco: el alumno solo, o también el tutor?
3. ¿Quién será el responsable del tratamiento/DPO que validará la matriz de datos y la política de comunicaciones antes del despliegue?
