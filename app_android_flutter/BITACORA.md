# Bitacora de continuidad - app_android_flutter

## Actualización 2026-08-08 - Inicio orientado a productividad móvil

- El hero del inicio reduce su presencia visual y comunica el foco real del día a partir de tareas vencidas, pendientes, citas o estado al día.
- El encabezado `Tu foco de hoy` sustituye al resumen genérico y las prioridades aparecen antes de los bloques secundarios.
- Notas y borradores dejan de usar verde semántico, reservado para estados correctos o resueltos; pasan al acento operativo neutro.
- La navegación, los datos, permisos, rutas y componentes Material 3 existentes se conservan.

Siguiente paso exacto: compilar y revisar la pantalla en un dispositivo Android con escalado de texto normal y grande, modo claro y oscuro, y datos con prioridades reales.

## Objetivo de esta base

Crear una app movil Flutter nueva para ForgeNEX/NexGestion con acceso simple:

- tenant `slug.nexgestion.es`
- usuario/email
- contrasena

sin exponer al usuario conceptos como API key, tokens o configuracion tecnica.

## Actualización 2026-08-07 - primera iteración visual tonal

- Se conserva la arquitectura, navegación, datos y endpoints existentes.
- El tema claro pasa a usar un fondo cálido neutro y superficies blancas con menos bordes visibles.
- Las tarjetas KPI y de acciones reciben tintes semánticos muy suaves para romper la monotonía sin convertir el dashboard en una paleta saturada.
- El hero del dashboard deja de ser un bloque azul marino dominante y usa la superficie del tema, manteniendo la identidad en logo, iconos y acentos.
- Los encabezados del dashboard pasan de etiquetas en mayúsculas a títulos de sección más naturales.
- `DESIGN.md` queda actualizado como fuente local de estos tokens y reglas.

Siguiente paso exacto: revisar esta primera versión en un dispositivo Android y ajustar contraste, densidad y tamaños antes de aplicar el mismo lenguaje a tareas, notas, agenda y finanzas.

## Actualización 2026-08-07 - compactación del inicio

- El hero se compacta reduciendo padding, logo, separación interna y metadatos secundarios.
- El saludo baja a 30px con una altura de línea más controlada para no dominar la pantalla.
- Los títulos de sección bajan a 20px y peso 700.
- Se mantiene la variación tonal de KPI, la navegación inferior y la paleta pastel suave.

## Actualización 2026-08-07 - acabado de métricas y shell

- Las etiquetas y detalles de KPI admiten dos líneas para evitar truncados visibles como `0 completadas d...`.
- El título del `AppBar` reduce ligeramente su escala.
- `UserAvatar` conserva la imagen remota y añade un borde temático con separación interior.

## Actualización 2026-08-07 - experimento de profundidad y movimiento

- `OperationAnimatedEntry` añade una entrada nativa breve con fade y desplazamiento vertical, desactivable mediante la preferencia del sistema.
- El dashboard principal usa animación en hero, KPI y acciones.
- La lista de clientes usa la misma entrada y una sombra tonal leve para separar registros del fondo.
- No se añaden paquetes de glassmorphism, neumorfismo ni animación en esta prueba.

## Actualización 2026-08-07 - calibración de contraste claro

- Las tarjetas de KPI y acciones aumentan ligeramente su tinte semántico y elevación sólo en modo claro.
- El hero usa una superficie cálida diferenciada mediante una mezcla mínima del color primario.
- El modo oscuro conserva la separación tonal y elevación de la prueba anterior.

## Decision tomada

Se abandona la idea de seguir ampliando `app_android` como base principal.

Motivo:

- `app_android` habia derivado hacia un contenedor/webview,
- la nueva direccion buscada es una app movil real con UI propia,
- Flutter queda como base para Android ahora e iOS despues.

## Alcance de la primera iteracion

Solo `staff-first`.

Motivo:

- existe ya contrato API claro para staff en `api/index.php`,
- no existe todavia una capa cliente movil equivalente cerrada y limpia como para prometerla en esta fase.

## Endpoints staff usados

- `POST /api/v1/staff/auth/login`
- `GET /api/v1/staff/auth/me`
- `GET /api/v1/staff/tasks`
- `GET /api/v1/staff/notes`
- `GET /api/v1/staff/tickets`
- `GET /api/v1/staff/calendar`

Fallback soportado por compatibilidad:

- `/api/index.php?route=/staff/...`

## Estado del codigo

Implementado:

- login por tenant o URL alternativa,
- persistencia de sesion,
- bootstrap de sesion previa,
- shell inicial con cuatro superficies de lectura,
- `build_app.bat` para bootstrap + build local.

No implementado aun:

- refresh token formal,
- almacenamiento seguro tipo keychain/keystore,
- mutaciones completas de tareas/notas/tickets,
- cache SQLite,
- push notifications,
- modo cliente,
- adjuntos/subidas,
- detalles enriquecidos por registro.

## Bloqueo tecnico actual

En el PC local:

- se detecto conflicto Java 25 / Java 21 / Gradle 7.6.x,
- se instalo Temurin JDK 17,
- el script ya selecciona Java 17,
- pero `flutter pub get` parece quedarse bloqueado,
- por tanto aun no se ha certificado un primer build completo.

## Interpretacion del bloqueo

No parece un bug del codigo de la app.

Parece mas probable:

- cache corrupta de pub,
- conectividad/proxy/firewall,
- proceso `dart`/`flutter` colgado,
- problema local del SDK Flutter.

## Actualización 2026-07-18 - acceso limpio y multi-tenant local

- el acceso principal solo solicita correo y contraseña; la configuración de CRM se mueve a un icono de ajustes.
- `Destinos CRM` admite varios tenants `*.nexgestion.es` o URLs completas y permite seleccionar el activo.
- cada token de sesión se conserva con una clave distinta de `flutter_secure_storage`; no se persisten contraseñas ni códigos OTP.
- el paso OTP aparece únicamente cuando `POST /api/v1/staff/auth/login` devuelve `error_code=two_factor_required`.

## Actualización 2026-07-18 - permisos nativos Android persistentes

- el script de compilación inyecta siempre `android.permission.INTERNET` y `android.permission.CAMERA` en el manifest principal, incluso si Flutter regenera `android/`.
- `INTERNET` corrige la pérdida de conectividad de la APK release; `CAMERA` queda preparada para capturas futuras, sin solicitud de permiso hasta que exista el flujo de adjuntar una foto al perfil de cliente.

## Actualización 2026-07-18 - apertura fluida de perfiles Android

- `CrmApi` recuerda durante la sesión la variante de API que haya respondido correctamente para cada destino CRM.
- Si un servidor responde mejor mediante `api/index.php?route=...`, las siguientes consultas —incluido el perfil de cliente— empiezan por esa ruta y no esperan de nuevo el intento lento de `api/v1`.
- La otra variante se conserva como respaldo para no perder compatibilidad con instalaciones que solo exponen una de las dos rutas.

## Actualización 2026-07-18 - caché no bloqueante en Android

- Las listas online ya no dependen del almacenamiento cifrado para mostrarse en Android.
- La caché de la sesión permanece en memoria en Android, evitando que claves cifradas heredadas de una actualización de APK bloqueen la lista de clientes.
- En escritorio se conserva la caché persistente cifrada; la persistencia local Android se migrará a un almacén de datos no crítico separado de las credenciales.

## Actualización 2026-07-18 - filtros rápidos de contactos

- Clientes y Prospectos incorporan búsqueda instantánea por nombre, correo, teléfono, ciudad y provincia.
- Los filtros locales `Todos`, `Empresas`, `Autónomos` y `Personas` se basan en `client_type` o `prospect_type` sin alterar el contrato de API.
- La interfaz informa del número de coincidencias y diferencia una colección vacía de una búsqueda sin resultados.

## Actualización 2026-07-18 - inicio productivo corporativo

- La paleta base usa azul marino ForgeNEX `#04132D`, rojo NEXGestión `#B43831` y superficies claras con tarjetas blancas.
- El inicio muestra el nombre y ubicación del tenant, el saludo de productividad y, cuando responde el servicio externo, temperatura y estado meteorológico de esa ciudad sin bloquear las métricas.
- `GET /staff/auth/me` entrega la presentación no sensible del tenant para esta superficie.

## Actualización 2026-07-18 - tema claro y oscuro

- La app respeta el modo del sistema y permite alternar tema desde la barra superior.
- Las superficies, navegación, formularios y tarjetas usan variantes claras u oscuras de la paleta corporativa.
- La elección de tema no se persiste todavía para mantener aislado este cambio del almacenamiento seguro de sesiones Android.
- Las superficies heredadas de notas, tareas, chat, perfiles, navegación y progreso usan ahora colores semánticos del tema, evitando paneles claros dentro del modo oscuro.

## Actualización 2026-07-19 - release Android para Play Store

- `build_android_app.bat` prepara un AAB release firmado para `com.forgenex.website`, con nombre visible `NexGESTION CRM`; utiliza `forgenex` como alias verificado del keystore oficial y permite sobrescribirlo al ejecutar.
- Utiliza exclusivamente `AndroidKeys/forgenex.website.jks`, solicita en consola alias y contraseñas sin mostrarlas, y elimina el `android/key.properties` temporal al finalizar, incluso cuando la compilación falla.
- El bundle se entrega en `dist-playstore/` y el APK release firmado para instalación directa en `dist-apk/`; el número de versión se solicita en cada ejecución para cumplir la subida incremental requerida por Google Play.
- Las llaves Android, las credenciales temporales y los bundles de distribución quedan excluidos de Git.

## Actualización 2026-07-19 - configuración de tenant por QR

- Se incorpora `mobile_scanner` y una pantalla de escaneo explícita desde `Destinos CRM`.
- El lector acepta solo el contrato JSON `nexgestion.tenant-config` versión `1`; guarda únicamente `tenant_url` normalizada y el nombre de presentación, nunca credenciales o tokens.
- El tenant escaneado queda activo para continuar el login staff existente con correo, contraseña y OTP si aplica. La entrada manual se conserva como alternativa.
- El manifest Android se genera desde `build_android_app.bat` con permiso `CAMERA`; hay que ejecutar `flutter pub get` antes de compilar para actualizar `pubspec.lock`.
- Pendiente contractual: superficies funcionales de portal móvil. La API de sesión y el shell inicial ya existen, sin reutilizar endpoints staff.

## Actualización 2026-07-19 - reparación de build QR

- Se corrige la composición de `DestinationSettingsScreen`: `persistentFooterButtons` vuelve a pertenecer al `Scaffold`, no a una tarjeta de destino.
- `build_android_app.bat` limpia únicamente `windows/flutter/ephemeral/.plugin_symlinks` antes de `flutter pub get`, para regenerar enlaces efímeros que pueden quedar corruptos en unidades compartidas.

## Actualización 2026-08-07 - presentación localizada de datos

- Se incorpora `core/presentation/ui_text.dart` como capa única para traducir etiquetas de campos, estados, prioridades, políticas y valores técnicos del API.
- El detalle genérico ya presenta `created_at`, `updated_at`, `due_at`, `task_kind` y `reminder_policy` en español, y oculta identificadores operativos como `step_id` y `automation_last_escalation_key`.
- Listados genéricos, inicio, chat, taller, presupuestos, facturación, tareas y mensajes de error reutilizan la presentación localizada sin modificar las claves ni las rutas del API.
- No se añade todavía un framework ARB/i18n: la aplicación sigue siendo monolingüe y la capa deja preparada la migración posterior.

## Actualización 2026-08-07 - garantías táctiles móviles

- El tema global establece un área mínima de 48dp para `IconButton`, sufijos de campos y chips con comportamiento táctil estándar.
- `MobileSubmitButton` incorpora una confirmación háptica ligera al guardar o enviar, sin añadir lógica de plataforma a las capas de datos.
- El auditor móvil conserva avisos sobre tamaños de iconos decorativos, spinners y servicios sin UI; no son objetivos táctiles y el auditor actual no distingue ese contexto.

## Siguiente paso exacto

1. en el PC local ejecutar:

```powershell
flutter doctor -v
flutter pub cache repair
```

2. si no avanza:

```powershell
Remove-Item "$env:LOCALAPPDATA\Pub\Cache\_temp" -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item "$env:LOCALAPPDATA\Pub\Cache\hosted\pub.dev" -Recurse -Force -ErrorAction SilentlyContinue
Get-Process dart,flutter -ErrorAction SilentlyContinue | Stop-Process -Force
flutter pub get -v
```

3. si `pub get` termina:

```powershell
flutter build apk --debug -v
```

## Criterio para considerar cerrada esta fase

- `build_app.bat` genera `dist-apk\ForgeNEX-Mobile-debug.apk`,
- la app abre,
- permite login real,
- y carga al menos una coleccion staff correctamente.

## Acceso móvil por credenciales — 2026-09-23

- Se retiran de la app el acceso Google y el PIN local. Cada apertura solicita
  correo y contraseña; el OTP se mantiene cuando lo exige el CRM.
- La opción de guardar usuario y contraseña usa almacenamiento seguro separado
  por destino. Las sesiones y PIN anteriores se purgan al iniciar; al desmarcar
  la opción, editar el servidor o eliminar el destino se borran las credenciales.
- `Crear mi NEXGESTION` abre el onboarding del panel ForgeNEX.
- Siguiente paso exacto: en un equipo con Flutter ejecutar `flutter pub get`,
  `dart format lib test`, `flutter analyze` y `flutter test`; comprobar en
  dispositivo el login con y sin guardado, el OTP y el enlace externo.

## Lectura offline y rendimiento — 2026-09-23

- El login conserva el formulario en cada apertura y admite una sesión offline
  cifrada durante siete días para la misma cuenta con credenciales recordadas.
  El servidor se revalida al reconectar antes de sincronizar.
- Los borradores de notas migran de SharedPreferences a almacenamiento seguro
  por identidad; el texto claro legado se purga al arranque.
- El dashboard y el catálogo de módulos muestran datos locales primero. Se
  amplía el fallback cifrado a tickets, calendario, facturas, gastos, chat,
  módulos genéricos y portal. Los detalles se guardan al abrirse.
- La caché caduca a los siete días, limita el tamaño por entrada y la memoria.
  La cola serializa escrituras y reutiliza el ID de operación del primer
  intento de las altas de tareas, notas y presupuestos.
- La validación Flutter y las mediciones en Android quedan pendientes por falta
  de SDK y dispositivo en este entorno. Siguiente paso exacto: ejecutar
  `dart format lib test`, `flutter analyze` y un recorrido en dispositivo con
  red lenta, reinicio offline y sincronización de un alta; medir arranque y
  primera información útil en DevTools.
