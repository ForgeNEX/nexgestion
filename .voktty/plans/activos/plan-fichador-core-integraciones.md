# Fichador core e integraciones físicas

## Decisión

Fichador es capacidad inicial del core, con slug, tablas, permisos y rutas históricos. `src/Fichador/` contiene el dominio; `GestorModulos` lo registra como `is_core`. La pestaña Administración > Integraciones muestra los candidatos documentados, pero no presenta una conexión como operativa sin una prueba de hardware y firmware.

## Estado 2026-09-24

- [x] Promover Fichador al core y retirarlo de `.allowmodules`.
- [x] Conservar vistas, acciones, API staff, alias público y datos `time_clock_*`.
- [x] Crear esquema inicial en migraciones core y ejecutar ajuste idempotente al migrar.
- [x] Incluir `time_clock_monthly_statement` en el archivo legal previo a purga de tenant.
- [x] Crear acceso Integraciones con el estado real de los modelos candidatos.
- [ ] Validar en un tenant MySQL existente la promoción sin pérdida de permisos, cadena hash, datos ni alias público.
- [ ] Validar build Docker e instalación limpia de tenant con Fichador presente sin módulo externo.
- [ ] Implementar conectores físicos y contrato de eventos entrantes tras obtener equipos o muestras oficiales de eventos.
- [x] Preparar una sonda ISAPI de solo lectura para identificar modelo, firmware y disponibilidad de la capacidad de recuento de eventos.

## Comprobación del DS-K1T804AMF

El usuario dispone del modelo, pero todavía no conoce su firmware ni tiene una respuesta de eventos o una IP accesible desde este entorno. [La ficha de Hikvision](https://assets.hikvision.com/prd/public/all/doc/m000039819/DS-K1T804AMF-Fingerprint-Access-Control-Terminal_Datasheet_V1.0_20211013.pdf) indica ISAPI y almacenamiento de eventos; esto no confirma que este firmware permita consultar por ISAPI los campos y el historial que requiere un fichaje. [El catálogo oficial de integraciones](https://tpp.hikvision.com/Support/List?page=18) incluso recoge para el mismo modelo una integración de eventos mediante HCNetSDK. La especificación por modelo se consulta en el [portal ISAPI/OTAP de Hikvision](https://tpp.hikvision.com/download/).

`bin/fichador_hikvision_probe.php` consulta únicamente `GET /ISAPI/System/deviceInfo` y `GET /ISAPI/AccessControl/AcsEventTotalNum/capabilities?format=json`, ambos de solo lectura. El [ejemplo oficial de deviceInfo](https://www.hikvision.com/content/dam/hikvision/vn/webinar/Thang3_Hikvision_Tich_Hop_He_Thong_Overview-of-3rd-Party-Integration.pdf) documenta modelo y firmware. La [referencia oficial de capacidades de eventos](https://open.hikvision.com/hardware/v2/08%E5%8D%8F%E8%AE%AE%E9%80%8F%E4%BC%A0/%E6%98%8E%E7%9C%B8%E9%97%A8%E7%A6%81.html) corresponde a otra familia de terminales: su respuesta en el DS-K1T804AMF es una prueba, no una capacidad asumida.

Cuando haya acceso de red, ejecutar desde un equipo de confianza en la misma red (sin enviar credenciales por chat):

```bash
export FICHADOR_HIKVISION_URL='http://IP_DEL_TERMINAL'
export FICHADOR_HIKVISION_USER='USUARIO'
read -rs FICHADOR_HIKVISION_PASSWORD
export FICHADOR_HIKVISION_PASSWORD
php bin/fichador_hikvision_probe.php
unset FICHADOR_HIKVISION_PASSWORD
```

La sonda usa HTTP Digest, valida TLS cuando se usa HTTPS y no muestra contraseña, número de serie ni respuestas completas. Si `deviceInfo` devuelve 401, 404 u otro error, revisar autenticación y firmware antes de inferir incompatibilidad. El resultado necesario para decidir el siguiente paso es modelo, firmware, fecha de firmware y estado HTTP de la capacidad. Después habrá que capturar un evento real anonimizado y confirmar recuperación de eventos atrasados, zona horaria, identificador estable y tipo de entrada/salida.

## Orden de conectores

1. Hikvision DS-K1T804AMF y DS-K1T805MBFWX: probar ISAPI con modelo y firmware exactos. Obtener identificador de evento, capacidad de consulta incremental o notificación, zona horaria, autenticación y recuperación tras desconexión.
2. Anviz C2 Pro: probar CrossChex Cloud API/webhooks como vía documentada. REST directo del terminal queda sin afirmar hasta contar con su especificación.
3. Crear bandeja idempotente de eventos originales, mapa de trabajador/dispositivo, política de entrada/salida/pausa y conciliación antes de escribir en `time_clock_entries`. Un acceso a puerta ambiguo genera incidencia, no jornada inferida.
4. Validar un flujo completo con tarjeta o código, sin plantilla biométrica, duplicado, evento atrasado, falta de red, reloj desviado, corrección y exportación legal.

## Siguiente paso exacto

Ejecutar migración y sincronización en un tenant MySQL de prueba que ya tenga Fichador instalado y registros reales anonimizados; comparar recuentos, hashes, permisos, alias y exportaciones antes/después. Cuando el DS-K1T804AMF esté en red, ejecutar la sonda, consultar su guía ISAPI por firmware y obtener un lote real anonimizado de eventos antes de diseñar el adaptador.
