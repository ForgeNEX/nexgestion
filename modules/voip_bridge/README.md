# VoIP Bridge

Modulo externo v1 para llamadas WebRTC (SIP sobre WSS) contra Asterisk.

## Requisitos Asterisk
- PJSIP con WebRTC habilitado.
- WSS activo (certificado TLS valido).
- Extension SIP por usuario.

## Uso
1. Instalar y activar modulo desde Configuracion > Modulos.
2. Asignar permisos `voip_panel.ver`, `voip_panel.usar`, `voip_panel.configurar`.
3. En vista VoIP, guardar usuario SIP, dominio y URL WSS.
4. Usar icono de telefono en topbar para llamar.

## Integracion rapida en otras vistas
Cualquier boton/enlace con atributo `data-voip-call` dispara llamada:

```html
<button data-voip-call="+34900111222">Llamar</button>
```
