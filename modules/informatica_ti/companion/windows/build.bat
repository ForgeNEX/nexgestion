@echo off
echo ========================================
echo  ForgeNEX Agent - Build Script
echo ========================================
echo.

:: Verificar Python
python --version >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Python no esta instalado o no esta en el PATH
    pause
    exit /b 1
)

:: Crear entorno virtual si no existe
if not exist "venv" (
    echo [1/5] Creando entorno virtual...
    python -m venv venv
)

:: Activar entorno virtual
echo [2/5] Activando entorno virtual...
call venv\Scripts\activate.bat

:: Instalar dependencias
echo [3/5] Instalando dependencias...
pip install -r requirements.txt --quiet

:: Compilar con PyInstaller
echo [4/5] Compilando ejecutable...
pyinstaller --onefile ^
    --name forgenex-agent ^
    --console ^
    --hidden-import psutil ^
    --hidden-import requests ^
    --hidden-import configparser ^
    agent.py

:: Copiar archivos adicionales a dist
echo [5/5] Copiando archivos de configuracion...
if exist "dist\forgenex-agent.exe" (
    copy /Y settings.ini dist\
    copy /Y install-service.bat dist\
    copy /Y uninstall-service.bat dist\
    copy /Y README.txt dist\
)

echo.
echo ========================================
if exist "dist\forgenex-agent.exe" (
    echo  BUILD EXITOSO
    echo.
    echo  Archivos en dist\:
    echo    - forgenex-agent.exe
    echo    - settings.ini (EDITAR antes de usar)
    echo    - install-service.bat
    echo    - uninstall-service.bat
    echo    - README.txt
    echo.
    echo  NOTA: Descarga nssm.exe de https://nssm.cc/download
    echo        y copialo a dist\ para instalar como servicio.
) else (
    echo  BUILD FALLIDO
)
echo ========================================
pause
