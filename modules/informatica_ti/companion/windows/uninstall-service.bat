@echo off
:: ============================================
:: ForgeNEX Agent - Desinstalador de Servicio
:: Requiere ejecutar como Administrador
:: ============================================

:: Verificar permisos de administrador
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo [ERROR] Este script requiere permisos de Administrador.
    echo Haz clic derecho y selecciona "Ejecutar como administrador"
    pause
    exit /b 1
)

echo ============================================
echo  ForgeNEX Agent - Desinstalador de Servicio
echo ============================================
echo.

set "AGENT_DIR=%~dp0"
set "NSSM_EXE=%AGENT_DIR%nssm.exe"
set "SERVICE_NAME=ForgeNEXAgent"

:: Verificar que existe NSSM
if not exist "%NSSM_EXE%" (
    echo [ERROR] No se encontro nssm.exe
    echo Intentando con sc.exe...

    sc query %SERVICE_NAME% >nul 2>&1
    if %errorLevel% equ 0 (
        echo Deteniendo servicio...
        sc stop %SERVICE_NAME% >nul 2>&1
        timeout /t 3 >nul
        echo Eliminando servicio...
        sc delete %SERVICE_NAME%
    ) else (
        echo El servicio no existe.
    )
    pause
    exit /b
)

:: Verificar si el servicio existe
sc query %SERVICE_NAME% >nul 2>&1
if %errorLevel% neq 0 (
    echo [INFO] El servicio %SERVICE_NAME% no esta instalado.
    pause
    exit /b 0
)

echo [1/3] Deteniendo servicio...
"%NSSM_EXE%" stop %SERVICE_NAME% >nul 2>&1
timeout /t 3 >nul

echo [2/3] Eliminando servicio...
"%NSSM_EXE%" remove %SERVICE_NAME% confirm

echo [3/3] Verificando...
timeout /t 2 >nul
sc query %SERVICE_NAME% >nul 2>&1
if %errorLevel% neq 0 (
    echo.
    echo ============================================
    echo  DESINSTALACION EXITOSA
    echo ============================================
    echo  El servicio %SERVICE_NAME% ha sido eliminado.
    echo.
    echo  Los archivos del agente permanecen en:
    echo  %AGENT_DIR%
    echo.
    echo  Para eliminar completamente, borra la carpeta.
    echo ============================================
) else (
    echo [ERROR] No se pudo eliminar el servicio completamente.
    echo Intenta reiniciar el equipo y ejecutar de nuevo.
)

pause
