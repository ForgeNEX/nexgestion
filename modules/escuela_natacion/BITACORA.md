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

- Programa Creador Playoff 2.0.0 (25-sep-2026): Panel General, Temporadas y parámetros, Cribado,
  Horario curso, Horario de uso diario, Control de asistencia, Clases de apoyo y Esquema Playoff,
  con migración `20260925_000006`. Verificado en SQLite y MariaDB 10.11 (vistas y 43 acciones sin
  errores SQL), sin errores de consola en Chromium y comparado con capturas de los prototipos.

- 2.1.0 (25-sep-2026): Alumnos, Lista de Espera, Finanzas e Inscripciones como en el Loom y Vercel; limpieza de pantallas y ficheros que no estaban en los prototipos. Verificado en SQLite y MariaDB.

- 2.2.0 (25-sep-2026): auditoría del cribado con Auto-Corregir, Forzar, motor por puntuación, Actividad reciente y disponibilidad por semana. Verificado en SQLite y MariaDB.

- 2.3.0 (25-sep-2026): auditoría función por función de toda la carpeta del cliente (6 auditores) y unas 60 correcciones de 4 correctores. Verificado: 19 vistas y 86 acciones en SQLite y MariaDB sin errores SQL, y consola de Chromium limpia.

## Siguiente paso exacto

- Tras publicar: en Configuración › Módulos pulsar **Actualizar** en Escuela Natación (aplica las
  migraciones 000006 a 000009) y revisar la matriz de permisos de las vistas nuevas, sobre todo
  `natacion_asistencia.datos_sensibles`, que solo deben tener coordinación y administración.
- Cargar el primer Excel real de Playoff desde el Panel General y revisar la previsualización.


- Ejecutar un smoke autenticado en escritorio y móvil de Coordinación,
  Alumnos, Agenda, Pool Tetris y Cribado: comprobar CoreList, foco/Escape/
  backdrop de CorePines, selects, drag-and-drop y acciones HTMX. Después,
  validar con grupos reales la matriz de permisos mínimos antes del despliegue.
