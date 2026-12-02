# Configuración: Sidebar (Navegación)

## Propósito
La estructura del menú lateral puede volverse compleja a medida que se instalan módulos. Esta sección permite a los administradores organizar qué ven los usuarios.

## Funciones principales
- **Reordenar:** Sistema drag-and-drop para mover opciones hacia arriba o abajo.
- **Agrupar:** Crear carpetas/acordeones (ej. "Ventas", "Operaciones") para anidar opciones.
- **Ocultar:** Esconder opciones nativas que no aplican al negocio, incluidas las secciones del espacio de Configuración. Estas se identifican como **Ajuste** y sólo permiten cambiar su visibilidad.
- **Cambiar Iconos:** Seleccionar iconos de la librería (ej. Phosphor Icons o Heroicons) para representar la opción visualmente.

## Impacto en Usuarios
Los cambios en el Sidebar son globales, pero el sistema de roles/grupos (Configuración > Grupos) se aplica después. Si un usuario no tiene permiso para ver "Facturación", esa opción no se renderizará, independientemente de cómo se configure el Sidebar global. Ocultar una entrada sólo la retira de la navegación; no revoca el permiso ni impide abrir su URL.
