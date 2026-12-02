# Plan: Microsoft To-Do Clone (Electron UI)

## Overview
Crear una interfaz de escritorio moderna (clon visual inspirado en Microsoft To Do) para la aplicación Electron `app_desktop`. La interfaz utilizará principios de Fluent Design, barra de título frameless (transparente con controles customizados) y servirá como base visual para posteriormente conectarse a la API del CRM y gestionar Notas y Tareas.

## Project Type
**WEB** (Electron Desktop App con stack de frontend web)

## Success Criteria
1. Interfaz visual dividida en 3 paneles: Sidebar (listas inteligentes), Content (tareas de la lista seleccionada con imagen de fondo "Mi día"), y Right Panel (Sugerencias/Detalles).
2. Estética "Fluent Design": transparencias acrílicas (`backdrop-filter`), iconos fluidos, tema oscuro predominante (#121212 o similar).
3. Experiencia Desktop Nativa: `frameless window` en Electron con región de arrastre (`-webkit-app-region: drag`) para la cabecera.
4. Código simple sin sobreingeniería: Sin bundlers complejos (Webpack/Vite), usando HTML, CSS, Tailwind (vía CDN) y Alpine.js para la interactividad.
5. El archivo `build.bat` actualiza sus comandos si fuera necesario, pero se mantiene como solución "todo-en-uno" ejecutable localmente sin intervenciones extra.

## Tech Stack
- **Electron:** Contenedor de escritorio.
- **HTML5 / Vanilla CSS:** Estructura y efectos específicos de scroll/acrílico.
- **Tailwind CSS (CDN):** Estilizado rápido y responsivo alineado a utilidades.
- **Alpine.js (CDN):** Manejo de estados de la UI (abrir/cerrar panel derecho, seleccionar listas, añadir tareas) sin la sobrecarga de un framework como React.
- **Iconos:** Phosphor Icons o Fluent System Icons vía CDN para emular la iconografía de Windows 11.

## File Structure
Se editarán y crearán los siguientes archivos en `app_desktop/`:
```text
app_desktop/
├── main.js                 # Lógica principal de Electron (configurar frameless y ventana)
├── preload.js              # Puente IPC seguro
├── index.html              # Estructura principal de 3 paneles
├── assets/
│   ├── css/
│   │   └── style.css       # Estilos base, scrollbars y Fluent Design
│   ├── js/
│   │   └── app.js          # Lógica Alpine.js para gestionar la interfaz
│   └── img/
│       └── background.jpg  # Imagen de fondo "Mi día" inspirada en el To-Do
├── package.json            # Actualización mínima (si aplica)
└── build.bat               # Listo para compilar localmente
```

## Task Breakdown

### Task 1: Configurar Ventana Frameless en Electron
- **Agent:** `frontend-specialist`
- **Skill:** `nodejs-best-practices`
- **INPUT:** `app_desktop/main.js`, `app_desktop/preload.js`
- **OUTPUT:** Modificar `main.js` para crear una ventana frameless (`frame: false`, `titleBarStyle: 'hidden'`) con dimensiones 1200x800. Configurar IPC para botones de minimizar, maximizar y cerrar.
- **VERIFY:** Revisar el código de `main.js` para asegurar que expone los controles.

### Task 2: Maquetar Layout Base y Tailwind CSS
- **Agent:** `frontend-specialist`
- **Skill:** `tailwind-patterns`
- **INPUT:** `app_desktop/index.html`, `app_desktop/assets/css/style.css`
- **OUTPUT:** Crear el `index.html` importando Tailwind CSS, Alpine.js y Phosphor Icons. Maquetar el grid base de 3 columnas (Sidebar, Main Content, Suggestions Panel). Añadir región `drag` a la cabecera.
- **VERIFY:** El HTML debe tener la estructura semántica completa y cargar los recursos.

### Task 3: Implementar Sidebar (Listas Inteligentes)
- **Agent:** `frontend-specialist`
- **Skill:** `frontend-design`
- **INPUT:** `app_desktop/index.html`
- **OUTPUT:** Estilizar la barra lateral izquierda imitando Fluent Design: Perfil de usuario, barra de búsqueda, iconos de Mi día, Importante, Planeado, Tareas, etc.
- **VERIFY:** Clases de hover sutil y bordes redondeados aplicados.

### Task 4: Implementar Panel Central ("Mi día")
- **Agent:** `frontend-specialist`
- **Skill:** `frontend-design`
- **INPUT:** `app_desktop/index.html`, `app_desktop/assets/css/style.css`
- **OUTPUT:** Añadir imagen de fondo (o gradiente oscuro temporal), título centrado, lista de tareas con checkboxes circulares, y el input inferior "+ Agregar tarea" con efecto acrílico / opacidad.
- **VERIFY:** El input debe estar fijo abajo con desenfoque de fondo.

### Task 5: Implementar Panel Derecho (Sugerencias) y Lógica Alpine.js
- **Agent:** `frontend-specialist`
- **Skill:** `frontend-design`
- **INPUT:** `app_desktop/index.html`, `app_desktop/assets/js/app.js`
- **OUTPUT:** Panel derecho oscuro con la lista de "Agregado recientemente" o sugerencias. Archivo `app.js` con un componente Alpine.js para mockear datos, alternar paneles y agregar una tarea a la lista.
- **VERIFY:** La UI debe ser interactiva (poder añadir un elemento visualmente a la lista mockeada).

### Task 6: Scripts IPC y Finalización de Controles de Ventana
- **Agent:** `frontend-specialist`
- **Skill:** `nodejs-best-practices`
- **INPUT:** `app_desktop/index.html`, `app_desktop/preload.js`
- **OUTPUT:** Añadir la lógica al header customizado en HTML para cerrar, minimizar y maximizar conectando con el `preload.js`.
- **VERIFY:** El código HTML llama correctamente a `window.electronAPI.minimize()` etc.

## Phase X: Verification
- [ ] Lint: Revisar HTML y JS para asegurar sintaxis correcta.
- [ ] No hay framework pesado instalado: Validación de `package.json`.
- [ ] Socratic Gate: Respetada.
- [ ] Date: [Current Date]
