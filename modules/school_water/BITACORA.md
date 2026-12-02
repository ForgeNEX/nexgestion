# Bitácora — Escuela Natación

## Cerrado

- Hardening inicial de acciones y rutas en la versión 0.1.2.
- Base de datos académica 0.2.0 creada sin migrar automáticamente asistencia ni datos sensibles.
- Adopción inicial 0.3.0: grupos, tutelas verificadas, matrículas, sesiones y asistencia por sesión.
- Agenda, disponibilidad docente, pase de lista y credenciales QR supervisadas completadas hasta 0.8.0.
- Coordinación operativa 1.0.0: programas no clínicos, incidencias, ranking minimizado y pre-horario congelable.
- Barrido UIX v2 en código: CoreHero y Theme V2 en todas las vistas declaradas,
  CoreList v2 en Alumnos/Grupos, CoreSelect nativo y overlays CorePines; el
  kiosco público queda actualizado sin exponer identidad.

## Siguiente paso exacto

- Ejecutar un smoke autenticado en escritorio y móvil de Coordinación,
  Alumnos, Agenda, Pool Tetris y Cribado: comprobar CoreList, foco/Escape/
  backdrop de CorePines, selects, drag-and-drop y acciones HTMX. Después,
  validar con grupos reales la matriz de permisos mínimos antes del despliegue.
