@echo off
:: ============================================
:: NEXGestion Informatica TI Companion - Instalador de Servicio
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
echo  ForgeNEX Agent - Instalador de Servicio
echo ============================================
echo.

:: Obtener directorio actual
set "AGENT_DIR=%~dp0"
:: Quitar barra final si existe
if "%AGENT_DIR:~-1%"=="\" set "AGENT_DIR=%AGENT_DIR:~0,-1%"

set "AGENT_EXE=%AGENT_DIR%\forgenex-agent.exe"
set "NSSM_EXE=%AGENT_DIR%\nssm.exe"
set "SERVICE_NAME=ForgeNEXAgent"

:: Verificar que existe el ejecutable
if not exist "%AGENT_EXE%" (
    echo [ERROR] No se encontro forgenex-agent.exe
    echo Asegurate de compilar el agente primero con build.bat
    pause
    exit /b 1
)

:: Verificar registro previo
if not exist "%AGENT_DIR%\config.dat" (
    echo [INFO] El agente no parece estar registrado.
    echo [INFO] Intentando registro automatico con settings.ini...
    "%AGENT_EXE%" --register
    if errorlevel 1 (
        echo.
        echo [ERROR] No se pudo registrar el agente automaticamente.
        echo Asegurate de copiar un settings.ini con pairing_code valido
        echo O registra manualmente: forgenex-agent.exe --register PAIRING_CODE
        echo.
        pause
        exit /b 1
    )
)

:: Verificar que existe NSSM
if not exist "%NSSM_EXE%" (
    echo [ERROR] No se encontro nssm.exe
    echo.
    echo Descarga NSSM desde: https://nssm.cc/download
    echo Extrae nssm.exe en esta carpeta y vuelve a ejecutar.
    echo.
    pause
    exit /b 1
)

:: Verificar si el servicio ya existe
sc query %SERVICE_NAME% >nul 2>&1
if %errorLevel% equ 0 (
    echo [INFO] El servicio ya existe. Deteniendo...
    "%NSSM_EXE%" stop %SERVICE_NAME% >nul 2>&1
    "%NSSM_EXE%" remove %SERVICE_NAME% confirm >nul 2>&1
    timeout /t 2 >nul
)

echo [1/4] Instalando servicio...
"%NSSM_EXE%" install %SERVICE_NAME% "%AGENT_EXE%"

echo [2/4] Configurando servicio...
:: Directorio de trabajo
"%NSSM_EXE%" set %SERVICE_NAME% AppDirectory "%AGENT_DIR%"

:: Descripcion
"%NSSM_EXE%" set %SERVICE_NAME% Description "ForgeNEX Monitor Agent - Monitoreo de sistema"

:: Iniciar automaticamente
"%NSSM_EXE%" set %SERVICE_NAME% Start SERVICE_AUTO_START

:: Reiniciar en caso de fallo
"%NSSM_EXE%" set %SERVICE_NAME% AppRestartDelay 5000

:: Redirigir stdout y stderr a logs
"%NSSM_EXE%" set %SERVICE_NAME% AppStdout "%AGENT_DIR%service-stdout.log"
"%NSSM_EXE%" set %SERVICE_NAME% AppStderr "%AGENT_DIR%service-stderr.log"

:: Rotar logs
"%NSSM_EXE%" set %SERVICE_NAME% AppRotateFiles 1
"%NSSM_EXE%" set %SERVICE_NAME% AppRotateBytes 1048576

echo [3/4] Iniciando servicio...
"%NSSM_EXE%" start %SERVICE_NAME%

echo [4/4] Verificando estado...
timeout /t 2 >nul
sc query %SERVICE_NAME% | findstr "RUNNING" >nul
if %errorLevel% equ 0 (
    echo.
    echo ============================================
    echo  INSTALACION EXITOSA
    echo ============================================
    echo  Servicio: %SERVICE_NAME%
    echo  Estado: EJECUTANDO
    echo  Directorio: %AGENT_DIR%
    echo.
    echo  Para ver el estado: sc query %SERVICE_NAME%
    echo  Para detener: net stop %SERVICE_NAME%
    echo  Para iniciar: net start %SERVICE_NAME%
    echo ============================================
) else (
    echo.
    echo [ADVERTENCIA] El servicio se instalo pero puede no estar ejecutando.
    echo Verifica que el agente este registrado con un pairing valido.
    echo.
    echo Ejecuta manualmente para ver errores:
    echo   %AGENT_EXE% --status
    echo.
)

pause
