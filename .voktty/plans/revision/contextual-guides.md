# Guías contextuales

## Objetivo

Incorporar recorridos de ayuda opcionales para las áreas complejas del CRM sin incrustar textos ni lógica de guía en las vistas.

## Tareas

- [x] Incorporar Driver.js en los recursos locales y crear el motor global de guías. → Verificar: una guía de prueba se abre desde el botón global.
- [x] Crear un índice externo por vista, versión y permiso requerido. → Verificar: una vista sin guía no muestra el botón.
- [x] Añadir el piloto de grupos y permisos. → Verificar: omite pasos cuyo objetivo no exista.
- [ ] Añadir las guías de API/Webhooks y Agentes IA. → Verificar: cada una omite pasos cuyo objetivo o permiso no exista.
- [ ] Guardar el estado por usuario y versión, con opción para relanzar la guía. → Verificar: completar una guía no la vuelve a abrir automáticamente.
- [ ] Validar selectores, navegación por teclado y carga tras HTMX. → Verificar: no hay pasos rotos ni errores de consola.

## Contenido inicial

- Permisos: grupos, alcance efectivo, visibilidad de menús y riesgo de privilegios administrativos.
- API/Webhooks: claves, permisos mínimos, pruebas, eventos, entregas y regeneración segura.
- Agentes IA: proveedor/modelo, alcance de datos, automatizaciones, trazabilidad y coste.
