# Contrato de entrega de notificaciones

Todo módulo debe declarar el propósito del aviso, no decidir el transporte de forma implícita.

| Nivel | Uso | Canales |
| --- | --- | --- |
| `toast` | Resultado de la acción para quien la ejecuta | Cliente web o app; no persiste |
| `in_app` | Actividad operativa no intrusiva | Campana y push web, si existe suscripción |
| `urgent` | Acción requerida para un usuario concreto | Campana, push web y correo SMTP transaccional directo |
| transaccional | Comunicación con cliente, portal o invitado | Correo específico renderizado por el flujo |

`core_notify()` y `app_notify()` usan `in_app` por defecto. Para correo derivado de la notificación se debe declarar `delivery => 'urgent'`. El envío se hace en la misma acción por el SMTP configurado del tenant: no depende de cron, workers ni colas.

```php
core_notify($userId, 'Se te asignó una tarea', 'info', $href, [
    'source' => 'task:assigned',
    'task_id' => $taskId,
    'delivery' => 'urgent',
]);
```

Los flujos que construyen un correo transaccional propio deben conservar `skip_email => true` en la notificación de campana para evitar duplicados.

### Presentación estándar para correos operativos

Una campana no implica correo: los avisos `in_app` se mantienen solo en la campana. Cuando un flujo considera necesario enviar correo operativo, debe usar `system_mail_render(...)` y el transporte `smtp_mailer_transactional_send(...)`. La plantilla común aporta logo, colores, jerarquía visual, resumen de datos, detalle escapado y CTA absoluto cuando exista una pantalla útil.

No se debe usar `smtp_mailer_queue(...)` ni comprobar su existencia como condición para un envío directo. Las únicas excepciones a la plantilla común son contenido comercial redactado explícitamente por un usuario y plantillas HTML que pertenezcan al tenant o al módulo; esas excepciones deben estar documentadas en el emisor.

`core_notif_push_users(...)` es la superficie para actividad accionable con uno o varios integrantes. Solicita `urgent` por defecto y resuelve una entrega individual por destinatario; los emisores que solo quieran campana deben pasar `delivery: 'in_app'` de forma explícita.

Si SMTP no está disponible, el core conserva la campana y registra la entrega de email como `failed` en `notification_deliveries`. No se debe ocultar ese estado ni sustituirlo por una cola local.

### Contexto útil en correo urgente

Los emisores pueden añadir contexto seguro y legible al correo sin construir HTML propio:

```php
core_notify($userId, 'Nuevo ticket #42: Error de acceso', 'warning', $href, [
    'delivery' => 'urgent',
    'email_summary_rows' => [
        ['label' => 'Contacto', 'value' => 'Ana López'],
        ['label' => 'Canal', 'value' => 'API'],
        ['label' => 'Prioridad', 'value' => 'Alta'],
    ],
    'email_detail_label' => 'Último mensaje',
    'email_detail' => 'No puedo acceder al portal desde esta mañana.',
]);
```

El core limita y escapa estos campos antes de renderizarlos tanto en HTML como en texto plano. No se permite HTML dentro de `meta`.

Las acciones `notifyBell` de automatizaciones de módulos y `send_notification` de triggers aceptan igualmente `delivery: in_app|urgent`; cualquier otro valor se degrada a `in_app`.

Los destinatarios deben resolverse por la entidad: miembros de tarea (incluidos grupos materializados), participantes de calendario, staff asignado al cliente, responsables explícitos o administradores del módulo. Nunca se debe usar `user_id = null` para un aviso urgente.
