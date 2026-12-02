# Plan de Implementación: Sandbox de Cribado / Pre-horario (Nativo CRM)

## 1. Arquitectura de Base de Datos (Modo Sandbox)
Dado que los bloques del "Pool Tetris" actualmente son eventos reales en `core_calendar_events`, insertar cientos de bloques simulados para generar una "propuesta" de horario podría ensuciar el calendario del core y disparar hooks innecesarios.

**Decisión**: Implementaremos una capa aislada para el Sandbox.
1. **Tabla `mod_swim_sandbox_blocks`**:
   - Almacenará los bloques propuestos (día de la semana, hora inicio, hora fin, profesor, especialidades permitidas, capacidad).
   - Estructura mínima, sin afectar `core_calendar_events`.
2. **Tabla `mod_swim_sandbox_assignments`**:
   - `sandbox_block_id` -> `student_id`.
   - Representa a quién asignó el algoritmo o el administrador manualmente durante el cribado.

## 2. El Algoritmo de Cribado (PHP)
Traducción de la lógica matemática del React (`page.tsx`) a una clase/servicio PHP (`SwimCribadoService.php`):
- **Entrada**: Todos los alumnos con estado de "espera" o "renovación" que no tengan bloques definitivos asignados.
- **Paso 1**: Agrupar a los alumnos por prioridades (Renovaciones primero, nuevas inscripciones después).
- **Paso 2**: Filtrado estricto por categoría (ej. `<= 18 meses` fuerza categoría "Bebé").
- **Paso 3**: Búsqueda de disponibilidad. Para cada alumno, cruzar sus días/horas solicitados (`requested_days_json`, `requested_time_start`) con los bloques sandbox del profesor que tenga esa especialidad.
- **Paso 4**: Control de cupos. Asignar solo si `COUNT(student_id) < capacity`.
- **Salida**: Poblar `mod_swim_sandbox_assignments` y dejar a los "Excedentes" (los que no cupieron) con estado no asignado.

## 3. Interfaz de Usuario (HTMX + Alpine + Librerías Nativas)
- **Importación**: Usar **`FilePonds`** para que secretaría arrastre el CSV de solicitudes o renovaciones.
- **Vista Principal (Pre-horario)**:
  - Estética basada en el prototipo del cliente usando **`PineUI`** y **`Lucide icons`**.
  - **`Gridstack.js`** o flexbox nativo con **`auto-animate`** para renderizar las columnas de profesores y los bloques de tiempo.
- **Panel de Excedentes y Drag & Drop**:
  - Lista lateral flotante usando **`Tabulator`** o **`ListJs`** para filtrar rápidamente a los alumnos que el algoritmo no pudo colocar.
  - Implementar Drag & Drop nativo de HTML5 o SortableJS integrado en Alpine para arrastrar alumnos desde los excedentes hacia un bloque del Sandbox.
- **Validación Visual**:
  - Si un alumno tiene Necesidad Especial (`special_need`), mostrar badge rojo de advertencia, usando Alpine para renderizar tooltips interactivos.

## 4. Consolidación a Producción
- Un botón "Confirmar Horario" en la vista.
- Al hacer clic, una petición HTMX (`POST /mod/escuela_natacion/actions/sandbox_commit.php`) iterará sobre `mod_swim_sandbox_blocks`:
  - Creará los eventos reales en `core_calendar_events`.
  - Pasará las asignaciones a `mod_swim_block_students`.
  - Limpiará el sandbox.

## 5. Próximos pasos operativos
1. Crear el archivo `db/sandbox.mysql.sql` y ejecutarlo.
2. Crear la vista `views/cribado.php`.
3. Programar el servicio de autocompletado en `actions/cribado_run.php`.
