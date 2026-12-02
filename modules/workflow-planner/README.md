# Workflow Planner (NexLaunch) - Guía Técnica

## 1. Propósito
Este módulo permite la creación de lienzos interactivos (Canvas) para la validación de proyectos dentro del CRM. Está diseñado específicamente para el flujo NexLaunch, permitiendo modelar decisiones, acciones y notas de forma visual.

## 2. Estructura del Módulo
Ruta: `modules/workflow-planner`

- `manifest.json`: Definición completa de rutas, permisos y montajes.
- `views/panel.php`: Lienzo interactivo (JS + HTMX).
- `actions/save_canvas.php`: Persistencia del estado del flujo.
- `mounts/sidebar_link.php`: Acceso desde el menú lateral.
- `db/install.mysql.sql`: Esquema de base de datos para MySQL.

## 3. Modelo de Datos

### Tabla `mod_wf_projects`
- `canvas_data`: Almacena el estado del flujo en formato JSON (nodos, posiciones, tipos).
- `client_id`: Vinculación obligatoria con un Lead o Cliente.

### Tabla `mod_wf_comments`
- Hilos de discusión indexados por `node_id`.

## 4. Funcionalidades Core
1. **Lienzo Draggable:** Interfaz fluida para posicionar nodos de decisión y acción.
2. **Colaboración:** Panel lateral para comentarios vinculados a nodos.
3. **Integración CRM:** Acceso directo desde la ficha del cliente y visualización de KPIs en el dashboard.
4. **Contexto IA:** Los flujos alimentan el contexto del asistente para ofrecer recomendaciones basadas en la fase de validación.

## 5. Instalación
1. Copiar carpeta a `modules/workflow-planner`.
2. Activar desde el panel de administración de módulos.
3. El sistema ejecutará automáticamente `db/install.sql` según el motor detectado.

## 6. Desarrollo y Estilo
- **Encapsulación:** Todo el CSS está bajo el selector `[data-module-root="workflow_planner"]`.
- **Navegación:** Usa `router.php?view=workflow_planner_canvas`.
- **HTMX:** Utilizado para guardado parcial y carga de comentarios sin recargar página.
