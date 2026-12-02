# Documentación de NexGestión

Portal de documentación estática generado con MkDocs Material.

## Estructura

- `content/`: fuente Markdown de la documentación.
- `content/assets/`: imágenes y estilos propios del portal.
- `mkdocs.yml`: configuración, extensiones y navegación.
- `site/`: salida generada para publicar en Apache. No editar manualmente.
- `requirements.txt`: dependencias de generación.

## Desarrollo local

Desde esta carpeta, con MkDocs Material instalado:

```bash
mkdocs serve
```

La vista local estará disponible en `http://127.0.0.1:8000/`.

## Generación para producción

```bash
mkdocs build
```

El contenido de `site/` se publicará posteriormente en `docs.nexgestion.es`.

## Criterio de migración

Las fuentes originales de `docs_user/`, `docs_ext/` y `docs_novedades/` se conservan durante la transición. No deben eliminarse hasta validar el portal nuevo y sus redirecciones.
