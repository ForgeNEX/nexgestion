@echo off
setlocal
pushd "%~dp0"
if errorlevel 1 exit /b %errorlevel%

for /f "usebackq delims=" %%V in (`python .\docker\bump_app_version.py`) do set "BUILD_APP_VERSION=%%V"
if errorlevel 1 goto :fail
echo APP_VERSION=%BUILD_APP_VERSION%

python .\docker\sync_tenant_env_template.py
if errorlevel 1 goto :fail

python .\docker\prepare_allowed_modules.py
if errorlevel 1 goto :fail

python .\docker\export_module_catalog.py
if errorlevel 1 goto :fail

docker buildx build --platform linux/amd64,linux/arm64 -t git.forgenex.com/productos/nexgestion:latest --pull --no-cache --push .
if errorlevel 1 goto :fail

popd
endlocal
exit /b 0

:fail
set "BUILD_ERROR=%errorlevel%"
popd
endlocal
exit /b %BUILD_ERROR%

:: Antes se publicaba en Docker Hub y en el Forgejo del homelab.

:: docker login git.forgenex.com
:: docker pull git.forgenex.com/productos/nexgestion:latest
:: image: git.forgenex.com/productos/nexgestion:latest
