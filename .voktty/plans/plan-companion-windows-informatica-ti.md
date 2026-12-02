# Plan: Companion Windows para Informatica TI

Estado: `en_revisión`

Fecha de análisis: `2026-08-04`

## Objetivo

Incorporar al módulo externo `informatica_ti` un companion de Windows que permita registrar ordenadores gestionados, rellenar automáticamente su ficha técnica y mantener disponible su inventario y estado operativo desde NEXGestion.

El resultado debe conservar una aplicación Windows instalable y ejecutable como servicio, pero el servidor de NEXGestion será la fuente de verdad de la relación:

```text
cliente CRM
  └── activo TI (mod_it_assets)
        └── dispositivo companion
              ├── identidad e inventario actual
              ├── snapshots de salud
              └── eventos y alertas
```

## Decisión inicial

### Reutilizar/adaptar, no reescribir desde cero

El agente de `forgenex/panel/forgenex-agent` ya resuelve una parte costosa y específica de Windows:

- recopilación con `psutil` de CPU, RAM, discos, uptime, batería, red y procesos;
- lectura del registro de Windows para software instalado y programas de inicio;
- enumeración de servicios Windows;
- registro inicial y token de dispositivo;
- heartbeat independiente;
- caché SQLite offline de reportes y eventos;
- compilación PyInstaller y ejecución como servicio mediante NSSM.

Se reutilizarán sus piezas de recopilación, caché, configuración, build y servicio como base técnica. La adaptación debe separar el recolector del transporte y sustituir el protocolo acoplado a `monitor_*` por el contrato de companion de NEXGestion.

No se trasladarán tal cual:

- las tablas `monitor_groups`, `monitor_keys`, `monitor_devices` y relacionadas;
- la key de grupo reutilizable como mecanismo principal de enrolamiento;
- los endpoints físicos de `forgenex/panel/api/v1/monitor/`;
- el panel administrativo de monitor del proyecto ForgeNEX;
- la lógica de alertas basada solo en umbrales fijos;
- el CORS abierto y los tokens persistidos en claro.

### Componer con el módulo existente

`informatica_ti` ya tiene el modelo adecuado para el inventario funcional: `mod_it_assets` vinculado obligatoriamente a `clients`, además de mantenimiento, intervenciones e incidencias. El ordenador será un tipo de activo TI gestionado, no una entidad paralela de cliente ni un segundo inventario desconectado.

La telemetría frecuente no debe sobrecargar `mod_it_assets`. Se añadirán tablas propias del módulo para identidad del dispositivo, último inventario, snapshots retenibles y eventos, enlazadas a `asset_id`.

### API separada del plano agentic

El companion no es un agente IA. `agent_api` seguirá sirviendo para que agentes autorizados consulten el módulo, pero el dispositivo Windows usará un contrato de integración de companion dentro de `/api/v1`, con autenticación propia de dispositivo y alcance explícito.

La forma propuesta es una capacidad transversal mínima del core, pendiente de cerrar en la fase de contrato:

```text
/api/v1/companion/modules/{slug}/{operation}
```

El core será dueño del despacho, límites, correlación, auditoría y validación común. `informatica_ti` será dueño del adaptador, las reglas de vinculación y la persistencia TI. No se expondrá `router.php` como pseudo-API.

## Hallazgos del agente de ForgeNEX

### Flujo actual

1. Lee `settings.ini` desde la carpeta del ejecutable.
2. Si no existe `config.json`, usa `activation_key` para registrarse.
3. El servidor devuelve `device_token` y `device_id`, que se guardan localmente.
4. En el bucle principal:
   - envía heartbeat cada 30 segundos;
   - envía métricas cada 60 segundos;
   - envía inventario cada 10 minutos en el código actual;
   - sincroniza reportes y eventos offline cada 5 minutos.
5. El servicio Windows lo ejecuta NSSM y redirige stdout/stderr a ficheros locales.

### Piezas aprovechables

- `SystemCollector` es la parte más valiosa y puede convertirse en una librería testeable.
- `OfflineCache` cubre una condición real de instalaciones con conectividad intermitente.
- `Config` y el uso de rutas relativas a la carpeta del ejecutable son adecuados para un paquete portable.
- El build PyInstaller es suficiente para una primera distribución interna.
- El instalador/desinstalador NSSM permite conservar la operación sin añadir una UI de escritorio prematura.

### Riesgos y divergencias detectados

- `agent.py` concentra configuración, recopilación, transporte, persistencia y CLI en un único archivo de 895 líneas.
- El README afirma inventario cada hora, mientras el código lo envía cada 10 minutos.
- La key reutilizable por grupo aumenta el impacto de una filtración y no identifica por sí sola el activo destino.
- Los endpoints del panel admiten CORS `*` y guardan el token del dispositivo directamente.
- El registro reconecta por hostname/MAC, una identidad insuficiente para cambios de placa, clonados o equipos con MAC ausente.
- Los reportes offline pueden crecer sin política de retención o límite local.
- La consulta de IP pública a un tercero se realiza durante la recopilación de red y puede repetirse en cada reporte.
- Hay bloques `except: pass` que silencian fallos de inventario y hacen difícil distinguir “dato no disponible” de “error de permisos”.
- No hay contrato de versión de payload, idempotencia de ingestión, rotación de credenciales ni pruebas automatizadas del protocolo.
- El panel mantiene una separación `monitor_*` propia y no reutilizable directamente por el módulo TI de NEXGestion.

## Diseño funcional propuesto

### Enrolamiento

Desde `IT Mantenimiento`, un usuario con permiso de gestión podrá:

1. crear o seleccionar un activo de tipo ordenador;
2. generar un código de emparejamiento de un solo uso, con caducidad y alcance a cliente/activo;
3. descargar o copiar la configuración mínima para el instalador;
4. instalar el companion y ejecutar el enrolamiento en el equipo;
5. recibir confirmación del dispositivo y sus datos básicos;
6. revisar y corregir manualmente nombre, ubicación y otros datos funcionales.

El código de emparejamiento no será la credencial operativa. Tras el enrolamiento se emitirá un token de dispositivo único, revocable y rotatable. El servidor conservará solo un hash del token; el valor utilizable permanecerá en el equipo.

La primera versión debe exigir un activo/cliente destino para evitar inventario huérfano. Podrá estudiarse después un modo “descubrir y asignar” si la operativa real lo necesita.

### Datos que el companion enviará

Separar tres niveles para no mezclar ficha técnica con series de métricas:

- **Identidad del activo:** hostname, sistema operativo, arquitectura, CPU, núcleos, RAM, versión del companion, número de serie si puede obtenerse y MAC normalizada.
- **Inventario actual:** software instalado, servicios Windows y programas de inicio. Se conservará un snapshot actual y un historial acotado de cambios/resúmenes.
- **Salud operativa:** CPU, RAM, discos, uptime, batería, red y conexiones. Se conservará el último estado y snapshots con retención configurable; no se almacenará cada dato indefinidamente.

El proceso no ejecutará comandos remotos, no leerá contraseñas y no subirá el contenido de archivos. La recopilación será de solo lectura en el equipo.

### Superficie del módulo

Se extenderá `IT Mantenimiento` antes de crear una pantalla paralela:

- ordenador/activo enlazado al companion;
- estado online/offline y último contacto;
- versión del companion;
- última actualización de inventario;
- acceso al inventario y a los últimos snapshots;
- acción para emparejar, revocar, rotar y volver a solicitar inventario;
- acceso contextual desde la ficha del cliente;
- posibilidad de convertir una anomalía en incidencia o tarea usando capacidades core.

Los KPIs del dashboard TI podrán añadirse después, cuando exista una señal operativa estable. No se creará un dashboard propio del módulo.

## Contrato API pendiente de implementar

Las rutas exactas quedan sujetas a revisión del contrato antes de convertirse en URLs externas. La propuesta mínima es:

| Operación | Método | Propósito |
|---|---:|---|
| `enroll` | POST | canjear código de emparejamiento y recibir token de dispositivo |
| `heartbeat` | POST | actualizar presencia y recibir configuración no sensible |
| `identity` | POST | completar o actualizar identidad del equipo |
| `telemetry` | POST | recibir snapshot de salud |
| `inventory` | POST | reemplazar inventario actual de software/servicios/startup |
| `events` | POST | registrar arranque, parada y anomalías normalizadas |
| `config` | GET | obtener intervalos y flags permitidos para ese dispositivo |
| `revoke` | POST staff | revocar o rotar desde el CRM; no accesible al dispositivo |

Controles obligatorios:

- HTTPS y autenticación de dispositivo después del enrolamiento;
- código de enrolamiento de un solo uso, expiración y alcance a tenant/cliente/activo;
- hash del token en servidor, revocación y rotación;
- rate limit por dispositivo y límites de tamaño de payload;
- validación estricta de tipos, rangos y versión de payload;
- `X-Request-Id`, `X-Correlation-Id` e `Idempotency-Key` donde corresponda;
- auditoría de enrolamiento, cambios de identidad, revocación e ingestión relevante;
- respuestas sin mensajes SQL ni secretos;
- sin CORS abierto para el companion;
- backoff exponencial y jitter en el cliente;
- rechazo o cuarentena de inventarios con datos imposibles, excesivos o malformados.

La API de lectura para agentes IA podrá publicarse posteriormente mediante `agent_api` y `read_models` del módulo, reutilizando los mismos servicios de lectura, pero no debe ser el canal de escritura del companion.

## Modelo de datos inicial del módulo

La forma concreta se cerrará con el contrato y la política de retención, pero el plan parte de estas entidades:

- `mod_it_assets`: se conserva como identidad funcional y vínculo a `clients`; se ampliará solo con campos estables que sean realmente útiles para cualquier activo.
- `mod_it_companion_devices`: un dispositivo por instalación lógica, con `asset_id`, identificadores normalizados, token hash, versión, estado, último contacto y timestamps de revocación/rotación.
- `mod_it_companion_pairings`: códigos de enrolamiento de un solo uso, hash, expiración, usuario creador, cliente/activo y consumo.
- `mod_it_companion_inventory`: último snapshot de software/servicios/startup, contadores, hash de contenido y `updated_at`.
- `mod_it_companion_snapshots`: snapshots de salud con campos principales y JSON acotado para listas variables como discos/procesos.
- `mod_it_companion_events`: eventos normalizados con severidad, payload limitado y fecha del dispositivo/servidor.

La migración deberá existir para MySQL y SQLite, ser idempotente y respetar el contrato de datos de NEXGestion. Las tablas no se crearán desde la vista en producción salvo el patrón de bootstrap transitorio que el módulo ya use y que se decida retirar durante este trabajo.

## Fases de ejecución

### Fase 0 — Contrato y prueba de viabilidad

- Confirmar que el módulo activo y su instalación actual soportan el flujo `cliente → activo → dispositivo`.
- Cerrar si la capacidad transversal se denominará `companion_api` o `integration_api`.
- Definir namespace API, audiencia contractual, scopes, sobre de respuesta, versionado de payload y política de retención.
- Definir si se añade un dispatcher genérico de companions en el core o un adaptador mínimo especializado que pueda generalizarse después.
- Inventariar contratos externos antes de fijar URLs.

**Salida:** contrato aprobado y lista exacta de archivos/core surfaces que deben cambiar.

### Fase 1 — Modelo TI y enrolamiento seguro

- Crear migraciones MySQL/SQLite para pairing, dispositivos, inventario, snapshots y eventos.
- Añadir servicios/helpers de dominio dentro de `modules/informatica_ti/` para enrolar, autenticar, vincular, rotar y revocar.
- Implementar la superficie staff de generación/gestión de pairing y estado del dispositivo.
- Añadir permisos finos: como mínimo `it_mantenimiento.ver`, `it_mantenimiento.gestionar`, `it_companion_ver` y `it_companion_gestionar`; validar su compatibilidad con el manifiesto real.
- Añadir pruebas de tenant, cliente/activo, token, expiración, revocación y permisos.

**Salida:** un ordenador puede quedar preparado para instalar el companion sin recibir todavía telemetría real.

### Fase 2 — API de companion en NEXGestion

- Implementar el dispatcher/contrato core acordado en la fase 0.
- Mantener la autenticación común, rate limit, auditoría, correlación e idempotencia en el core.
- Delegar las operaciones TI al adaptador del módulo, sin acceder desde el core a tablas `mod_it_*`.
- Documentar OpenAPI, catálogo de audiencia, scopes y capacidades.
- Probar registro, heartbeat, ingestión, token inválido, dispositivo revocado, payload grande, replay y tenant equivocado.

**Salida:** API ejecutable contra SQLite de pruebas y contrato auditado.

### Fase 3 — Adaptación del agente Windows

- Copiar la base del agente a la ubicación de companion acordada para el paquete del módulo, conservando trazabilidad con el origen ForgeNEX.
- Separar en módulos: configuración, cliente HTTP, caché offline, collectors Windows, scheduler y CLI.
- Sustituir `activation_key` reutilizable por configuración de pairing y token de dispositivo.
- Implementar versionado de payload, timeout, backoff, jitter, cola limitada y reintentos seguros.
- Mantener `--register`, `--status`, `--version`, `--help` y ejecución sin argumentos para servicio.
- Mantener NSSM en la primera entrega si simplifica la instalación; evaluar instalador firmado después.
- Eliminar la consulta de IP pública por defecto o convertirla en opción explícita de privacidad.
- Registrar errores estructurados y estados de dato no disponible sin silenciar excepciones relevantes.

**Salida:** ejecutable Windows que puede enrolarse, funcionar offline y reanudar el envío contra un tenant de desarrollo.

### Fase 4 — Inventario y ficha de ordenador

- Enviar identidad tras el enrolamiento y actualizar `mod_it_assets` únicamente con campos estables y permitidos.
- Enviar inventario con hash de contenido para evitar escrituras innecesarias.
- Mostrar software, servicios, startup y fecha de actualización desde `IT Mantenimiento`.
- Mostrar la relación desde el panel contextual del cliente.
- Añadir acción para crear una incidencia o tarea desde una anomalía, usando los contratos core existentes.

**Salida:** un técnico puede instalar el companion y ver/rellenar la ficha del ordenador desde NEXGestion.

### Fase 5 — Salud, eventos y retención

- Persistir último estado online/offline y snapshots acotados.
- Definir reglas de “offline” por ausencia de heartbeat, evitando alertas duplicadas.
- Normalizar alertas locales del agente y permitir su proyección a incidencia/tarea/notificación cuando exista regla explícita.
- Añadir limpieza/retención de snapshots, eventos e inventario histórico mediante el scheduler existente.
- Incorporar métricas al dashboard solo después de validar volumen y coste.

**Salida:** monitorización operativa útil, con datos retenidos de forma controlada y sin convertir el módulo en un sistema RMM completo.

### Fase 6 — Distribución y operación

- Build reproducible PyInstaller para x64; revisar ARM64 solo si hay demanda real.
- No versionar secretos, pairing codes ni tokens en el paquete.
- Generar paquete con `settings.example.ini`, ejecutable, scripts de servicio y documentación.
- Firmar el ejecutable/instalador si existe certificado disponible.
- Documentar actualización, desinstalación, rotación, revocación, recuperación offline y diagnóstico.
- Añadir smoke real en un Windows de pruebas y una prueba de instalación/servicio limpia.

**Salida:** paquete distribuible y procedimiento operativo aprobado.

## Pruebas y criterios de aceptación

### Servidor

- migraciones limpias en MySQL y SQLite;
- permisos y aislamiento por tenant/cliente/activo;
- enrolamiento de un solo uso y rechazo de replay;
- tokens revocados/rotados rechazados;
- heartbeat que actualiza presencia sin crear duplicados;
- inventario idempotente por hash;
- snapshots y eventos validados y limitados;
- auditoría y correlación presentes;
- OpenAPI y auditoría de contratos sin rutas nuevas sin documentar;
- lint PHP, tests del módulo y regresión de módulos existentes.

### Windows

- primera instalación y enrolamiento;
- ejecución manual y como servicio NSSM;
- reinicio de Windows;
- ausencia de red y sincronización posterior;
- token inválido/revocado;
- actualización de configuración desde heartbeat;
- recopilación sin privilegios cuando sea posible y mensajes claros cuando una fuente requiera permisos;
- desinstalación sin borrar por accidente datos del servidor;
- logs con rotación y sin secretos.

### Producto

- el equipo aparece bajo el cliente y activo correctos;
- la ficha se completa con identidad e inventario sin duplicar activos ante reintentos;
- el técnico puede ver último contacto, inventario y estado;
- las incidencias/tareas derivadas conservan vínculo al cliente y activo;
- no se expone una pantalla `monitor` separada ni se duplican clientes/empresas del panel ForgeNEX.

## Documentación que se actualizará durante la implementación

- `modules/informatica_ti/README.md`: entidades, companion, permisos, vistas y contrato estable.
- `modules/informatica_ti/CHANGELOG.md`: hitos y compatibilidad de migraciones/paquetes.
- `modules/informatica_ti/BITACORA.md`: siguiente paso exacto de cada sesión.
- `.voktty/domains/RUTAS_CONTRATOS.md`: solo si se fijan URLs nuevas.
- `.voktty/domains/API.md` y `docs/api/CONTRATOS_SUPERFICIES.md`: audiencia, scopes y OpenAPI.
- `.voktty/architecture/MAPA_TECNICO.md`: nuevas entradas, dispatcher, adaptador y companion.
- `.voktty/architecture/FRAMEWORK.md` y `REGISTRO_CAPACIDADES.md`: solo si la API de companion se generaliza como capacidad reutilizable.
- documentación del companion junto al paquete Windows: instalación, privacidad, permisos y diagnóstico.

## Decisiones abiertas antes de implementar

1. ¿El flujo operativo siempre seleccionará cliente y activo antes de generar pairing, o se necesita modo “descubrir y asignar”?
2. ¿Qué retención inicial se acepta para snapshots, eventos e inventarios históricos?
3. ¿La primera versión debe enviar procesos/conexiones o basta con identidad, inventario y salud resumida?
4. ¿Se dispone de certificado para firmar ejecutable/instalador Windows?
5. ¿La API de companion debe nacer como capacidad reutilizable del core desde el primer commit o como adaptador mínimo con contrato preparado para generalizar?

## Siguiente paso exacto

Revisar y aprobar la Fase 0, especialmente el modelo de autenticación de dispositivos y el namespace API. No comenzar todavía la copia ni la adaptación del agente: primero debe quedar cerrado el contrato servidor que evitará trasladar el acoplamiento `monitor_*` del panel a NEXGestion.
