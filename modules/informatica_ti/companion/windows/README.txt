================================================================
  NEXGESTION INFORMATICA TI COMPANION v2.0.0
  Agente de inventario y telemetria para Windows
================================================================

ARCHIVOS DEL PAQUETE:
---------------------
forgenex-agent.exe    - Agente compilado
settings.ini          - Configuracion temporal de enrolamiento
nssm.exe              - Gestor de servicios
install-service.bat   - Instalar como servicio
uninstall-service.bat - Desinstalar servicio


ENROLAMIENTO:
-------------
1. En IT Mantenimiento del CRM, selecciona un activo sin companion.
2. Pulsa "Descargar pairing" y copia el settings.ini descargado en esta carpeta.
3. Ejecuta forgenex-agent.exe.
4. Tras el enrolamiento, el pairing queda inutilizado y se limpia localmente.

El pairing está ligado a un activo, caduca y solo puede utilizarse una vez.
El token permanente no se guarda en settings.ini: se protege con DPAPI de Windows.


CONFIGURACION (settings.ini):
-----------------------------
[server]
api_url = https://tu-crm.example/api/v1/companion/modules/informatica_ti
pairing_code =

[agent]
report_interval = 60      # Segundos entre reportes
heartbeat_interval = 30   # Segundos entre heartbeats
inventory_interval = 3600 # Segundos entre inventarios
debug = false             # true para logs detallados


INSTALACION COMO SERVICIO:
--------------------------
1. Enrola primero el agente ejecutándolo manualmente.
2. Ejecuta install-service.bat como Administrador.
3. El servicio iniciará automáticamente con Windows.


COMANDOS DEL AGENTE:
--------------------
forgenex-agent.exe --register <PAIRING_CODE>  Enrolamiento manual
forgenex-agent.exe                            Inicia el monitoreo
forgenex-agent.exe --status                   Ver estado del agente
forgenex-agent.exe --version                  Ver versión
forgenex-agent.exe --help                     Ver ayuda


ARCHIVOS GENERADOS:
-------------------
config.dat          - Token protegido por DPAPI (NO BORRAR)
cache.db            - Cache de datos offline
agent.log           - Registro de actividad
service-stdout.log  - Salida del servicio
service-stderr.log  - Errores del servicio


DATOS RECOPILADOS:
------------------
Métricas:
- CPU, RAM, discos y uptime
- IP local y arquitectura del sistema
- Batería, red y conexiones activas
- Procesos principales

Inventario:
- Servicios de Windows
- Software instalado
- Programas de inicio


SOLUCION DE PROBLEMAS:
----------------------
1. Verifica api_url y que el pairing no haya caducado.
2. Revisa agent.log, service-stderr.log y la conectividad HTTPS.
3. Si el token fue revocado, genera un nuevo pairing desde el CRM.


HISTORIAL DE VERSIONES:
-----------------------
v2.0.0 (2026)
- Pairing de un solo uso generado por NEXGestion.
- Token protegido con DPAPI de Windows.
- API companion modular de Informatica TI.
- Sin consulta de IP pública.

v1.2.0 (2025)
- Métricas de CPU, RAM, discos, batería, red e inventario Windows.


================================================================
(c) ForgeNEX - https://forgenex.com
================================================================
