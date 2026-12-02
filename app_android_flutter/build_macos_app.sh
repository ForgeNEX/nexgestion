#!/usr/bin/env bash
# Compila una distribución macOS universal de NEXGestion CRM.
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_NAME="NEXGestion CRM"
DIST_DIR="$ROOT_DIR/dist-macos"
RELEASE_DIR="$ROOT_DIR/build/macos/Build/Products/Release"

fail() {
  printf '\n[ERROR] %s\n' "$1" >&2
  exit 1
}

command -v flutter >/dev/null 2>&1 || fail "No se encontró Flutter en PATH. Ejecuta: flutter doctor -v"
[[ "$(uname -s)" == "Darwin" ]] || fail "Este script solo puede ejecutarse en macOS."
xcode-select -p >/dev/null 2>&1 || fail "No se encontró Xcode Command Line Tools. Ejecuta: xcode-select --install"

cd "$ROOT_DIR"

if [[ ! -f "macos/Runner.xcworkspace/contents.xcworkspacedata" ]]; then
  printf '[+] Generando la plataforma macOS nativa...\n'
  flutter create . --platforms=macos --org com.forgenex --project-name forgenex_mobile
fi

printf '[+] Comprobando entorno Flutter/Xcode...\n'
flutter doctor -v || true

printf '[+] Resolviendo dependencias...\n'
flutter pub get

printf '[+] Generando iconos de NEXGestion CRM...\n'
flutter pub run flutter_launcher_icons -f flutter_launcher_icons_macos.yaml

printf '[+] Compilando aplicación macOS release...\n'
flutter build macos --release

APP_SOURCE="$(find "$RELEASE_DIR" -maxdepth 1 -type d -name '*.app' -print -quit)"
[[ -n "$APP_SOURCE" && -d "$APP_SOURCE" ]] || fail "No se encontró la aplicación .app generada en $RELEASE_DIR"

EXECUTABLE="$(find "$APP_SOURCE/Contents/MacOS" -maxdepth 1 -type f -perm -111 -print -quit)"
[[ -n "$EXECUTABLE" && -f "$EXECUTABLE" ]] || fail "No se encontró el ejecutable dentro de la aplicación macOS."

ARCHITECTURES="$(lipo -archs "$EXECUTABLE")"
if [[ " $ARCHITECTURES " != *" arm64 "* || " $ARCHITECTURES " != *" x86_64 "* ]]; then
  fail "El build no es universal (arquitecturas detectadas: $ARCHITECTURES). Actualiza Flutter/Xcode y vuelve a compilar."
fi

rm -rf "$DIST_DIR"
mkdir -p "$DIST_DIR"
cp -R "$APP_SOURCE" "$DIST_DIR/$APP_NAME.app"

ZIP_PATH="$DIST_DIR/NEXGestion-CRM-macos-universal.zip"
ditto -c -k --sequesterRsrc --keepParent "$DIST_DIR/$APP_NAME.app" "$ZIP_PATH"

printf '\n==================================================\n'
printf '  PROCESO COMPLETADO\n'
printf '  App universal: %s\n' "$DIST_DIR/$APP_NAME.app"
printf '  ZIP distribuible: %s\n' "$ZIP_PATH"
printf '  Arquitecturas: %s\n' "$ARCHITECTURES"
printf '==================================================\n'
