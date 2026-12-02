# Bloqueo local de sesión móvil por PIN

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO en codigo**. Solo queda ejecutar pruebas Flutter,
> que el propio plan ya marca `[~]`.
> Evidencia: huella de `password_hash` en los tokens (`api/StaffSession.php:77` la guarda,
> :241 la compara contra el registro vivo; `api/PortalSession.php:69,121` igual con
> `hash_equals`); el bearer no caduca en uso normal con limite explicito de 365 dias
> (`StaffSession.php:20`, renovacion en :158 -> :264-267); verificador de PIN con sal de
> 24 bytes en almacenamiento seguro (`app_android_flutter/lib/core/services/app_lock_store.dart:31`,
> SHA-256 iterado en :79-82, `flutter_secure_storage` en `pubspec.yaml:13`); cinco intentos
> y bloqueo progresivo (:9, :54); PIN de seis digitos obligatorio antes de persistir sesion
> y en cada arranque (`app_lock_screen.dart:142,88,184`; gate en `bootstrap_gate.dart:224-228`);
> prueba unitaria en `app_android_flutter/test/app_lock_store_test.dart`.
> FALTA: `flutter test` y el smoke manual (PIN correcto e incorrecto, bloqueo, arranque sin
> red, cambio de contrasena remoto).
> BLOQUEO: no hay toolchain Flutter en este entorno y hace falta dispositivo mas tenant vivo.
> SIGUIENTE PASO EXACTO: en la maquina con Flutter, ejecutar `flutter test` en
> `app_android_flutter` y el smoke de cambio de contrasena remoto contra un tenant real.
<!-- /auditoria-planes -->

## Objetivo

Proteger cada sesión persistida de staff o portal mediante PIN local de seis
dígitos, renovarla mientras se use y revocarla cuando el servidor detecte un
cambio de contraseña remota.

## Tareas

- [x] Incluir una huella interna de `password_hash` en tokens staff y portal;
  comprobarla contra el registro vivo en cada petición autenticada.
- [x] Guardar un verificador de PIN con sal en almacenamiento seguro, con cinco
  intentos antes de bloqueo temporal progresivo.
- [x] Exigir alta de PIN antes de persistir una nueva sesión y pedirlo en cada
  arranque de una sesión existente.
- [x] Renovar el bearer autenticado para que no caduque durante el uso normal;
  su límite de inactividad queda explícito en 365 días.
- [~] Ejecutar pruebas de Flutter/PHP y smoke: PIN correcto/incorrecto,
  bloqueo, arranque offline y cambio de contraseña remoto. La validación local
  queda pendiente de ejecución en Windows porque aquí no se instala ni ejecuta
  Flutter/Dart.

## Regla offline

Sin red el PIN desbloquea sólo la sesión local cifrada. El cambio remoto se
detecta y limpia sesión/PIN en la primera validación al recuperar conectividad.
