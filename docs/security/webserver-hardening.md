# Hardening Webserver: uploads/storage

Objetivo: impedir ejecucion de scripts en directorios escribibles por la aplicacion (`/uploads`, `/storage`).

## Errores 403 del servidor

Los bloqueos producidos por el servidor web deben delegarse al contrato común
`error.php?code=403` para que el usuario vea la experiencia visual del CRM y
se conserve el estado HTTP `403`. Esta delegación no sustituye los controles
de autorización PHP ni convierte un acceso denegado en un acceso permitido.

En Apache se configura en el `.htaccess` raíz mediante `ErrorDocument 403`.
En la imagen Docker se instala `docker/nginx/70-error-pages.conf`, que incluye
`error_page 403`. Si un proxy perimetral (por ejemplo, un Nginx externo o
NPMplus) bloquea la petición antes de llegar al contenedor, esa capa debe
delegar también su 403; el CRM no puede modificar una respuesta que nunca
alcanza su servidor de aplicación.

## Docker (imagen oficial de este repo)

Ya queda aplicado en build con:

- `docker/nginx/50-deny-exec-uploads-storage.conf`
- `COPY ... /etc/nginx/server-opts.d/`

Bloquea ejecucion de `php`, `phtml`, `phar`, `cgi`, `pl`, `py`, `sh`, `bash` dentro de `/uploads` y `/storage`.

## Self-hosted con Nginx

Añadir dentro del `server { ... }`:

```nginx
location ~* ^/(?:uploads|storage)/.*\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh|bash)$ {
    deny all;
    return 403;
}
```

Y mantener el handler PHP general separado:

```nginx
location ~ \.php$ {
    fastcgi_pass   127.0.0.1:9000;
    fastcgi_index  index.php;
    fastcgi_param  SCRIPT_FILENAME  $document_root$fastcgi_script_name;
    include        fastcgi_params;
}
```

## Self-hosted con Apache

En el VirtualHost del sitio (recomendado):

```apache
<Directory "/var/www/html/uploads">
    php_admin_flag engine off
    <FilesMatch "\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|bash)$">
        Require all denied
    </FilesMatch>
</Directory>

<Directory "/var/www/html/storage">
    php_admin_flag engine off
    <FilesMatch "\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|bash)$">
        Require all denied
    </FilesMatch>
</Directory>
```

Si no puedes tocar VirtualHost y usas `.htaccess` con `AllowOverride All`, coloca este contenido en `/uploads/.htaccess` y `/storage/.htaccess`:

```apache
php_flag engine off
<FilesMatch "\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|bash)$">
    Require all denied
</FilesMatch>
```
