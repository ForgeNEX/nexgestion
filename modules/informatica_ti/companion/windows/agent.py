#!/usr/bin/env python3
"""
ForgeNEX Monitor Agent
Agente de monitoreo para Windows que reporta métricas del sistema.
"""

import os
import sys
import time
import json
import logging
import sqlite3
import configparser
from datetime import datetime
from pathlib import Path

import requests
import psutil
import platform

# Configuración
VERSION = "2.0.0"
PROTOCOL_VERSION = 1
SETTINGS_FILE = "settings.ini"
CONFIG_FILE = "config.dat"
LEGACY_CONFIG_FILE = "config.json"
CACHE_DB = "cache.db"

# Obtener directorio del ejecutable/script
if getattr(sys, 'frozen', False):
    # Ejecutando como .exe compilado
    APP_DIR = Path(sys.executable).parent
else:
    # Ejecutando como script Python
    APP_DIR = Path(__file__).parent

# Rutas absolutas
SETTINGS_PATH = APP_DIR / SETTINGS_FILE
CONFIG_PATH = APP_DIR / CONFIG_FILE
LEGACY_CONFIG_PATH = APP_DIR / LEGACY_CONFIG_FILE
CACHE_PATH = APP_DIR / CACHE_DB
LOG_PATH = APP_DIR / "agent.log"

# Cargar settings.ini
def load_settings():
    """Carga configuración desde settings.ini"""
    settings = {
        'api_url': 'https://tu-crm.example/api/v1/companion/modules/informatica_ti',
        'pairing_code': '',
        'report_interval': 60,
        'heartbeat_interval': 30,
        'inventory_interval': 3600,
        'debug': False
    }

    if SETTINGS_PATH.exists():
        config = configparser.ConfigParser()
        config.read(SETTINGS_PATH)

        if 'server' in config:
            settings['api_url'] = config.get('server', 'api_url', fallback=settings['api_url']).strip()
            settings['pairing_code'] = config.get('server', 'pairing_code', fallback='').strip()

        if 'agent' in config:
            settings['report_interval'] = config.getint('agent', 'report_interval', fallback=60)
            settings['heartbeat_interval'] = config.getint('agent', 'heartbeat_interval', fallback=30)
            settings['inventory_interval'] = config.getint('agent', 'inventory_interval', fallback=3600)
            settings['debug'] = config.getboolean('agent', 'debug', fallback=False)
    else:
        # No podemos usar logger aquí porque no está inicializado
        print(f"[WARNING] Archivo settings.ini no encontrado en {SETTINGS_PATH}")

    return settings

SETTINGS = load_settings()

# Logging
log_level = logging.DEBUG if SETTINGS['debug'] else logging.INFO
logging.basicConfig(
    level=log_level,
    format='%(asctime)s - %(levelname)s - %(message)s',
    handlers=[
        logging.FileHandler(LOG_PATH),
        logging.StreamHandler()
    ]
)
logger = logging.getLogger(__name__)

def smart_input(prompt=""):
    """Llama a input() solo si hay una terminal interactiva."""
    if sys.stdin and sys.stdin.isatty():
        try:
            import builtins
            return builtins.input(prompt)
        except EOFError:
            return ""
    return ""


class Config:
    """Gestión de configuración del agente."""

    def __init__(self):
        self.config_path = CONFIG_PATH
        self.api_url = SETTINGS['api_url']
        self.device_token = None
        self.device_id = None
        self.report_interval = SETTINGS['report_interval']
        self.heartbeat_interval = SETTINGS['heartbeat_interval']
        self.inventory_interval = SETTINGS['inventory_interval']
        self.load()

    @staticmethod
    def _protect(value: bytes) -> bytes:
        """Protege el token con Windows DPAPI; el agente está diseñado para Windows."""
        if os.name != 'nt':
            return value
        import ctypes
        from ctypes import wintypes

        class DataBlob(ctypes.Structure):
            _fields_ = [('cbData', wintypes.DWORD), ('pbData', ctypes.POINTER(ctypes.c_byte))]

        crypt32 = ctypes.windll.crypt32
        kernel32 = ctypes.windll.kernel32
        source = ctypes.create_string_buffer(value)
        input_blob = DataBlob(len(value), ctypes.cast(source, ctypes.POINTER(ctypes.c_byte)))
        output_blob = DataBlob()
        # Scope de máquina: el agente puede continuar funcionando cuando NSSM
        # lo ejecuta como LocalSystem después del enrolamiento manual.
        if not crypt32.CryptProtectData(ctypes.byref(input_blob), 'ForgeNEX companion token', None, None, None, 0x4, ctypes.byref(output_blob)):
            raise ctypes.WinError()
        try:
            return ctypes.string_at(output_blob.pbData, output_blob.cbData)
        finally:
            kernel32.LocalFree(output_blob.pbData)

    @staticmethod
    def _unprotect(value: bytes) -> bytes:
        if os.name != 'nt':
            return value
        import ctypes
        from ctypes import wintypes

        class DataBlob(ctypes.Structure):
            _fields_ = [('cbData', wintypes.DWORD), ('pbData', ctypes.POINTER(ctypes.c_byte))]

        crypt32 = ctypes.windll.crypt32
        kernel32 = ctypes.windll.kernel32
        source = ctypes.create_string_buffer(value)
        input_blob = DataBlob(len(value), ctypes.cast(source, ctypes.POINTER(ctypes.c_byte)))
        output_blob = DataBlob()
        if not crypt32.CryptUnprotectData(ctypes.byref(input_blob), None, None, None, None, 0, ctypes.byref(output_blob)):
            raise ctypes.WinError()
        try:
            return ctypes.string_at(output_blob.pbData, output_blob.cbData)
        finally:
            kernel32.LocalFree(output_blob.pbData)

    def load(self):
        """Carga la configuración desde el archivo."""
        if self.config_path.exists():
            try:
                data = json.loads(self._unprotect(self.config_path.read_bytes()).decode('utf-8'))
                self.device_token = data.get('device_token')
                self.device_id = data.get('device_id')
            except Exception as e:
                logger.error(f"Error cargando config: {e}")
        elif LEGACY_CONFIG_PATH.exists():
            try:
                data = json.loads(LEGACY_CONFIG_PATH.read_text(encoding='utf-8'))
                self.device_token = data.get('device_token')
                self.device_id = data.get('device_id')
                if self.device_token:
                    self.save()
                    LEGACY_CONFIG_PATH.unlink(missing_ok=True)
                    logger.info("Token migrado a almacenamiento protegido")
            except Exception as e:
                logger.error(f"Error migrando config antigua: {e}")

    def save(self):
        """Guarda la configuración al archivo."""
        try:
            data = json.dumps({
                'device_token': self.device_token,
                'device_id': self.device_id,
                'registered_at': datetime.now().isoformat()
            }).encode('utf-8')
            temporary = self.config_path.with_suffix('.tmp')
            temporary.write_bytes(self._protect(data))
            temporary.replace(self.config_path)
        except Exception as e:
            logger.error(f"Error guardando config: {e}")

    def consume_pairing_code(self):
        """Vacía el pairing local tras un enrolamiento correcto."""
        SETTINGS['pairing_code'] = ''
        if not SETTINGS_PATH.exists():
            return
        try:
            config = configparser.ConfigParser()
            config.read(SETTINGS_PATH)
            if not config.has_section('server'):
                config.add_section('server')
            config.set('server', 'pairing_code', '')
            temporary = SETTINGS_PATH.with_suffix('.tmp')
            with open(temporary, 'w', encoding='utf-8') as handle:
                config.write(handle)
            temporary.replace(SETTINGS_PATH)
        except Exception as e:
            logger.warning(f"No se pudo limpiar pairing_code local: {e}")

    @property
    def is_registered(self):
        return self.device_token is not None


class OfflineCache:
    """Cache SQLite para datos offline."""

    def __init__(self):
        self.db_path = str(CACHE_PATH)
        self.init_db()

    def init_db(self):
        """Inicializa la base de datos."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute('''
            CREATE TABLE IF NOT EXISTS pending_reports (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                data TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ''')
        cursor.execute('''
            CREATE TABLE IF NOT EXISTS pending_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                data TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ''')
        conn.commit()
        conn.close()

    def add_report(self, data: dict):
        """Guarda un reporte para enviar después."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("INSERT INTO pending_reports (data) VALUES (?)", (json.dumps(data),))
        conn.commit()
        conn.close()

    def add_event(self, data: dict):
        """Guarda un evento para enviar después."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("INSERT INTO pending_events (data) VALUES (?)", (json.dumps(data),))
        conn.commit()
        conn.close()

    def get_pending_reports(self, limit=50):
        """Obtiene reportes pendientes."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("SELECT id, data FROM pending_reports ORDER BY id ASC LIMIT ?", (limit,))
        rows = cursor.fetchall()
        conn.close()
        return [(row[0], json.loads(row[1])) for row in rows]

    def get_pending_events(self, limit=100):
        """Obtiene eventos pendientes."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("SELECT id, data FROM pending_events ORDER BY id ASC LIMIT ?", (limit,))
        rows = cursor.fetchall()
        conn.close()
        return [(row[0], json.loads(row[1])) for row in rows]

    def remove_report(self, report_id: int):
        """Elimina un reporte enviado."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("DELETE FROM pending_reports WHERE id = ?", (report_id,))
        conn.commit()
        conn.close()

    def remove_event(self, event_id: int):
        """Elimina un evento enviado."""
        conn = sqlite3.connect(self.db_path)
        cursor = conn.cursor()
        cursor.execute("DELETE FROM pending_events WHERE id = ?", (event_id,))
        conn.commit()
        conn.close()


class SystemCollector:
    """Recopila métricas del sistema."""

    @staticmethod
    def get_system_info() -> dict:
        """Obtiene información del sistema."""
        uname = platform.uname()
        return {
            'hostname': uname.node,
            'os_name': f"{uname.system} {uname.release}",
            'os_version': uname.version,
            'architecture': platform.machine(),
            'cpu_model': platform.processor() or "Unknown",
            'cpu_cores': psutil.cpu_count(logical=False) or psutil.cpu_count(),
            'ram_total_gb': round(psutil.virtual_memory().total / (1024**3), 2),
            'agent_version': VERSION
        }

    @staticmethod
    def get_network_info() -> dict:
        """Obtiene información de red."""
        info = {'ip_local': None, 'mac_address': None}

        # IP local
        try:
            import socket
            s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
            s.connect(("8.8.8.8", 80))
            info['ip_local'] = s.getsockname()[0]
            s.close()
        except:
            pass

        # MAC address
        try:
            for iface, addrs in psutil.net_if_addrs().items():
                for addr in addrs:
                    if addr.family == psutil.AF_LINK:
                        if addr.address and addr.address != '00:00:00:00:00:00':
                            info['mac_address'] = addr.address
                            break
                if info['mac_address']:
                    break
        except:
            pass

        return info

    @staticmethod
    def get_metrics() -> dict:
        """Obtiene métricas actuales del sistema."""
        mem = psutil.virtual_memory()

        metrics = {
            'cpu_percent': psutil.cpu_percent(interval=1),
            'cpu_per_core': psutil.cpu_percent(interval=0.1, percpu=True),
            'ram_percent': mem.percent,
            'ram_used_gb': round(mem.used / (1024**3), 2),
            'uptime_seconds': int(time.time() - psutil.boot_time()),
            'disk_usage': [],
            'top_processes': [],
            'battery': None,
            'network_io': None,
            'connections_count': 0
        }

        # Batería (laptops)
        try:
            battery = psutil.sensors_battery()
            if battery:
                metrics['battery'] = {
                    'percent': battery.percent,
                    'plugged': battery.power_plugged,
                    'seconds_left': battery.secsleft if battery.secsleft != psutil.POWER_TIME_UNLIMITED else None
                }
        except:
            pass

        # Estadísticas de red
        try:
            net_io = psutil.net_io_counters()
            metrics['network_io'] = {
                'bytes_sent': net_io.bytes_sent,
                'bytes_recv': net_io.bytes_recv,
                'packets_sent': net_io.packets_sent,
                'packets_recv': net_io.packets_recv
            }
        except:
            pass

        # Conexiones activas
        try:
            metrics['connections_count'] = len(psutil.net_connections(kind='inet'))
        except:
            pass

        # Discos
        for partition in psutil.disk_partitions():
            try:
                usage = psutil.disk_usage(partition.mountpoint)
                metrics['disk_usage'].append({
                    'device': partition.device,
                    'mount': partition.mountpoint,
                    'total': usage.total,
                    'used': usage.used
                })
            except:
                pass

        # Top procesos
        processes = []
        for proc in psutil.process_iter(['pid', 'name', 'cpu_percent', 'memory_percent']):
            try:
                pinfo = proc.info
                if pinfo['cpu_percent'] is not None:
                    processes.append({
                        'pid': pinfo['pid'],
                        'name': pinfo['name'],
                        'cpu': pinfo['cpu_percent'],
                        'ram': round(pinfo['memory_percent'] or 0, 2)
                    })
            except:
                pass

        # Ordenar por CPU y tomar top 10
        processes.sort(key=lambda x: x['cpu'], reverse=True)
        metrics['top_processes'] = processes[:10]

        return metrics

    @staticmethod
    def get_services() -> list:
        """Obtiene lista de servicios Windows con estado."""
        services = []
        try:
            for service in psutil.win_service_iter():
                try:
                    info = service.as_dict()
                    services.append({
                        'name': info.get('name'),
                        'display_name': info.get('display_name'),
                        'status': info.get('status'),
                        'start_type': info.get('start_type'),
                        'pid': info.get('pid')
                    })
                except:
                    pass
        except:
            pass
        return services

    @staticmethod
    def get_installed_software() -> list:
        """Obtiene software instalado desde el registro de Windows."""
        software = []
        try:
            import winreg
            # Rutas del registro para software instalado
            paths = [
                (winreg.HKEY_LOCAL_MACHINE, r"SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall"),
                (winreg.HKEY_LOCAL_MACHINE, r"SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall"),
                (winreg.HKEY_CURRENT_USER, r"SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall")
            ]

            seen = set()
            for hkey, path in paths:
                try:
                    key = winreg.OpenKey(hkey, path)
                    for i in range(winreg.QueryInfoKey(key)[0]):
                        try:
                            subkey_name = winreg.EnumKey(key, i)
                            subkey = winreg.OpenKey(key, subkey_name)

                            try:
                                name = winreg.QueryValueEx(subkey, "DisplayName")[0]
                                if name and name not in seen:
                                    seen.add(name)
                                    version = ""
                                    publisher = ""
                                    install_date = ""
                                    try:
                                        version = winreg.QueryValueEx(subkey, "DisplayVersion")[0]
                                    except:
                                        pass
                                    try:
                                        publisher = winreg.QueryValueEx(subkey, "Publisher")[0]
                                    except:
                                        pass
                                    try:
                                        install_date = winreg.QueryValueEx(subkey, "InstallDate")[0]
                                    except:
                                        pass

                                    software.append({
                                        'name': name,
                                        'version': version,
                                        'publisher': publisher,
                                        'install_date': install_date
                                    })
                            except:
                                pass
                            winreg.CloseKey(subkey)
                        except:
                            pass
                    winreg.CloseKey(key)
                except:
                    pass
        except:
            pass

        # Ordenar por nombre
        software.sort(key=lambda x: x['name'].lower())
        return software

    @staticmethod
    def get_startup_programs() -> list:
        """Obtiene programas de inicio desde registro y carpeta Startup."""
        programs = []
        try:
            import winreg

            # Registro - HKCU Run
            reg_paths = [
                (winreg.HKEY_CURRENT_USER, r"SOFTWARE\Microsoft\Windows\CurrentVersion\Run"),
                (winreg.HKEY_LOCAL_MACHINE, r"SOFTWARE\Microsoft\Windows\CurrentVersion\Run"),
                (winreg.HKEY_LOCAL_MACHINE, r"SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Run")
            ]

            for hkey, path in reg_paths:
                try:
                    key = winreg.OpenKey(hkey, path)
                    for i in range(winreg.QueryInfoKey(key)[1]):
                        try:
                            name, value, _ = winreg.EnumValue(key, i)
                            programs.append({
                                'name': name,
                                'command': value,
                                'source': 'registry',
                                'location': path
                            })
                        except:
                            pass
                    winreg.CloseKey(key)
                except:
                    pass

            # Carpeta Startup
            startup_paths = [
                os.path.join(os.environ.get('APPDATA', ''), r'Microsoft\Windows\Start Menu\Programs\Startup'),
                os.path.join(os.environ.get('PROGRAMDATA', ''), r'Microsoft\Windows\Start Menu\Programs\Startup')
            ]

            for startup_path in startup_paths:
                if os.path.exists(startup_path):
                    for item in os.listdir(startup_path):
                        if item.endswith(('.lnk', '.exe', '.bat', '.cmd')):
                            programs.append({
                                'name': item,
                                'command': os.path.join(startup_path, item),
                                'source': 'folder',
                                'location': startup_path
                            })
        except:
            pass

        return programs


class ForgeNEXAgent:
    """Agente principal de ForgeNEX Monitor."""

    def __init__(self):
        self.config = Config()
        self.cache = OfflineCache()
        self.collector = SystemCollector()
        self.running = False
        self.online = False

    def _url(self, operation: str) -> str:
        return f"{self.config.api_url.rstrip('/')}/{operation}"

    def _headers(self) -> dict:
        if not self.config.device_token:
            return {'Content-Type': 'application/json'}
        return {
            'Content-Type': 'application/json',
            'X-Device-Token': self.config.device_token
        }

    @staticmethod
    def _response_data(response):
        try:
            body = response.json()
        except ValueError:
            return None, response.text or f"HTTP {response.status_code}"
        if body.get('ok') is True:
            return body.get('data', {}), None
        return None, body.get('message', f"HTTP {response.status_code}")

    def register(self, pairing_code: str) -> bool:
        """Enrola el dispositivo con un pairing temporal de un solo uso."""
        if not pairing_code:
            print("[ERROR] No se proporciono pairing_code")
            logger.error("No se proporciono pairing_code")
            return False

        print(f"[INFO] Registrando dispositivo...")
        print(f"[INFO] Servidor: {self.config.api_url}")
        print("[INFO] Usando pairing temporal de un solo uso")
        logger.info("Registrando dispositivo con pairing temporal")

        system_info = self.collector.get_system_info()
        network_info = self.collector.get_network_info()

        print(f"[INFO] Hostname: {system_info['hostname']}")

        payload = {
            'protocol_version': PROTOCOL_VERSION,
            'pairing_code': pairing_code,
            'device_name': system_info.get('hostname'),
            **system_info,
            **network_info
        }

        try:
            response = requests.post(
                self._url('enroll'),
                json=payload,
                timeout=30
            )

            if response.status_code in (200, 201):
                data, error = self._response_data(response)
                if not isinstance(data, dict) or not data.get('device_token'):
                    logger.error(f"Respuesta de enrolamiento inválida: {error or 'sin token'}")
                    return False
                self.config.device_token = data['device_token']
                self.config.device_id = data['device_id']
                self.config.save()
                self.config.consume_pairing_code()
                print(f"[OK] Dispositivo registrado exitosamente!")
                print(f"[OK] Device ID: {data['device_id']}")
                logger.info(f"Dispositivo registrado. ID: {data['device_id']}")
                return True
            else:
                _, error = self._response_data(response)
                print(f"[ERROR] {error}")
                logger.error(f"Error de enrolamiento: {error}")
                return False

        except requests.exceptions.ConnectionError:
            print(f"[ERROR] No se pudo conectar al servidor")
            print(f"[ERROR] Verifica la URL en settings.ini")
            logger.error("Error de conexion al servidor")
            return False
        except requests.exceptions.RequestException as e:
            print(f"[ERROR] {e}")
            logger.error(f"Error de conexion: {e}")
            return False

    def send_identity(self) -> bool:
        """Actualiza la ficha técnica estable del equipo."""
        if not self.config.is_registered:
            return False
        payload = {
            'protocol_version': PROTOCOL_VERSION,
            **self.collector.get_system_info(),
            **self.collector.get_network_info()
        }
        try:
            response = requests.post(self._url('identity'), headers=self._headers(), json=payload, timeout=15)
            if response.status_code == 200:
                return True
            _, error = self._response_data(response)
            logger.warning(f"Identidad no actualizada: {error}")
            return False
        except requests.exceptions.RequestException as e:
            logger.warning(f"Error actualizando identidad: {e}")
            return False

    def send_heartbeat(self) -> bool:
        """Envía heartbeat al servidor."""
        if not self.config.is_registered:
            return False

        try:
            response = requests.post(
                self._url('heartbeat'),
                headers=self._headers(),
                json={'protocol_version': PROTOCOL_VERSION, 'agent_version': VERSION},
                timeout=10
            )

            if response.status_code == 200:
                data, _ = self._response_data(response)
                data = data if isinstance(data, dict) else {}
                # Actualizar configuración si el servidor la envía
                if 'config' in data:
                    self.config.report_interval = data['config'].get('report_interval_seconds', 60)
                    self.config.heartbeat_interval = data['config'].get('heartbeat_interval_seconds', 30)
                    self.config.inventory_interval = data['config'].get('inventory_interval_seconds', 3600)
                self.online = True
                logger.debug("Heartbeat OK")
                return True
            elif response.status_code in (401, 403):
                logger.warning("Dispositivo no autorizado. Deteniendo agente.")
                print("[!] Token de dispositivo revocado o inválido")
                self.running = False
                return False
            else:
                self.online = False
                logger.warning(f"Heartbeat failed: HTTP {response.status_code}")
                return False

        except requests.exceptions.RequestException as e:
            self.online = False
            logger.warning(f"Heartbeat error: {e}")
            return False

    def send_report(self, metrics: dict) -> bool:
        """Envía reporte de métricas al servidor."""
        if not self.config.is_registered:
            return False

        network_info = self.collector.get_network_info()
        metrics.update({
            'protocol_version': PROTOCOL_VERSION,
            'ip_local': network_info['ip_local'],
            'local_ip': network_info['ip_local'],
            'disks': metrics.get('disk_usage', []),
            'processes': metrics.get('top_processes', []),
            'network': metrics.get('network_io') or {},
            'memory_percent': metrics.get('ram_percent'),
            'memory_used_gb': metrics.get('ram_used_gb'),
            'agent_version': VERSION
        })

        try:
            response = requests.post(
                self._url('telemetry'),
                headers=self._headers(),
                json=metrics,
                timeout=15
            )

            if response.status_code == 200:
                self.online = True
                # Mostrar resumen de métricas
                battery_str = ""
                if metrics.get('battery'):
                    b = metrics['battery']
                    battery_str = f" | Bat: {b['percent']}%{'(AC)' if b['plugged'] else ''}"
                print(f"[OK] CPU: {metrics['cpu_percent']:.1f}% | RAM: {metrics['ram_percent']:.1f}% | Conns: {metrics.get('connections_count', 0)}{battery_str}")
                logger.info(f"Reporte enviado - CPU: {metrics['cpu_percent']:.1f}%, RAM: {metrics['ram_percent']:.1f}%")
                return True
            else:
                self.online = False
                _, error = self._response_data(response)
                print(f"[ERROR] Reporte fallido: {error}")
                logger.error(f"Reporte fallido: {error}")
                return False

        except requests.exceptions.RequestException as e:
            self.online = False
            print(f"[ERROR] Sin conexion al servidor")
            logger.error(f"Error de conexion: {e}")
            return False

    def send_event(self, event_type: str, username: str = None, event_data: dict = None) -> bool:
        """Envía un evento al servidor."""
        if not self.config.is_registered:
            return False

        payload = {
            'protocol_version': PROTOCOL_VERSION,
            'event_type': event_type,
            'timestamp': datetime.now().strftime('%Y-%m-%d %H:%M:%S')
        }
        if username:
            payload['username'] = username
        if event_data:
            payload['event_data'] = event_data

        try:
            response = requests.post(
                self._url('events'),
                headers=self._headers(),
                json=payload,
                timeout=10
            )
            return response.status_code == 200
        except requests.exceptions.RequestException:
            # Guardar para enviar después
            self.cache.add_event(payload)
            return False

    def sync_offline_data(self):
        """Sincroniza datos guardados offline."""
        if not self.online:
            return

        # Sincronizar reportes
        for report_id, data in self.cache.get_pending_reports():
            try:
                if isinstance(data, dict):
                    data.setdefault('protocol_version', PROTOCOL_VERSION)
                response = requests.post(
                    self._url('telemetry'),
                    headers=self._headers(),
                    json=data,
                    timeout=10
                )
                if response.status_code == 200:
                    self.cache.remove_report(report_id)
            except:
                break  # Si falla, dejamos los demás para después

        # Sincronizar eventos
        pending_events = self.cache.get_pending_events()
        if pending_events:
            events_data = [data for _, data in pending_events]
            try:
                response = requests.post(
                    self._url('events'),
                    headers=self._headers(),
                    json={'protocol_version': PROTOCOL_VERSION, 'events': events_data},
                    timeout=15
                )
                if response.status_code == 200:
                    for event_id, _ in pending_events:
                        self.cache.remove_event(event_id)
            except:
                pass

    def send_inventory(self) -> bool:
        """Envía inventario de software/servicios al servidor."""
        if not self.config.is_registered or not self.online:
            return False

        print("[INFO] Recopilando inventario del sistema...")
        logger.info("Recopilando inventario...")

        inventory = {
            'protocol_version': PROTOCOL_VERSION,
            'services': self.collector.get_services(),
            'software': self.collector.get_installed_software(),
            'startup': self.collector.get_startup_programs()
        }

        print(f"[INFO] {len(inventory['services'])} servicios, {len(inventory['software'])} programas, {len(inventory['startup'])} startup")

        try:
            response = requests.post(
                self._url('inventory'),
                headers=self._headers(),
                json=inventory,
                timeout=30
            )

            if response.status_code == 200:
                print("[OK] Inventario enviado")
                logger.info("Inventario enviado correctamente")
                return True
            else:
                logger.warning(f"Inventario fallido: HTTP {response.status_code}")
                return False

        except requests.exceptions.RequestException as e:
            logger.error(f"Error enviando inventario: {e}")
            return False

    def auto_register(self) -> bool:
        """Intenta enrolar automáticamente usando el pairing temporal."""
        pairing_code = SETTINGS.get('pairing_code', '')
        if not pairing_code:
            return False

        logger.info("Intentando enrolamiento automatico...")
        return self.register(pairing_code)

    def run(self):
        """Ejecuta el loop principal del agente."""
        # Enrolamiento inicial si no está registrado y existe pairing temporal.
        if not self.config.is_registered:
            if not self.auto_register():
                logger.error("No se pudo registrar el agente.")
                logger.error("Verifica el pairing_code temporal en settings.ini")
                smart_input("Presiona Enter para salir...")
                sys.exit(1)
                return

        logger.info(f"Iniciando ForgeNEX Agent v{VERSION}")
        logger.info(f"Device ID: {self.config.device_id}")
        logger.info(f"API URL: {self.config.api_url}")

        print(f"[INFO] Device ID: {self.config.device_id}")
        print(f"[INFO] Intervalo reportes: {self.config.report_interval}s")
        print(f"[INFO] Conectando...")
        print("-" * 50)

        self.running = True
        self.send_identity()
        self.send_event('agent_start')

        last_report = 0
        last_heartbeat = 0
        last_sync = 0
        last_inventory = 0

        try:
            while self.running:
                now = time.time()

                # Heartbeat
                if now - last_heartbeat >= self.config.heartbeat_interval:
                    self.send_heartbeat()
                    last_heartbeat = now

                # Reporte de métricas
                if now - last_report >= self.config.report_interval:
                    metrics = self.collector.get_metrics()
                    if not self.send_report(metrics):
                        # Guardar para enviar después si falla
                        self.cache.add_report(metrics)
                        print(f"[CACHE] Reporte guardado offline (total: {len(self.cache.get_pending_reports())})")
                    last_report = now

                # Inventario según la configuración del servidor (o al inicio)
                if now - last_inventory >= self.config.inventory_interval:
                    self.send_inventory()
                    last_inventory = now

                # Sincronizar datos offline cada 5 minutos
                if now - last_sync >= 300 and self.online:
                    pending = len(self.cache.get_pending_reports())
                    if pending > 0:
                        print(f"[SYNC] Enviando {pending} reportes en cache...")
                    self.sync_offline_data()
                    last_sync = now

                time.sleep(5)

        except KeyboardInterrupt:
            print("\n[INFO] Deteniendo agente...")
            logger.info("Deteniendo agente...")

        finally:
            self.send_event('agent_stop')
            print("[INFO] Agente detenido")
            logger.info("Agente detenido")


def main():
    """Punto de entrada principal."""
    print("=" * 50)
    print(f"  ForgeNEX Monitor Agent v{VERSION}")
    print("=" * 50)
    print()

    agent = ForgeNEXAgent()

    if len(sys.argv) > 1:
        if sys.argv[1] == '--register':
            # Enrolamiento manual con pairing temporal o desde settings.ini
            if len(sys.argv) > 2:
                pairing_code = sys.argv[2]
            else:
                pairing_code = SETTINGS.get('pairing_code', '')

            if not pairing_code:
                print("[ERROR] No se proporciono pairing_code")
                print("[INFO] Usa: --register <PAIRING_CODE>")
                print("[INFO] O configura pairing_code en settings.ini")
                smart_input("\nPresiona Enter para salir...")
                return

            if agent.register(pairing_code):
                print("\n[OK] Registro completado.")
                print("[INFO] Ejecuta el agente sin argumentos para iniciar el monitoreo.")
            else:
                print("\n[ERROR] Registro fallido.")
            smart_input("\nPresiona Enter para salir...")
            return

        elif sys.argv[1] == '--status':
            print(f"Settings: {SETTINGS_PATH}")
            print(f"API URL: {SETTINGS['api_url']}")
            print(f"Pairing configurado: {'Si' if SETTINGS.get('pairing_code') else 'No'}")
            print()
            if agent.config.is_registered:
                print("[OK] Agente REGISTRADO")
                print(f"  Device ID: {agent.config.device_id}")
                print(f"  Config: {agent.config.config_path}")
            else:
                print("[!] Agente NO REGISTRADO")
            smart_input("\nPresiona Enter para salir...")
            return

        elif sys.argv[1] == '--version':
            print(f"Version: {VERSION}")
            smart_input("\nPresiona Enter para salir...")
            return

        elif sys.argv[1] == '--help':
            print("Uso:")
            print("  forgenex-agent.exe              Inicia el agente (auto-registro)")
            print("  forgenex-agent.exe --register   Enrola usando pairing_code de settings.ini")
            print("  forgenex-agent.exe --register <PAIRING_CODE>  Enrola con pairing especifico")
            print("  forgenex-agent.exe --status     Muestra estado del agente")
            print("  forgenex-agent.exe --version    Muestra version")
            print("  forgenex-agent.exe --help       Muestra esta ayuda")
            print()
            print("Configuracion:")
            print(f"  {SETTINGS_PATH}")
            smart_input("\nPresiona Enter para salir...")
            return

    # Ejecutar agente (con auto-registro si es necesario)
    agent.run()


if __name__ == '__main__':
    main()
