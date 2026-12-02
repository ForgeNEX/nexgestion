# Scripts operativos del repositorio

## Graphify

Estos scripts sirven para actualizar o reconstruir el grafo local de `graphify` sin depender de memoria conversacional ni de un proveedor concreto.

### Linux / contenedor Ubuntu / NAS

Wrapper recomendado:

```bash
./scripts/graphify_refresh.sh
```

Si hace falta dar permisos:

```bash
chmod +x scripts/graphify_refresh.sh
```

### Windows o ejecución directa con Python

```bash
python scripts/graphify_refresh.py
```

### Modos de uso

- Actualización normal tras cambios de código:

```bash
./scripts/graphify_refresh.sh
```

- Reconstrucción completa tras cambios grandes o cambios en `.graphifyignore`:

```bash
./scripts/graphify_refresh.sh --force
```

- Actualización y regeneración de clustering/reportes:

```bash
./scripts/graphify_refresh.sh --cluster
```

- Reconstrucción completa y clustering:

```bash
./scripts/graphify_refresh.sh --force --cluster
```

### Cuándo usar cada uno

- `update` normal: después de cambios funcionales habituales.
- `--force`: después de refactors grandes, cambios de filtros o si el grafo parece desalineado.
- `--cluster`: cuando interese refrescar comunidades, reportes o navegación más amplia.

### Nota

`build.bat` ya no actualiza `graphify`. La actualización del grafo se ejecuta manualmente en el entorno donde realmente corre `graphify`, especialmente el contenedor Ubuntu/NAS.

## Build Docker en Linux

En Debian, Ubuntu, NAS o cualquier host POSIX:

```bash
chmod +x build.sh
./build.sh
```

El script prepara los artefactos Python y construye la imagen usando `docker buildx`
automáticamente cuando esté disponible. Si el plugin aún no existe, cae a
`docker build` como compatibilidad.
El tag por defecto es el mismo que en `build.bat`: `sergewinters/nexgestion:latest`.

Para compilar localmente sin publicar:

```bash
./build.sh --no-push
```

Para una publicación multi-arquitectura sí necesitas `docker-buildx-plugin`:

```bash
./build.sh --platforms linux/amd64,linux/arm64
```

Si el host todavía no tiene Buildx y quieres dejarlo listo en Debian/Ubuntu:

```bash
apt-get update
apt-get install -y docker-buildx-plugin
```
