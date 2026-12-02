# Configuración: Seguridad

## Propósito

La sección **Configuración > Seguridad** reúne las protecciones operativas del CRM interno: el control de sesiones activas, las migraciones y la política avanzada de seguridad. La política avanzada está diseñada para adoptar medidas más estrictas de forma gradual y permanece desactivada en instalaciones existentes hasta que un administrador la active.

## Quién puede cambiarla

Solo un usuario del grupo Administrador con el permiso `crm_core/configuracion_seguridad.ver` puede guardar la política. El formulario exige una petición del mismo origen y un token CSRF; los valores se validan en el servidor antes de guardarse todos juntos.

## Política avanzada

La política contiene un interruptor maestro y dos controles independientes:

| Control | Rango / comportamiento |
| --- | --- |
| Activar política avanzada | Es el interruptor maestro. Si está apagado, no se aplica ni el cierre por inactividad ni la exigencia de 2FA, pero se conservan sus valores para una futura activación. |
| Cerrar por inactividad | Puede activarse dentro de la política avanzada. El plazo se configura entre **1 y 1440 minutos**. |
| Aviso antes del cierre | Se configura entre **15 y 300 segundos** y debe ser siempre menor que el plazo de inactividad. |
| Exigir 2FA al personal | Obliga a las cuentas internas sin un TOTP confirmado a completar su inscripción antes de abrir el CRM. |

Al guardar una combinación no válida (por ejemplo, un aviso igual o superior al plazo) no se aplica ningún cambio parcial. Corrige el valor indicado y vuelve a guardar.

## Cierre por inactividad

El servidor es quien decide si una sesión ha vencido. Las cargas normales de la aplicación, los sondeos y las pestañas en segundo plano no renuevan el plazo. Una persona debe realizar actividad deliberada o, cuando aparezca el aviso, pulsar **Mantener sesión**.

Al activar el cierre por inactividad, las sesiones heredadas que existían antes de disponer de una marca válida de actividad deliberada no reciben una marca retroactiva: el servidor las considera vencidas y las personas deben volver a iniciar sesión para crear una nueva marca.

El aviso muestra una cuenta atrás accesible y no cierra la sesión solo porque el temporizador del navegador llegue a cero: primero consulta de nuevo al servidor. Si el servidor confirma el vencimiento, se redirige al inicio de sesión. Si la conexión falla durante esa comprobación, el aviso permanece visible para no cerrar por error una sesión que siga siendo válida.

Las pestañas abiertas del mismo navegador sincronizan una renovación confirmada. Aun así, cada pestaña confirma el estado final con el servidor, que sigue siendo la fuente de autoridad.

## 2FA obligatorio para personal

La exigencia se aplica únicamente a las cuentas internas del CRM. **No cambia la autenticación ni el acceso del portal de clientes**, que mantiene su flujo independiente.

Cuando la exigencia está activa, una cuenta de personal sin `twofa_enabled`, secreto TOTP y confirmación válida no puede navegar por el CRM. Las solicitudes completas se redirigen a `twofa_setup.php`; las solicitudes HTMX reciben una redirección HTMX y los endpoints JSON/directos reciben una respuesta no satisfactoria con la URL de inscripción. Las cuentas que ya tienen 2FA confirmado siguen usando el desafío de inicio de sesión habitual.

La página de inscripción no muestra navegación del CRM. Tras confirmar un código TOTP válido, muestra los **códigos de recuperación** una sola vez. Guárdalos en un gestor de contraseñas u otro lugar seguro: permiten recuperar el acceso si se pierde el dispositivo autenticador. Mientras la política sea obligatoria, una cuenta no puede desactivar 2FA desde su perfil.

## Recomendación de activación

1. Comprueba que los administradores tienen acceso a una aplicación autenticadora y un lugar seguro para guardar códigos de recuperación.
2. Configura y prueba el plazo y el aviso de inactividad con el interruptor maestro apagado.
3. Activa primero el cierre por inactividad si procede.
4. Comunica al personal el cambio antes de activar la exigencia de 2FA.
5. Activa la política avanzada y revisa que las cuentas pendientes llegan a la página de inscripción.

Si necesitas retirar temporalmente estas medidas, apaga el interruptor maestro. La configuración detallada se mantiene para poder reactivarla después de resolver la incidencia.
