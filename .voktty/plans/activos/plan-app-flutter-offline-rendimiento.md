# App Flutter: arranque, caché y trabajo sin conexión

## Objetivo

Abrir contenido útil con rapidez, conservar datos al perder Internet y recuperar
las operaciones pendientes sin duplicarlas. El servidor sigue siendo la autoridad
de identidad, permisos y reglas de negocio.

## Alcance

- `app_android_flutter/lib/`, `app_android_flutter/test/`, configuración de
  dependencias y documentación local.
- Contrato móvil en `.voktty/architecture/MAPA_TECNICO.md` y relevo de sesión.
- Sin cambios en rutas, payloads ni permisos de la API del CRM.

## Decisiones

- Mantener el formulario de usuario y contraseña en cada apertura. Una sesión
  previamente validada y cifrada puede abrir contenido local de solo lectura
  durante siete días si la cuenta optó por guardar credenciales y no hay red.
  La reconexión exige validación remota antes de sincronizar o escribir.
- Reutilizar `CachedCollectionStore` y `MutationOutbox`; ninguna operación nueva
  entra en la cola sin contrato de idempotencia y conflicto confirmado.
- El fichaje y las demás acciones que exigen validación inmediata permanecen
  online.

## Cortes y verificación

1. Acceso offline, aislamiento de borradores y purga por destino/usuario.
   Verificar login online/offline, expiración y revocación.
2. Lectura local inmediata y actualización remota para superficies prioritarias;
   distinguir ausencia de snapshot de colección vacía.
3. Política de caché: límites, caducidad, persistencia verificable, limpieza y
   catálogo de módulos autorizado.
4. Cola durable y recuperación: serialización de escrituras, idempotencia,
   revisión de conflictos y refresco tras sincronizar.
5. Medición en dispositivo Android físico: arranque, primera información útil,
   red lenta, pérdida de red, reinicio offline, memoria y tamaño del almacén.

## Estado

Implementados los cortes 1–4 en el código: acceso offline acotado, borradores
cifrados por identidad, dashboard local primero, caché con caducidad y límite,
catálogo y lecturas prioritarias, cola serializada e ID de operación estable.
El corte 5 requiere un equipo con Flutter y dispositivo Android; sin esa
medición no se considera validado el rendimiento ni cerrado el plan.
Siguiente paso exacto: ejecutar `dart format lib test`, `flutter analyze` y
un recorrido en dispositivo de login offline/online, borradores, listas,
detalle y sincronización de una creación cuyo primer intento perdió respuesta;
medir arranque y primera información útil con DevTools.
