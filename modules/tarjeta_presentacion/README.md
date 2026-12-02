# Modulo Tarjeta de Presentacion

Modulo externo para crear una tarjeta digital tipo Linktree empresarial por usuario.

## Funcionalidad

- Gestion desde `Mi perfil` (hook `user_profile_cards`).
- Campos de identidad, bio, canales de contacto y enlaces personalizados.
- Subida de foto de perfil y banner apaisado.
- URL publica de la tarjeta y generacion de QR.
- Landing publica moderna orientada a compartir/imprimir QR.

## Contratos

- Vista interna:
  - `tarjeta_presentacion_profile`
- Accion:
  - `save_profile_card` (POST JSON)
- Hook:
  - `user_profile_cards`
- Endpoint publico:
  - `public/card.php` (alias sugerido `tarjeta`)

## Tablas

- `mod_tarjeta_presentacion_cards`

## Permisos

- `tarjeta_presentacion_profile.ver`
- `tarjeta_presentacion_profile.gestionar`

## Notas

- El modulo consulta `public_route_aliases` para construir la URL publica real del QR.
- Si no existe alias publicado manual, usa la ruta canónica del helper: `app_public_url('tarjeta', ['slug' => <slug>])`.
