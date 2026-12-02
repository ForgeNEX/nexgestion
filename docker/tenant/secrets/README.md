# Secretos del tenant

Este directorio se monta como solo lectura en `/run/secrets` dentro del contenedor CRM.

Para Firebase Cloud Messaging, guarda aqui el JSON privado descargado desde Firebase como:

```text
firebase-service-account.json
```

El fichero esta excluido de Git. No debe exponerse por HTTP ni copiarse a la imagen Docker.
El aprovisionador replica este secreto en `tenants/<slug>/secrets/` y cada contenedor lo recibe en modo solo lectura como `/run/secrets/firebase-service-account.json`.
