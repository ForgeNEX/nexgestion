# Entrar con la cuenta de ForgeNEX: guía de integración para un producto

**Para quién es esto:** para la persona o la IA que trabaja en el código de un
producto de ForgeNEX (NexGestión en PHP, PantallasCloud en Flask, o uno
nuevo) y tiene que añadirle el botón **«Iniciar sesión con ForgeNEX»**. Está escrita
para leerse sin conocer el repo del panel. Si eres una IA: lee entero antes
de tocar nada, y sigue la lista de comprobación del final.

## Qué se consigue

El cliente de ForgeNEX tiene UNA cuenta, en `https://panel.forgenex.com`
(con Google o con correo y contraseña, y con verificación en dos pasos si la
activó). Con ella entra en el panel y, pulsando «Entrar con ForgeNEX», en
**su** CRM o en **sus** pantallas, sin otra contraseña.

- Solo entra quien tiene derecho a **ese** tenant: su **dueño**, su
  **partner** o **soporte de ForgeNEX**. El panel lo decide; el producto no
  tiene que comprobar la propiedad.
- **El acceso local del producto se queda.** Los empleados del cliente no
  tienen cuenta en el panel: siguen con su usuario y contraseña del producto.
  «Entrar con ForgeNEX» es un botón más, no un sustituto.
- El Agente de IA no usa esto (sus cuentas son las del broker).

## El botón

Como el de Google: **icono de ForgeNEX + «Iniciar sesión con ForgeNEX»**, en
la pantalla de login del producto, encima o debajo del formulario local.

- **Icono**: `https://panel.forgenex.com/marca/forgenex-icono.png` (256×256,
  martillo rojo sobre transparente; vale en fondo claro y oscuro). **Cópialo
  a los estáticos del producto**: no lo enlaces al panel (si el panel no
  contesta, el login del producto no debe verse roto).
- **Muestra y código para copiar**, en claro y en oscuro:
  `https://panel.forgenex.com/marca/boton-sso.html`.
- El botón es un enlace a la ruta de login **del producto**
  (`/auth/forgenex/login`), no al panel: es el producto quien genera `state`,
  `nonce` y PKCE antes de redirigir.
- Texto exacto: «Iniciar sesión con ForgeNEX». 40 px de alto, esquinas
  redondas, icono de 20 px a la izquierda. No lo cambies de color ni le
  quites el icono: el cliente tiene que reconocerlo en todos los productos.

## El protocolo: OpenID Connect estándar

El panel es un proveedor **OpenID Connect** normal. **No escribas el
protocolo a mano: usa la librería OIDC de tu lenguaje** (PHP:
`jumbojett/openid-connect-php` o `league/oauth2-client` + verificación del
JWT; Python/Flask: `Authlib`; Node: `openid-client`). Todo sale del
documento de descubrimiento:

```
https://panel.forgenex.com/.well-known/openid-configuration
```

| dato | valor |
|---|---|
| emisor (`iss`) | `https://panel.forgenex.com` (en el `.env` del tenant: `FORGENEX_SSO_ISSUER`) |
| `client_id` | **el dominio del tenant**, tal cual (`acme.nexgestion.es`): `TENANT_DOMAIN` del `.env` |
| `client_secret` | **ninguno**. Cliente público |
| `redirect_uri` | `https://<TENANT_DOMAIN>/auth/forgenex/callback`, exactamente. Cualquier otra se rechaza |
| flujo | authorization code + **PKCE S256 obligatorio** |
| `scope` | `openid email profile` |
| firma del `id_token` | ES256; claves en `jwks_uri` (`/api/oidc/jwks`) |
| autenticación en `/token` | `none` (sin secreto; manda `client_id` en el cuerpo) |

La ruta de vuelta la declara el producto en su manifiesto del repo webserver
(`products/<producto>/product.toml`, bloque `[sso] callback = "..."`). Para
NexGestión y PantallasCloud ya está: `/auth/forgenex/callback`. Un producto
nuevo tiene que añadir su bloque ahí (pídelo a quien opera ForgeNEX); sin él,
el panel responde «ese servicio todavía no permite entrar con ForgeNEX».

## Qué llega

`id_token` (JWT, válido 5 minutos) y la respuesta de `/userinfo`:

| reclamación | qué es |
|---|---|
| `sub` | **identificador estable de la persona en ForgeNEX**. Es la clave para enlazar con tu usuario |
| `email`, `email_verified` | su correo (verificado: por Google o por un código al registrarse) |
| `name` | su nombre (o el correo si no tiene) |
| `forgenex_role` | `owner` (dueño del tenant), `partner` (su partner) o `admin` (soporte de ForgeNEX) |
| `forgenex_tenant` | el dominio del tenant; tiene que ser el tuyo |
| `nonce` | el que mandaste |

`access_token` (10 minutos) solo sirve para `/userinfo`. No hay
`refresh_token`: el producto abre **su propia sesión** tras el login y no
vuelve a preguntar al panel hasta el siguiente inicio de sesión.

## El flujo, paso a paso

1. **Botón** «Entrar con ForgeNEX» en la pantalla de login → ruta del
   producto, p. ej. `/auth/forgenex/login`, que:
   - genera `state`, `nonce` y un `code_verifier` (43-128 caracteres) y los
     guarda en la **sesión del servidor** (no en la URL);
   - redirige a `authorization_endpoint` con `response_type=code`,
     `client_id=<TENANT_DOMAIN>`, `redirect_uri`, `scope`, `state`, `nonce`,
     `code_challenge=BASE64URL(SHA256(verifier))`,
     `code_challenge_method=S256`.
2. **En el panel** la persona entra si no tenía sesión (Google o clave, 2FA
   si lo tiene) y el panel comprueba que tiene derecho a ese tenant.
3. **Vuelta** a `/auth/forgenex/callback?code=…&state=…&iss=…`:
   - si trae `error`, enséñalo con un mensaje humano y un enlace al login;
   - comprueba que `state` es el guardado (y bórralo: un solo uso);
   - canjea en `token_endpoint` (POST `application/x-www-form-urlencoded`):
     `grant_type=authorization_code`, `code`, `client_id`, `redirect_uri`,
     `code_verifier`;
   - **verifica el `id_token`**: firma con la JWKS, `iss` = emisor, `aud` =
     tu `TENANT_DOMAIN`, `exp` no pasado, `nonce` = el guardado,
     `forgenex_tenant` = tu `TENANT_DOMAIN`. La librería hace casi todo;
     `forgenex_tenant` compruébalo tú.
4. **Enlazar con tu usuario** (la parte que es tuya):
   - busca el usuario por `sub` (guárdalo en una columna, p. ej.
     `forgenex_sub`, única);
   - si no hay ninguno con ese `sub`, **la primera vez** puedes enlazar con
     un usuario existente por `email` (solo si `email_verified` es `true`) y
     guardar el `sub`; desde entonces, siempre por `sub` (el correo puede
     cambiar);
   - si no existe: para `owner`, créalo con **el papel de administrador del
     tenant**; para `partner` y `admin`, decide tú (lo razonable: un usuario
     marcado como externo/soporte con permisos de administración, sin
     aparecer como empleado). Un usuario creado así no tiene contraseña
     local.
5. **Abre tu sesión** como cualquier login y redirige al inicio.

## Lo que NO hay que hacer

- No guardes el `code_verifier` ni el `state` en cookies legibles por el
  navegador ni en la URL: en la sesión del servidor.
- No uses el `access_token` como sesión de tu producto. Tu sesión es tuya.
- No confíes en el correo para decidir quién es sin `sub`.
- No aceptes otra `redirect_uri` ni la construyas con la cabecera `Host`
  de la petición: usa `TENANT_DOMAIN`.
- No quites el login local.
- Si el producto tenía su propio «Entrar con Google» contra un dominio retirado
  del Control Plane: quítalo o conviértelo en
  «Entrar con ForgeNEX». Dos botones de Google con cuentas distintas
  confunden, y el antiguo ya no tiene servidor detrás.

## Esbozos

**Flask (Authlib)**

```python
from authlib.integrations.flask_client import OAuth
oauth = OAuth(app)
dominio = os.environ["TENANT_DOMAIN"]
oauth.register(
    "forgenex",
    server_metadata_url=f'{os.environ["FORGENEX_SSO_ISSUER"]}/.well-known/openid-configuration',
    client_id=dominio,
    client_kwargs={"scope": "openid email profile", "code_challenge_method": "S256",
                   "token_endpoint_auth_method": "none"},
)

@app.get("/auth/forgenex/login")
def forgenex_login():
    return oauth.forgenex.authorize_redirect(f"https://{dominio}/auth/forgenex/callback")

@app.get("/auth/forgenex/callback")
def forgenex_callback():
    token = oauth.forgenex.authorize_access_token()     # state, PKCE, firma, iss, aud, nonce
    datos = token["userinfo"]
    if datos.get("forgenex_tenant") != dominio:
        abort(403)
    usuario = enlazar_usuario(datos["sub"], datos["email"], datos.get("email_verified"),
                              datos.get("name"), datos["forgenex_role"])
    login_user(usuario)                                 # tu sesión de siempre
    return redirect("/")
```

**PHP (sin framework)**, con `jumbojett/openid-connect-php`:

```php
$oidc = new Jumbojett\OpenIDConnectClient(getenv('FORGENEX_SSO_ISSUER'), getenv('TENANT_DOMAIN'), null);
$oidc->setRedirectURL('https://' . getenv('TENANT_DOMAIN') . '/auth/forgenex/callback');
$oidc->addScope(['openid', 'email', 'profile']);
$oidc->setCodeChallengeMethod('S256');        // PKCE
$oidc->authenticate();                        // redirige y, a la vuelta, canjea y verifica
$c = $oidc->getVerifiedClaims();
if (($c->forgenex_tenant ?? '') !== getenv('TENANT_DOMAIN')) { http_response_code(403); exit; }
$usuario = enlazar_usuario($c->sub, $c->email, $c->email_verified, $c->name, $c->forgenex_role);
// ... tu session_regenerate_id() y login de siempre
```

(Comprueba en la versión que instales que PKCE está activo y que no manda
`client_secret`; con cliente público el `/token` lo rechazaría.)

## Cómo probarlo

1. En tu tenant de pruebas (un `demo.*`), con una cuenta de soporte
   (administrador del panel): «Entrar con ForgeNEX» → debe entrar con papel
   `admin`.
2. Con la cuenta del **dueño** del tenant (se asigna en el panel, ficha de la
   instancia → Cliente y cobro → Dueño): entra con `owner`, y la segunda vez
   reutiliza el mismo usuario (por `sub`).
3. Con una cuenta que NO es dueña: el panel enseña «Tu cuenta no tiene acceso
   a ese servicio» y **no vuelve** al producto.
4. Toca el `state` en la URL de vuelta: tu callback tiene que rechazarlo.
5. El login local sigue funcionando.

El propio proveedor tiene su prueba en el repo webserver:
`panel/pruebas/oidc.mts` (hace de producto contra producción).

## Lista de comprobación

- [ ] Botón «Iniciar sesión con ForgeNEX» con el icono (ver «El botón»), y el
  Google antiguo quitado o sustituido.
- [ ] `/auth/forgenex/login` y `/auth/forgenex/callback`.
- [ ] `client_id` = `TENANT_DOMAIN`; `redirect_uri` exacta; PKCE S256; sin
  secreto.
- [ ] Verificación: firma (JWKS), `iss`, `aud`, `exp`, `nonce`, `state`,
  `forgenex_tenant`.
- [ ] Usuario enlazado por `sub` (columna nueva); por correo solo la primera
  vez y con `email_verified`.
- [ ] Papel: `owner` → administrador del tenant; `partner`/`admin` según
  decidas, documentado en tu repo.
- [ ] El login local intacto.
- [ ] Probado con los cinco casos de arriba.
