@echo off
setlocal EnableExtensions DisableDelayedExpansion
pushd "%~dp0" >nul
if errorlevel 1 (
  echo [ERROR] No se pudo acceder al directorio de la aplicacion.
  exit /b 1
)

set "NEX_APPLICATION_ID=com.forgenex.website"
set "NEX_APPLICATION_LABEL=NexGESTION CRM"
set "NEX_KEYSTORE=AndroidKeys\forgenex.website.jks"
set "NEX_KEY_PROPERTIES=android\key.properties"
set "NEX_ANDROID_TARGET_SDK=36"
set "NEX_PLAY_BILLING_VERSION=8.0.0"

echo ==================================================
echo   NexGESTION CRM - Bundle firmado para Play Store
echo   Android API %NEX_ANDROID_TARGET_SDK% ^| Billing Client %NEX_PLAY_BILLING_VERSION%
echo ==================================================
echo.

where flutter >nul 2>nul
if errorlevel 1 (
  echo [ERROR] No se encontro 'flutter' en PATH.
  echo         Abre una terminal nueva y verifica con: flutter doctor
  goto :failure
)

java -version 2>&1 | findstr /r /c:"17\." >nul
if errorlevel 1 (
  echo [ERROR] No se encontro un JDK 17 compatible.
  echo         Instala JDK 17 y verifica con: java -version
  goto :failure
)

if not exist "%NEX_KEYSTORE%" (
  echo [ERROR] No se encontro la llave oficial: %NEX_KEYSTORE%
  goto :failure
)

set "JAVA_HOME="
for /f "delims=" %%J in ('where java 2^>nul') do (
  if not defined JAVA_HOME for %%K in ("%%~dpJ..") do set "JAVA_HOME=%%~fK"
)
if defined JAVA_HOME (
  echo [+] Configurando Flutter para usar Java 17...
  call flutter config --jdk-dir "%JAVA_HOME%"
  if errorlevel 1 (
    echo [ERROR] Flutter no pudo configurarse para usar Java 17.
    goto :failure
  )
)

if not exist "android\app\build.gradle" if not exist "android\app\build.gradle.kts" (
  echo [+] Generando la plataforma Android con %NEX_APPLICATION_ID%...
  call flutter create . --platforms=android --org com.forgenex --project-name website
  if errorlevel 1 (
    echo [ERROR] No se pudo generar la plataforma Android.
    goto :failure
  )
)

if exist "firebase\google-services.json" (
  echo [+] Copiando configuracion Firebase para Android...
  copy /Y "firebase\google-services.json" "android\app\google-services.json" >nul
) else (
  echo [INFO] No se encontro firebase\google-services.json; FCM no se incluira hasta anadirlo.
)

echo [+] Aplicando identificador, firma y requisitos de Google Play...
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\configure_android_release.ps1" -ApplicationId "%NEX_APPLICATION_ID%" -ApplicationLabel "%NEX_APPLICATION_LABEL%" -TargetSdk %NEX_ANDROID_TARGET_SDK% -PlayBillingVersion "%NEX_PLAY_BILLING_VERSION%"
if errorlevel 1 (
  echo [ERROR] No se pudo configurar el proyecto Android para release.
  goto :failure
)

echo.
set "NEX_VERSION_NAME=28.0"
set "NEX_BUILD_NUMBER=28"
for /f "tokens=1,2" %%A in ('powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\get_next_version.ps1" -Platform android') do (
  set "NEX_VERSION_NAME=%%A"
  set "NEX_BUILD_NUMBER=%%B"
)
set /p "NEX_VERSION_NAME=Version visible de Play [%NEX_VERSION_NAME%]: "
if not defined NEX_VERSION_NAME set "NEX_VERSION_NAME=28.0"
set /p "NEX_BUILD_NUMBER=Codigo de version Play [%NEX_BUILD_NUMBER%]: "
if not defined NEX_BUILD_NUMBER set "NEX_BUILD_NUMBER=28"
set "NEX_KEY_ALIAS=forgenex"
set /p "NEX_KEY_ALIAS=Alias interno de la llave [%NEX_KEY_ALIAS%]: "
if not defined NEX_KEY_ALIAS set "NEX_KEY_ALIAS=forgenex"

echo.
echo [+] Introduce la contrasena del almacen. Si la clave privada usa la misma, deja vacio el segundo campo.
echo     Las contrasenas no se mostraran ni se conservaran tras el build.
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\create_signing_properties.ps1" -KeyAlias "%NEX_KEY_ALIAS%"
if errorlevel 1 (
  echo [ERROR] No se pudieron preparar las credenciales de firma.
  goto :cleanup_failure
)

echo.
echo [+] Resolviendo dependencias...
if exist "windows\flutter\ephemeral\.plugin_symlinks" (
  echo [+] Limpiando enlaces efimeros de plugins de Flutter...
  rmdir /s /q "windows\flutter\ephemeral\.plugin_symlinks"
)
call flutter pub get
if errorlevel 1 (
  echo [ERROR] Fallo en 'flutter pub get'.
  goto :cleanup_failure
)

echo [+] Generando iconos de NexGESTION CRM...
call flutter pub run flutter_launcher_icons
if errorlevel 1 (
  echo [ERROR] No se pudieron generar los iconos de la aplicacion.
  goto :cleanup_failure
)

if not exist "dist-playstore" mkdir "dist-playstore"
if not exist "dist-apk" mkdir "dist-apk"

echo.
echo [+] Compilando AAB release firmado...
call flutter build appbundle --release --build-name "%NEX_VERSION_NAME%" --build-number "%NEX_BUILD_NUMBER%"
if errorlevel 1 (
  echo [ERROR] Fallo la compilacion del AAB release.
  goto :cleanup_failure
)

copy /Y "build\app\outputs\bundle\release\app-release.aab" "dist-playstore\NexGESTION-CRM-v%NEX_VERSION_NAME%-%NEX_BUILD_NUMBER%.aab" >nul
if errorlevel 1 (
  echo [ERROR] Se genero el bundle pero no se pudo copiar a dist-playstore.
  goto :cleanup_failure
)

echo [+] Compilando APK release firmado para distribucion directa...
call flutter build apk --release --build-name "%NEX_VERSION_NAME%" --build-number "%NEX_BUILD_NUMBER%"
if errorlevel 1 (
  echo [ERROR] Fallo la compilacion del APK release firmado.
  goto :cleanup_failure
)

copy /Y "build\app\outputs\flutter-apk\app-release.apk" "dist-apk\NexGESTION-CRM-v%NEX_VERSION_NAME%-%NEX_BUILD_NUMBER%-release.apk" >nul
if errorlevel 1 (
  echo [ERROR] Se genero el APK pero no se pudo copiar a dist-apk.
  goto :cleanup_failure
)

echo [+] Generando manifiesto publico de version...
set "NEX_MANIFEST_TEMPLATE=nexgestion-version.json.example"
if exist "nexgestion-version.json" set "NEX_MANIFEST_TEMPLATE=nexgestion-version.json"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\generate_version_manifest.ps1" -TemplatePath "%NEX_MANIFEST_TEMPLATE%" -OutputPath "nexgestion-version.json" -VersionName "%NEX_VERSION_NAME%" -BuildNumber %NEX_BUILD_NUMBER% -Platform android
if errorlevel 1 (
  echo [ERROR] No se pudo actualizar nexgestion-version.json.
  goto :cleanup_failure
)
copy /Y "nexgestion-version.json" "dist-playstore\nexgestion-version.json" >nul
if errorlevel 1 (
  echo [ERROR] No se pudo copiar el manifiesto a dist-playstore.
  goto :cleanup_failure
)

call :cleanup_key_properties
echo.
echo ==================================================
echo   AAB FIRMADO GENERADO PARA PLAY STORE
echo   dist-playstore\NexGESTION-CRM-v%NEX_VERSION_NAME%-%NEX_BUILD_NUMBER%.aab
echo   APK FIRMADO PARA INSTALACION DIRECTA
echo   dist-apk\NexGESTION-CRM-v%NEX_VERSION_NAME%-%NEX_BUILD_NUMBER%-release.apk
echo   MANIFIESTO PARA www.nexgestion.es/apps/
echo   dist-playstore\nexgestion-version.json
echo ==================================================
echo.
pause
popd
exit /b 0

:cleanup_failure
call :cleanup_key_properties

:failure
echo.
pause
popd
exit /b 1

:cleanup_key_properties
if not exist "%NEX_KEY_PROPERTIES%" exit /b 0
echo [+] Eliminando credenciales temporales de firma...
powershell -NoProfile -ExecutionPolicy Bypass -Command "$path = '%NEX_KEY_PROPERTIES%'; for ($attempt = 1; $attempt -le 5; $attempt++) { try { Remove-Item -LiteralPath $path -Force -ErrorAction Stop; exit 0 } catch { Start-Sleep -Milliseconds 700 } }; Write-Error 'No se pudo eliminar android/key.properties tras cinco intentos.'; exit 1"
if errorlevel 1 (
  echo [AVISO] No se pudo eliminar %NEX_KEY_PROPERTIES%. Cierra Gradle/Java y eliminalo manualmente.
  exit /b 1
)
exit /b 0
