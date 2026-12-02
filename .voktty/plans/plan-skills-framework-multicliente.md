# Organización de skills para Codex y otros agentes

## Objetivo

Convertir las colecciones actuales de skills en un sistema mantenible para NEXGestion y reutilizable en futuros proyectos: una biblioteca maestra completa, packs por agente y stack, un conjunto activo pequeño para este CRM y un router de proyecto que permita a una IA descubrir cuándo usar cada pack.

## Alcance

- Inventariar `.codex/skills`, `.agents/skills`, `.agent/skills`, `.agent-skills`, `.claude/skills`, `.cline/skills`, `.continue/skills`, `.gemini/skills` y `.awesome-design-md`.
- Detectar duplicados por nombre, contenido, origen y compatibilidad.
- Crear `skills-library/` como catálogo completo, no como simple carpeta de sobrantes.
- Definir skills canónicas y adaptadores o packs para Codex, Antigravity, Gemini, Claude, Cline, Continue y uso compartido.
- Reducir las rutas activas de este proyecto a las skills que correspondan al CRM, PHP, MySQL, JavaScript, UI web, Docker, Flutter, seguridad, pruebas y operación.
- Optimizar el `AGENTS.md` raíz sin perder el contrato de Graphify ni las instrucciones de `PROMPTS`.
- Verificar que las skills activas tengan frontmatter portable, descripciones breves, referencias resolubles y ausencia de conflictos.

## Decisiones de diseño

- `skills-library/` será la fuente de catálogo y procedencia; no será una ruta de descubrimiento automático.
- Una skill canónica conservará una sola copia del contenido cuando las variantes sean equivalentes. Las variantes incompatibles se conservarán como variantes explícitas.
- El manifiesto registrará origen, hash, nombre canónico, categoría, runtimes compatibles, dependencias, estado y destino de cada skill.
- Los packs serán selecciones reproducibles del catálogo. La biblioteca no se copiará completa a ninguna ruta activa.
- Codex usará un pack pequeño en `.codex/skills`; Antigravity usará su pack en `.agents/skills` cuando sea necesario. La compatibilidad compartida se verificará antes de duplicar una skill en dos raíces que Codex también pueda descubrir.
- Las skills de ecosistema con `_common/`, agentes, recetas o protocolos propios se conservarán como paquetes de origen y no se aplanarán sin revisar sus referencias.
- `.awesome-design-md` se catalogará como referencia de diseño, no como colección de skills.

## Fases

### 1. Inventario y modelo canónico

- Generar un inventario reproducible de todos los `SKILL.md`, referencias, scripts, assets y metadatos.
- Calcular hashes y agrupar duplicados exactos; marcar también duplicados semánticos y conflictos de nombre.
- Clasificar cada entrada como `canónica`, `duplicada`, `adaptable`, `tool-specific`, `ecosystem-pack`, `reference` o `discardable`.
- Registrar en el manifiesto el origen y no borrar ninguna fuente durante esta fase.

### 2. Biblioteca completa y packs

- Crear la estructura `skills-library/` con índice, manifiesto, catálogo canónico, packs por runtime y paquetes de ecosistema.
- Normalizar el frontmatter portátil a `name` y `description` en las skills canónicas; mantener metadatos de runtime en el manifiesto o adaptador.
- Conservar `references/`, `scripts/` y `assets/` junto a su skill y corregir referencias relativas rotas.
- Definir packs `nexgestion`, `codex`, `antigravity`, `gemini`, `claude`, `cline`, `continue`, `shared`, `visual-design`, `php-web`, `flutter-mobile` y `generic-project` solo con entradas realmente justificadas.

### 3. Pack activo de NEXGestion

- Mantener en las rutas activas solo la selección útil para el stack y el proceso real del CRM.
- Eliminar duplicados entre raíces activas y evitar skills con reglas universales, visuales o de tecnologías no usadas salvo adopción explícita.
- Añadir la skill/router propia de NEXGestion si el inventario demuestra que `AGENTS.md` no cubre algún comportamiento progresivo que deba cargarse bajo demanda.
- Actualizar el índice de skills activas con triggers y exclusiones claras.

### 4. Router del proyecto y herramientas

- Mantener `AGENTS.md` como contrato general del repositorio: stack, clasificación de tarea, descubrimiento, selección de skills, contratos de framework, verificación y documentación.
- Documentar la diferencia entre rutas de Codex, Antigravity y otros clientes sin presentar ninguna ruta secundaria como fuente universal.
- Integrar `.voktty/INIT.md`, `.voktty/INDEX.md`, `.voktty/CONTEXT.md` y `skills-library/INDEX.md` en el flujo de entrada.

### 5. Migración controlada

- Hacer movimientos mediante cambios revisables y conservar el manifiesto de procedencia.
- Actualizar las referencias de configuración, locks, README y scripts que todavía apunten a rutas antiguas.
- Mantener `.dockerignore` excluyendo las colecciones de skills del runtime de aplicación.
- No eliminar fuentes duplicadas hasta tener copia canónica, hash registrado y verificación del pack que las sustituye.

### 6. Verificación final

- Validar frontmatter, nombres, descripciones y referencias de todas las skills canónicas y packs.
- Comprobar que `skills-library/` no aparece como raíz activa accidental.
- Medir el catálogo activo de Codex antes y después, incluyendo número de skills y tamaño aproximado de descripciones.
- Verificar que Codex y Antigravity descubren sus packs y que no existen duplicados activos no intencionados.
- Ejecutar las validaciones existentes del kit de agentes cuando afecte a `.agents/` y revisar `git diff --check`.
- Actualizar continuidad y changelog solo si la migración cambia un contrato persistente o una ruta operativa.

## Estado actual

Diagnóstico, inventario y catálogo inicial completados. Se han identificado 803 archivos `SKILL.md` físicos, 513 cuerpos únicos y 280 grupos de duplicados exactos. `skills-library/` contiene 390 variantes canónicas runtime, los packs por cliente, el ecosistema completo de `.agent-skills`, referencias de diseño y snapshots de las fuentes. El catálogo reproducible vive en `skills-library/catalog/skill-inventory.json` y se genera con `skills-library/scripts/inventory-skills.mjs`; los packs se regeneran con `skills-library/scripts/materialize-library.mjs`. El `AGENTS.md` raíz y `.dockerignore` tienen cambios del usuario que deben conservarse.

## Siguiente paso exacto

Activación física completada en las rutas runtime. Codex queda con 37 skills, Antigravity con 31, Gemini con 36, Claude con 8, Cline/Continue con 5 cada uno y el Antigravity legacy con 31. Los manifiestos y el grafo están regenerados; `validate_kit.py` pasa con 0 errores y 0 warnings. También se sincronizó el manifiesto legado `.agents/.ag-kit/manifest.json` para eliminar rutas históricas ausentes. La activación es recuperable: `activate-pack.mjs` archivó las colecciones anteriores dentro de `skills-library/ecosystems/snapshots/`. El pack `visual-design` queda disponible para activación temporal en Codex o Antigravity cuando una tarea lo requiera.
