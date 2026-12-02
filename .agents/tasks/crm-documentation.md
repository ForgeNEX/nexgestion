# CRM Documentation Overhaul

## Fase 1: Análisis (Barrido del CRM)
**Objetivo:** Identificar los pilares técnicos y funcionales que han cambiado en las últimas iteraciones del CRM para documentarlos correctamente.
- **Técnico:** Arquitectura de seguridad (`_guard.php`, validación de peticiones, CSRF), HTMX + Alpine.js, Sistema de Temas (Runtime v2), CoreChat (backend).
- **Usuario:** Conceptos básicos de UI (Dashboard, Búsqueda, Menú), Comunicación (CoreChat), Gestión Comercial (Leads, Clientes), y herramientas transversales.

## Fase 2: Planificación de Estructuras
**Objetivo:** Definir el árbol de documentación tanto para desarrolladores como para usuarios finales.

### 2.1. Documentación Técnica (`docs_ext/`)
Actualizar el índice y añadir:
- `08-seguridad-guard.md`: Explicación del sistema `_guard.php` y buenas prácticas de endpoints.
- `09-ui-themes-htmx.md`: Cómo construir interfaces compatibles con el nuevo motor de UI del CRM.

### 2.2. Manual de Usuario ("Primeros Pasos")
Crear un nuevo directorio (ej. `docs_user/`) con el siguiente temario:
- `01-conceptos-basicos.md`: Interfaz general, temas visuales y atajos.
- `02-corechat.md`: Cómo usar el chat interno, menciones, canales y notificaciones.
- `03-clientes-ventas.md`: Embudo de leads y fichas de clientes.
- `04-gestion-diaria.md`: Tareas, presupuestos y facturación básica.

## Fase 3: Solución y Arquitectura
**Objetivo:** Preparar la infraestructura en la web pública (`nexgestion`) para soportar el nuevo Manual de Usuario.
- **Backend/Vistas:** Crear `views/primeros-pasos.php` (índice visual de manuales) y `views/guia-usuario.php` (el visor de markdown para usuarios, usando `marked.js` pero con una estética más amigable, con imágenes ilustrativas y menos "código" que el visor técnico).
- **Rutas:** Ya están definidas en `router.php` y `nav.php`.

## Fase 4: Implementación
**Objetivo:** Ejecutar la redacción y despliegue.
1. Redactar los 2 nuevos documentos técnicos.
2. Construir la vista `primeros-pasos.php` y `guia-usuario.php` en `nexgestion`.
3. Redactar los manuales de usuario (1 al 4) enfocados en usabilidad, casos de uso prácticos y explicaciones no técnicas.
4. Desplegar los cambios y verificar la navegación HTMX en la web.
