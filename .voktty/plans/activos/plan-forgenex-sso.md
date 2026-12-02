# Inicio de sesión con ForgeNEX en CRM

## Alcance y estado (2026-09-24)

El acceso web staff del CRM adopta el OIDC de `panel.forgenex.com` siguiendo
`docs/SSO-integracion.md`. El login local y el portal cliente local permanecen.
El botón web Google y el enlace de perfil antiguos se retiran; el endpoint
legado se conserva porque aún tiene consumidores móviles/contratos históricos.

- [x] Cliente público con PKCE S256, `state` y `nonce` de sesión.
- [x] Callback fijo por `TENANT_DOMAIN` y verificación ES256/JWKS, claims,
  tenant y rol antes de abrir sesión CRM.
- [x] Enlace estable por `sub` en `auth_external_identities`; primer enlace por
  correo verificado solo a administrador activo; `owner`, `partner` y `admin`
  nuevos usan grupo Administrador y cuenta sin contraseña local utilizable.
- [x] Rutas Apache/Nginx, botón e icono local, prueba criptográfica y de
  intercambio sin `client_secret`.
- [ ] Smoke autenticado en tenant `demo.*`: soporte, dueño y segundo acceso por
  `sub`, cuenta sin acceso, callback con `state` alterado y login local.
- [ ] Verificar el build Docker y la migración MySQL en un tenant de ensayo.

## Decisión de permisos

El panel autoriza el acceso a cada tenant. En CRM, los tres roles de panel
`owner`, `partner` y `admin` reciben el grupo Administrador **solo en cuentas
nuevas creadas por SSO**. Una cuenta existente se enlaza por correo únicamente
si ya pertenece a ese grupo y está activa. No se eleva un empleado local por
coincidencia de correo. Las cuentas SSO nuevas no se inscriben en
`time_clock_staff` ni tienen contraseña local recuperable.

## Siguiente paso exacto

Desplegar en un tenant de ensayo con `TENANT_DOMAIN` real, migrar su esquema,
validar la ruta exacta bajo Nginx y ejecutar los cinco casos de la guía con
cuentas reales del panel. Solo después sustituir el botón de producción.
