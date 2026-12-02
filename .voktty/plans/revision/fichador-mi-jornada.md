# Mi jornada móvil

## Goal
Ampliar el fichador móvil para que cada trabajador consulte su jornada, historial, resumen mensual y próximos turnos sin acceso a funciones administrativas.

## Tasks
- [x] Exponer en el adaptador móvil un resumen mensual propio y los turnos personales próximos → Verificado: ambas consultas usan exclusivamente `user_id` de sesión.
- [x] Ampliar el contrato `staff_mobile` con las operaciones de sólo lectura → Verificado: se reutilizan `dashboard` y `report`, ya autorizados por el core.
- [x] Añadir en Flutter una vista "Mi jornada" con jornada, historial, turnos y resumen → Verificado por revisión: presenta estados vacíos y reintento del resumen.
- [x] Mantener las acciones de fichaje y ausencia existentes en su contexto operativo → Verificado: no se añadieron controles administrativos.
- [x] Validar sintaxis PHP, manifiesto y análisis Flutter disponible → PHP y manifiesto correctos; Flutter no está instalado. La auditoría móvil señala incidencias preexistentes globales.

## Done When
- [ ] Un usuario autorizado puede consultar únicamente sus registros, ausencias, resumen y turnos desde la app.
