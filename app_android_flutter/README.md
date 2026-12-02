# ForgeNEX Mobile (Flutter)

Base nueva de app movil Flutter para Android e iOS con acceso simple al ecosistema CRM:

- correo y contrasena
- destinos CRM configurables (`tenant.nexgestion.es` o URL completa)
- escaneo QR para configurar el tenant sin teclear su URL
- sesion persistente
- shell staff inicial con:
  - tareas
  - notas
  - tickets
  - agenda
  - tickets y respuestas de formularios con estados legibles y enlaces accionables
- shell portal cliente inicial con:
  - resumen de soporte y próximas reuniones
  - listado de tickets propios
  - conocimiento compartido por el equipo
  - conversaciones compartidas con el equipo
  - presupuestos vinculados al cliente
- notificaciones FCM para el perfil staff: tareas, tickets, agenda, automatizaciones y módulos que emitan el evento core de push.

La UX expone solo tenant + credenciales. La capa API queda oculta al usuario.

## Estructura actual

- `lib/main.dart`
  - entry point Flutter.
- `lib/app/app.dart`
  - `MaterialApp` raiz.
- `lib/core/models/crm_destination.dart`
  - modelo de destino CRM guardado localmente.
- `lib/core/models/tenant_qr_config.dart`
  - parser del contrato no sensible `nexgestion.tenant-config` compartido por el CRM.
- `lib/core/models/session_data.dart`
  - modelo de sesion persistida por destino.
- `lib/core/services/destination_store.dart`
  - destinos configurados y destino activo, sin credenciales.
- `lib/core/services/session_store.dart`
  - limpia sesiones y PIN antiguos; conserva una sesión validada durante siete
    días para lectura offline cuando la persona optó por recordar credenciales.
- `lib/core/services/saved_credentials_store.dart`
  - usuario y contraseña opcionales por destino en almacenamiento seguro;
    nunca guarda el OTP. La sesión offline se guarda aparte y cifrada.
- `lib/core/services/mobile_connection_service.dart`
  - revalidación online/offline y sincronización no bloqueante de la outbox al
    recuperar conectividad; el shell comprueba la red en segundo plano al
    volver a primer plano y cada 15 segundos, sin recargar la vista activa.
- `lib/core/services/cached_collection_store.dart`
  - snapshots de lectura cifrados por tenant, audiencia y usuario, persistentes
    también tras cerrar el proceso en Android. Caducan a los siete días; se
    limitan a 256 KiB por snapshot y 48 entradas en memoria.
- `lib/core/services/staff_members_repository.dart` y
  `lib/features/finance/finance_composer.dart`
  - catálogos de usuarios y esquemas de formularios reutilizan su último
    snapshot cuando una conexión transitoria no está disponible.
- `lib/core/services/mobile_attachment_reader.dart`
  - valida el límite API de 8 MB antes de leer fotos o documentos en memoria.
- `lib/core/widgets/mutation_outbox_status.dart`
  - estado visible de cambios pendientes, errores que requieren revisión y
    reintento o descarte local confirmado.
- `lib/core/models/local_mutation_state.dart`
  - estado común de una alta local, con fecha, intentos y error visible
    sanitizado para Tareas, Notas y Presupuestos.
- `lib/core/widgets/cached_data_notice.dart`
  - aviso reutilizable con la fecha real del snapshot mostrado sin conexión.
- `lib/core/network/crm_api.dart`
  - login staff/portal, validación de sesión y carga de colecciones.
- `lib/core/theme/app_theme.dart`
  - tema visual base oscuro.
- `lib/core/widgets/actionable_text.dart`
  - enlaces web, correos y teléfonos detectados dentro de la información mostrada.
- `lib/features/bootstrap/bootstrap_gate.dart`
  - limpia sesiones antiguas y borradores en texto claro, y abre el acceso por
    credenciales en cada arranque.
- `lib/features/auth/login_screen.dart`
  - acceso por correo/contraseña, OTP cuando el CRM lo exige, opción de
    recordar credenciales y enlace al onboarding del panel ForgeNEX.
- `lib/features/auth/destination_settings_screen.dart`
  - gestión de destinos CRM desde configuración, QR o URL manual; puede abrir
    el alta web de un CRM propio, sin esperar ni gestionar su provisioning.
- `lib/features/auth/tenant_qr_scanner_screen.dart`
  - captura del QR del tenant con validación local de tipo, versión y URL,
    debounce de lecturas inválidas y confirmación explícita del host HTTPS.
- `lib/features/home/home_screen.dart`
  - shell inicial staff con tabs:
    - tareas
    - notas
    - tickets
    - agenda
- `lib/features/portal/`
  - portada y tickets del portal cliente, conectados solo a rutas `/portal/*`.

## Versiones y avisos de actualización

La app consulta de forma independiente del CRM el manifiesto público:
`https://www.nexgestion.es/apps/nexgestion-version.json`.

Para publicar una versión nueva:

1. Ejecuta `build_android_app.bat` o `build_windows_app.bat`; el script lee el último `nexgestion-version.json` y propone automáticamente la siguiente versión y build.
2. Confirma o modifica la versión visible (`28.0`, `29.0`, etc.) y su build entero (`28`, `29`, etc.).
3. El script compila el instalable y actualiza `nexgestion-version.json` en la raíz, además de copiarlo a la carpeta de distribución.
4. Copia ese manifiesto al directorio público `/apps/`; no copies la plantilla `.example` directamente.
5. Ajusta `minimum_build` en la plantilla solo cuando quieras marcar una versión antigua como prioritaria.

El fichero local `nexgestion-version.json` conserva la última versión y las URLs publicadas; el siguiente build lo usa para calcular la recomendación. Si cambia el identificador de Play Store o la ubicación pública de las descargas, actualiza ese fichero una sola vez. `nexgestion-version.json.example` solo se usa como respaldo inicial.

El manifiesto es único, pero cada plataforma tiene su propio `version` y `build` dentro de `android`, `windows`, `ios`, `macos` o `linux`. Por tanto, publicar un build de Windows no anuncia una actualización de Android hasta que Android tenga su bloque actualizado.

El `pubspec.yaml` usa SemVer completa (`28.0.0+28`); la app y el manifiesto muestran la versión comercial simplificada (`28.0`).

El `build` es el valor que decide si hay actualización; `version` es la etiqueta visible para el usuario. La app comprueba al arrancar y al volver a primer plano, con caché de 12 horas, y muestra un aviso flotante como máximo una vez al día para la misma versión.

## Estado actual

Esta primera base nace como `staff-first` porque en el CRM ya existe una API clara y estable para staff:

- `POST /api/v1/staff/auth/login`
- `GET /api/v1/staff/auth/me`
- `POST /api/v1/staff/auth/heartbeat` (presencia móvil cada 60 segundos en primer plano)
- `GET /api/v1/staff/tasks`
- `GET /api/v1/staff/notes`
- `GET /api/v1/staff/tickets`
- `GET /api/v1/staff/calendar`
- `POST /api/v1/portal/auth/login`
- `GET /api/v1/portal/auth/me`
- `GET /api/v1/portal/summary`
- `GET /api/v1/portal/tickets`
- `GET /api/v1/portal/tickets/{id}`
- `GET /api/v1/portal/knowledge/pages`
- `GET /api/v1/portal/knowledge/pages/{id}`
- `GET /api/v1/portal/chat/topics`
- `GET /api/v1/portal/chat/topics/{id}`
- `POST /api/v1/portal/chat/topics/{id}/messages`
- `GET /api/v1/portal/budgets`
- `GET /api/v1/portal/budgets/{id}`

Cada destino fija su audiencia al configurarse: `Equipo` o `Portal cliente`. El login posterior solo pide correo y contraseña y llama a su contrato correspondiente. El portal ya ofrece soporte readonly; chat, documentos y conocimiento se ampliarán con sus propias rutas aisladas.

## Estado tecnico real de la ultima sesion

Hecho:

- creada base Flutter minima y copiable.
- login limpio por correo y contraseña; OTP bajo demanda para cuentas con 2FA.
- destinos gestionables desde configuración, con tenant activo.
- acceso por credenciales en cada apertura, con guardado opcional y cifrado de
  usuario y contraseña por destino; las sesiones antiguas y PIN se borran.
- shell staff inicial conectada a:
  - `/staff/tasks`
  - `/staff/notes`
  - `/staff/tickets`
  - `/staff/calendar`
- `build_app.bat` preparado para:
  - detectar Flutter,
  - bootstrappear `android/` e `ios/` si faltan,
  - intentar seleccionar JDK 17,
  - compilar APK debug y release.

Detectado en entorno local del usuario:

- `JAVA 25` era la JVM por defecto del sistema.
- `Android Studio jbr` era `JAVA 21`.
- se instalo `Temurin JDK 17`.
- el bloqueo de `major version 65` quedo conceptualmente resuelto al seleccionar Java 17.

Bloqueo actual abierto:

- en el PC local, `flutter pub get` parece quedarse colgado durante mucho tiempo.
- eso apunta mas a toolchain/red/cache de Flutter que al codigo de la app.
- no se ha podido confirmar aun una compilacion completa del APK.

## Build local

Desde Windows, en tu PC con Flutter + Android Studio:

```bat
build_app.bat
```

El script:

1. comprueba `flutter` en PATH,
2. intenta localizar y fijar un `JDK 17` compatible,
2. bootstrappea `android/` e `ios/` si faltan,
3. ejecuta `flutter pub get`,
4. genera APK debug,
5. intenta generar APK release,
6. copia artefactos a `dist-apk\`.

## Requisito importante de Java

Para evitar el error:

```text
Unsupported class file major version 65
```

usa `JDK 17` para compilar Android cuando el wrapper generado sea `Gradle 7.6.x`.

`build_app.bat` ya intenta resolverlo automaticamente buscando:

- `Android Studio\jbr`
- `Android Studio\jre`
- `Eclipse Adoptium jdk-17`
- `Java\jdk-17`
- `Microsoft\jdk-17`

## Diagnostico si `flutter pub get` se queda colgado

El siguiente paso tecnico recomendado en el PC local es:

```powershell
flutter doctor -v
flutter pub cache repair
```

Si sigue bloqueado:

```powershell
Remove-Item "$env:LOCALAPPDATA\Pub\Cache\_temp" -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item "$env:LOCALAPPDATA\Pub\Cache\hosted\pub.dev" -Recurse -Force -ErrorAction SilentlyContinue
flutter pub get -v
```

Tambien verificar conectividad:

```powershell
Test-NetConnection pub.dev -Port 443
Test-NetConnection storage.googleapis.com -Port 443
```

Y procesos colgados:

```powershell
Get-Process dart,flutter -ErrorAction SilentlyContinue
```

## Notas importantes

- El repositorio no incluye las carpetas nativas generadas por Flutter.
- `build_app.bat` las crea automaticamente en la primera ejecucion.
- `build_android_app.bat` garantiza en cada compilacion los permisos Android `INTERNET` y `CAMERA`; la camara se solicitara al usuario solo cuando se implemente una captura real para adjuntarla al perfil de cliente.
- Si quieres firma release real, despues podras anadir keystore y signing config.
- Android: `firebase/google-services.json` se copia al proyecto nativo durante el build; el script habilita el plugin Google Services y el permiso de notificaciones de Android 13+.
- iOS: antes de compilar o distribuir se debe añadir `GoogleService-Info.plist` y configurar APNs en el proyecto Firebase/Apple. El secreto de servidor no sustituye esa configuración de cliente.

## Compilación macOS universal

Desde un Mac con Flutter y Xcode instalados:

```bash
cd app_android_flutter
chmod +x build_macos_app.sh
./build_macos_app.sh
```

El script genera la plataforma nativa si falta, resuelve paquetes, crea el icono macOS y compila `dist-macos/NEXGestion CRM.app`. También prepara `dist-macos/NEXGestion-CRM-macos-universal.zip` y valida con `lipo` que el ejecutable contiene `arm64` y `x86_64`.

El resultado no está firmado ni notarizado para distribución pública. Para distribuir fuera de un entorno controlado hay que firmarlo con un certificado Apple Developer ID y someterlo a notarización.

## Roadmap recomendado

1. persistencia segura con refresh token formal,
2. cache SQLite offline parcial,
3. push FCM/APNs,
4. creacion/edicion de tareas y notas,
5. notificaciones push FCM/APNs y cache offline parcial del portal.

## Portal cliente v1

La misma aplicación identifica el perfil al configurar el tenant: el usuario es **equipo** o **cliente**, nunca ambos. El portal cliente incluye tickets (crear, consultar y responder), conversaciones compartidas, conocimiento, próximas reuniones y presupuestos (aceptar o rechazar los enviados). Las facturas no forman parte de esta versión.

El cierre de sesión del portal llama a `/portal/auth/logout` para revocar el token remoto y borra la sesión offline. Las credenciales recordadas permanecen solo mientras la opción de guardado está activa; desmarcarla o eliminar el destino las borra. Al abrir de nuevo la app se intenta validar el acceso remoto por correo, contraseña y OTP cuando corresponda. Si falla por conectividad, una sesión validada de esa misma cuenta durante los últimos siete días permite lectura de datos ya guardados; las acciones requieren reconexión y validación remota.

## Persistencia y rendimiento offline

- El inicio staff muestra primero las instantáneas locales del panel y actualiza
  sus siete fuentes en segundo plano. El catálogo de módulos se recupera desde
  el almacenamiento local antes de refrescarlo.
- Tareas, notas, presupuestos, tickets, facturas, gastos, calendario, chat,
  listas genéricas, módulos genéricos y superficies principales del portal
  conservan lecturas cifradas separadas por destino y cuenta. Los detalles se
  guardan cuando se abren; contenido nunca visitado requiere conexión.
  Los PDF y adjuntos no se guardan localmente.
- Las peticiones detectan el modo offline y usan la caché inmediatamente. En
  red lenta, una espera de petición termina tras ocho segundos; la app permite
  reintentar. Las instantáneas mayores de 256 KiB no se persisten.
- Sólo se encolan altas de tareas, notas y presupuestos. Conservan el mismo ID
  de operación del primer intento para que la sincronización sea idempotente.
  Respuestas de conflicto o permisos exigen revisión; fichaje, chat y otras
  operaciones mantienen validación remota inmediata.
- El acceso offline conserva durante siete días una sesión validada y el token
  necesario para revalidarla al recuperar red. La revocación remota se conoce
  al reconectar; cerrar sesión o dejar de recordar credenciales elimina el
  acceso offline local. El portal también comprueba la sesión cada 15 segundos
  mientras está en primer plano para detectar pérdida y recuperación de red.

## Siguiente paso exacto recomendado

1. En el PC local ejecutar `dart format lib test`, `flutter analyze` y `flutter test`.
2. Ejecutar `flutter build windows --release` y después el build Android habitual.
3. Reiniciar la app sin red y confirmar que tareas/notas/presupuestos usan el snapshot cifrado persistente.
4. Crear un alta offline, abrir `Sincronización`, recuperar red y comprobar que la tarjeta local se sustituye por la remota; una operación 403/409/422 debe quedar en `Revisión necesaria` y permitir descarte confirmado.
5. Escanear un QR válido y comprobar que cancelar la confianza no guarda el destino; probar además un documento mayor de 8 MB y confirmar el rechazo inmediato.
