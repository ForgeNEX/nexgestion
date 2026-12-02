#!/usr/bin/env bash
# Build and publish the CRM image from Debian/Ubuntu and other POSIX hosts.
set -Eeuo pipefail

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
IMAGE_TAG="${IMAGE_TAG:-forgenex/nexgestion:latest}"
PLATFORMS="${PLATFORMS:-}"
PUSH="${PUSH:-1}"
NO_CACHE="${NO_CACHE:-1}"
LOAD="${LOAD:-0}"

usage() {
    cat <<'EOF'
Uso: ./build.sh [opciones]

Prepara los artefactos de despliegue y construye la imagen Docker.
Si `docker buildx` está disponible, se usa automáticamente para evitar el builder legacy.
Si no existe, cae a `docker build` como compatibilidad.

Opciones:
  --image TAG          Imagen a construir. Por defecto: forgenex/nexgestion:latest
  --platforms LISTA    Activa Docker Buildx para esas plataformas (p. ej. linux/amd64,linux/arm64).
  --cache              Conserva la caché de Docker durante el build.
  --no-push            No publica la imagen tras construirla.
  --load               Con Buildx, carga la imagen localmente. Requiere una única plataforma y sin push.
  -h, --help           Muestra esta ayuda.

Variables equivalentes: IMAGE_TAG, PLATFORMS, PUSH, NO_CACHE y LOAD.

Ejemplos:
  ./build.sh
  ./build.sh --image registry.example.com/nexgestion:1.2.0
  ./build.sh --no-push
  ./build.sh --platforms linux/amd64,linux/arm64
  ./build.sh --no-push --load
EOF
}

while (($# > 0)); do
    case "$1" in
        --image)
            IMAGE_TAG="${2:?Falta el tag de imagen para --image}"
            shift 2
            ;;
        --platforms)
            PLATFORMS="${2:?Falta la lista de plataformas para --platforms}"
            shift 2
            ;;
        --cache)
            NO_CACHE=0
            shift
            ;;
        --no-push)
            PUSH=0
            shift
            ;;
        --load)
            LOAD=1
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            printf 'Opción no reconocida: %s\n\n' "$1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

if [[ "$LOAD" == "1" && "$PLATFORMS" == *,* ]]; then
    printf '%s\n' "--load solo admite una plataforma; recibido: $PLATFORMS" >&2
    exit 2
fi

if [[ "$LOAD" == "1" && "$PUSH" == "1" ]]; then
    printf '%s\n' '--load y push son incompatibles en el mismo build.' >&2
    exit 2
fi

if [[ -n "${PYTHON_BIN:-}" ]]; then
    PYTHON="$PYTHON_BIN"
elif command -v python3 >/dev/null 2>&1; then
    PYTHON=python3
elif command -v python >/dev/null 2>&1; then
    PYTHON=python
else
    printf 'No se encontró Python. Instala python3.\n' >&2
    exit 127
fi

if ! command -v docker >/dev/null 2>&1; then
    printf 'No se encontró Docker. Instala Docker Engine.\n' >&2
    exit 127
fi

HAS_BUILDX=0
if docker buildx version >/dev/null 2>&1; then
    HAS_BUILDX=1
fi

cd "$ROOT_DIR"

BUILD_APP_VERSION="$($PYTHON docker/bump_app_version.py)"
printf 'APP_VERSION=%s\n' "$BUILD_APP_VERSION"

"$PYTHON" docker/sync_tenant_env_template.py
"$PYTHON" docker/prepare_allowed_modules.py
"$PYTHON" docker/export_module_catalog.py

if [[ -n "$PLATFORMS" ]]; then
    if [[ "$HAS_BUILDX" != "1" ]]; then
        printf 'La compilación multi-arquitectura requiere docker-buildx-plugin.\n' >&2
        exit 1
    fi

    build_args=(buildx build --platform "$PLATFORMS" --tag "$IMAGE_TAG" --pull)
    if [[ "$NO_CACHE" == "1" ]]; then
        build_args+=(--no-cache)
    fi
    if [[ "$PUSH" == "1" ]]; then
        build_args+=(--push)
    fi
    if [[ "$LOAD" == "1" ]]; then
        build_args+=(--load)
    fi
    build_args+=(.)

    printf 'Construyendo con Buildx %s para %s\n' "$IMAGE_TAG" "$PLATFORMS"
    docker "${build_args[@]}"
    exit 0
fi

if [[ "$HAS_BUILDX" == "1" ]]; then
    build_args=(buildx build --tag "$IMAGE_TAG" --pull)
    if [[ "$NO_CACHE" == "1" ]]; then
        build_args+=(--no-cache)
    fi
    if [[ "$PUSH" == "1" ]]; then
        build_args+=(--push)
    else
        build_args+=(--load)
    fi
    build_args+=(.)

    printf 'Construyendo con Buildx %s\n' "$IMAGE_TAG"
    docker "${build_args[@]}"
    exit 0
fi

build_args=(build --tag "$IMAGE_TAG" --pull)
if [[ "$NO_CACHE" == "1" ]]; then
    build_args+=(--no-cache)
fi
build_args+=(.)

printf 'Construyendo localmente %s con builder legacy de compatibilidad\n' "$IMAGE_TAG"
docker "${build_args[@]}"
if [[ "$PUSH" == "1" ]]; then
    printf 'Publicando %s\n' "$IMAGE_TAG"
    docker push "$IMAGE_TAG"
fi
