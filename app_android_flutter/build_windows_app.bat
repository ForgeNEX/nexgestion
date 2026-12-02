@echo off
setlocal EnableExtensions
cd /d "%~dp0"

echo ==================================================
echo   NEXGestion - Flutter Windows Build Tool
echo ==================================================
echo.

where flutter >nul 2>nul
if errorlevel 1 (
  echo [ERROR] No se encontro 'flutter' en PATH.
  echo         Instala Flutter y Visual Studio con Desktop development with C++.
  echo         Verifica el entorno con: flutter doctor -v
  echo.
  pause
  exit /b 1
)

if not exist "windows\CMakeLists.txt" (
  echo [+] Generando la plataforma Windows nativa...
  call flutter create . --platforms=windows --org com.forgenex --project-name forgenex_mobile
  if errorlevel 1 (
    echo [ERROR] No se pudo generar la plataforma Windows.
    pause
    exit /b 1
  )
)

set "NEX_VERSION_NAME=28.0"
set "NEX_BUILD_NUMBER=28"
for /f "tokens=1,2" %%A in ('powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\get_next_version.ps1" -Platform windows') do (
  set "NEX_VERSION_NAME=%%A"
  set "NEX_BUILD_NUMBER=%%B"
)
set /p "NEX_VERSION_NAME=Version visible de Windows [%NEX_VERSION_NAME%]: "
if not defined NEX_VERSION_NAME set "NEX_VERSION_NAME=28.0"
set /p "NEX_BUILD_NUMBER=Codigo de version [%NEX_BUILD_NUMBER%]: "
if not defined NEX_BUILD_NUMBER set "NEX_BUILD_NUMBER=28"
set "NEX_FLUTTER_VERSION_NAME=%NEX_VERSION_NAME%.0"
set "NEX_MSIX_VERSION=%NEX_FLUTTER_VERSION_NAME%.0"

echo [+] Resolviendo dependencias...
call flutter pub get
if errorlevel 1 (
  echo [ERROR] Fallo en 'flutter pub get'.
  pause
  exit /b 1
)

echo [+] Generando iconos de NEXGestion...
call flutter pub run flutter_launcher_icons -f flutter_launcher_icons_windows.yaml
if errorlevel 1 (
  echo [ERROR] No se pudieron generar los iconos de la aplicacion.
  pause
  exit /b 1
)

if exist "build\windows" (
  echo [+] Actualizando la cache de CMake de Windows...
  rmdir /s /q "build\windows"
)

echo.
echo [+] Compilando ejecutable Windows release...
call flutter build windows --release --build-name "%NEX_FLUTTER_VERSION_NAME%" --build-number "%NEX_BUILD_NUMBER%"
if errorlevel 1 (
  echo [ERROR] Fallo la compilacion Windows.
  echo         Ejecuta: flutter doctor -v
  pause
  exit /b 1
)

if not exist "dist-windows\NEXGestion" mkdir "dist-windows\NEXGestion"
robocopy "build\windows\x64\runner\Release" "dist-windows\NEXGestion" /E /NFL /NDL /NJH /NJS >nul
if errorlevel 8 (
  echo [ERROR] No se pudo copiar la distribucion Windows.
  pause
  exit /b 1
)
set "NEX_MANIFEST_TEMPLATE=nexgestion-version.json.example"
if exist "nexgestion-version.json" set "NEX_MANIFEST_TEMPLATE=nexgestion-version.json"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\generate_version_manifest.ps1" -TemplatePath "%NEX_MANIFEST_TEMPLATE%" -OutputPath "nexgestion-version.json" -VersionName "%NEX_VERSION_NAME%" -BuildNumber %NEX_BUILD_NUMBER% -Platform windows
if errorlevel 1 (
  echo [ERROR] No se pudo actualizar nexgestion-version.json.
  pause
  exit /b 1
)
copy /Y "nexgestion-version.json" "dist-windows\nexgestion-version.json" >nul
if errorlevel 1 (
  echo [ERROR] No se pudo copiar el manifiesto a dist-windows.
  pause
  exit /b 1
)

echo.
echo [+] Creando paquete MSIX para Microsoft Store...
set "NEX_MSIX_FILE="
if exist "dist-windows\NEXGestion\*.msix" del /q "dist-windows\NEXGestion\*.msix"
call dart run msix:create --store --build-windows false --version "%NEX_MSIX_VERSION%" --output-path "dist-windows\NEXGestion"
if errorlevel 1 (
  echo [ERROR] No se pudo generar el paquete MSIX.
  echo         Comprueba la identidad de Partner Center y ejecuta: dart run msix:create --help
  pause
  exit /b 1
)

for /f "delims=" %%F in ('dir /b /a-d "dist-windows\NEXGestion\*.msix" 2^>nul') do set "NEX_MSIX_FILE=%%F"
if not defined NEX_MSIX_FILE (
  echo [ERROR] El empaquetador no genero ningun archivo .msix.
  pause
  exit /b 1
)
echo.
echo ==================================================
echo   PROCESO COMPLETADO
echo   Ejecutable: dist-windows\NEXGestion\NEXGestion.exe
echo   Manifiesto: dist-windows\nexgestion-version.json
echo   MSIX:       dist-windows\NEXGestion\%NEX_MSIX_FILE%
echo ==================================================
echo.
pause
