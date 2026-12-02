# Mejora de Base de conocimiento existente

## Objetivo

Convertir la base actual de libros, artículos y páginas en la fuente operativa única para personas, clientes y agentes, sin duplicar el sistema ya existente.

## Estado confirmado

- Ya existen libros → artículos → páginas, orden, editor enriquecido, índice de lectura, pasos, tags, adjuntos, actividad y revisiones de página.
- Ya existen APIs CRUD, scopes `knowledge:read|write|publish` y acceso portal por cliente para libros/artículos.
- La base documental **no alimenta aún** `GET /agent/knowledge`: ese endpoint sólo entrega `agent_knowledge_sections` de Configuración de agentes.
- Los miembros de libros/artículos se guardan, pero todavía no limitan de forma efectiva la lectura desde la interfaz ni API; el acceso interno depende del permiso general `knowledge.ver`.

## Tareas

- [~] Cerrar seguridad de lectura y publicación: calcular acceso efectivo por libro, artículo y página en servidor para interfaz, API y adjuntos; exigir cadena publicada y compatible (libro + artículo + página). Falta integrar esta misma política en el contexto agéntico. → Verificar: una URL/API no filtra borradores ni documentación restringida a otro usuario/cliente.
- [x] Sanear HTML y adjuntos antes de publicar o entregar por portal; conservar `content_text` como representación segura para búsqueda e IA. → Verificar: HTML no permitido no se ejecuta en lector ni portal y los adjuntos respetan el mismo acceso.
- [x] Separar borrador de versión publicada: editar mantiene el borrador de trabajo; publicar congela una revisión, conserva la anterior y registra quién/cuándo/por qué. → Verificar: una norma publicada no cambia hasta publicar explícitamente la nueva versión y puede restaurarse.
- [x] Convertir artículos en capítulos operativos claros y añadir tipos/plantillas de página: procedimiento, política, guía de puesto, FAQ y documento de cliente; con responsable, fecha de próxima revisión y caducidad opcional. → Verificar: se crea “Informático nivel 1” desde plantilla y su índice ordenado se lee sin entrar al editor.
- [ ] Incorporar lectura asignada: asignar libro/artículo/página a usuario o grupo, progreso por página, acuse de lectura y recordatorios. → Verificar: un empleado nuevo ve sus lecturas pendientes y el responsable ve quién completó cada una.
- [ ] Integrar conocimiento documental en el runtime agéntico: buscador `knowledge` con filtros de audiencia/estado, contexto corto por consulta y citas con `libro > artículo > página`, revisión y URL. → Verificar: `/agent/knowledge` o un endpoint dedicado devuelve sólo contenido autorizado, con fuente verificable, sin cargar toda la biblioteca en cada prompt.
- [ ] Unificar la experiencia de lectura: biblioteca/índice, búsqueda por texto, tag y tipo, navegación anterior/siguiente, enlaces permanentes y “contenido relacionado”; exponer el mismo lector permitido en portal cliente. → Verificar: personal y cliente encuentran la documentación que les corresponde desde su superficie.
- [ ] Añadir gobierno documental: panel de pendientes de revisión, documentos sin responsable, cambios recientes y auditoría exportable; mantener eliminación sólo para contenido no publicado o archivado. → Verificar: se puede localizar qué política está obsoleta y por qué versión fue sustituida.
- [ ] Documentar el contrato para IA y módulos: los módulos enlazan/recomiendan conocimiento existente y no crean wikis paralelas; las respuestas IA deben citar fuentes y no inventar reglas. → Verificar: contrato técnico y guía de autoría disponibles junto a `AI_AGENTIC_RUNTIME.md`.
- [ ] Ejecutar pruebas de permisos, versión, portal, búsqueda y consultas IA en SQLite y MySQL. → Verificar: matriz de usuarios (editor, trabajador, cliente y agente) sin fugas de contenido.

## Prioridad recomendada

1. Acceso efectivo + saneado HTML + publicación versionada.
2. Integración real con la IA y citas.
3. Plantillas, lectura asignada y gobierno documental.
4. Refinamiento de lector, portal y analítica.

## Hecho cuando

- [ ] Un responsable publica un libro de puesto y lo asigna a una incorporación.
- [ ] El trabajador lo consulta con índice, búsqueda y progreso; no ve políticas ajenas.
- [ ] Un cliente recibe sólo sus guías autorizadas en portal.
- [ ] La IA responde basándose en la página publicada pertinente y muestra su fuente exacta.
