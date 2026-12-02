# Sistema de Documentación (Core + Módulos)

Fecha: 2026-04-30

Este proyecto usa 3 capas documentales separadas para que la IA y el equipo trabajen con un contrato estable:

## 1) Documentación técnica (desarrollo)
- Audiencia: equipo técnico + IA.
- Formato: Markdown (`README.md`, `docs/*.md`).
- Contenido:
  - arquitectura,
  - modelo de datos,
  - acciones/endpoints,
  - permisos,
  - migraciones,
  - troubleshooting.

## 2) Manual de usuario (funcional)
- Audiencia: operación/negocio.
- Formato: JSON.
- Rutas:
  - Core: `help/help.json`
  - Módulo: `modules/<slug>/help/help.json`
- Consumo:
  - vista `Ayuda y Novedades` del CRM.

## 3) Changelog de usuario (qué hay nuevo)
- Audiencia: operación/negocio.
- Formato: JSON.
- Rutas:
  - Core: `help/changelog.json`
  - Módulo: `modules/<slug>/help/changelog.json`
- Consumo:
  - vista `Ayuda y Novedades` del CRM.

---

## Contrato de archivos JSON

### `help.json`
Schema: `docs/schemas/help.schema.json`

Campos:
- `title`: string (nombre legible del bloque).
- `items`: array de objetos:
  - `title`: string
  - `description`: string

### `changelog.json`
Schema: `docs/schemas/changelog.schema.json`

Campos:
- `entries`: array de objetos:
  - `date`: string `YYYY-MM-DD`
  - `title`: string
  - `summary`: string opcional
  - `items`: array de strings opcional

---

## Regla operativa al pedir “actualiza documentación”

Cuando se implementa una funcionalidad:
1. Actualizar documentación técnica (Markdown).
2. Actualizar manual de usuario (`help.json`).
3. Actualizar changelog de usuario (`changelog.json`).
4. Validar JSON con:

```bash
php bin/validate_help_docs.php
```

Si el validador falla, no cerrar tarea documental.

---

## Recomendación para módulos externos

Cada módulo debería incluir siempre:

```text
modules/<slug>/README.md
modules/<slug>/help/help.json
modules/<slug>/help/changelog.json
```

Esto permite:
- documentación técnica separada de la funcional,
- ayuda visible dentro del CRM,
- historial de novedades entendible para usuario final.

