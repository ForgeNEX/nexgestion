# Imagen del CRM NexGestion.
#
# Tres etapas. Las dos primeras no viajan: solo existe la última.
#
#   1. vendor  -> dependencias de Composer
#   2. arbol   -> monta /var/www/html tal y como va a quedar, y le deja los
#                 permisos puestos
#   3. final   -> la imagen que se publica
#
# POR QUÉ LA ETAPA `arbol`
#
# Antes el árbol se montaba dentro de la imagen final y se le arreglaban los
# permisos allí, con un `find ... -exec chmod` sobre todo /var/www/html. En
# Docker eso es carísimo: cambiar el permiso de un fichero que viene de una
# capa anterior lo reescribe ENTERO en la capa nueva. Ese find duplicaba el
# árbol completo y creaba él solo una capa de 1,2 GB sin añadir un byte útil.
#
# Haciéndolo en una etapa previa, la imagen final recibe el árbol ya con sus
# permisos en un único COPY, y la duplicación desaparece.
#
# Dos cosas más que engordaban la imagen y aquí se quedan fuera:
#   - node_modules (469 MB): es material de construcción del front; en el
#     código solo aparece dentro de una lista de exclusión.
#   - docker/ (326 MB): las plantillas de módulos de docker/build se copian a
#     /var/www/html/modules, así que ir además dentro de la imagen era llevar
#     los mismos ficheros dos veces. Nada del código las busca ahí.

# ---------------------------------------------------------------- 1. vendor

FROM php:8.4-cli-bookworm AS vendor

WORKDIR /app

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libzip-dev; \
    docker-php-ext-install -j"$(nproc)" zip; \
    rm -rf /var/lib/apt/lists/*

COPY composer.json composer.lock* ./
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --ignore-platform-req=ext-gd

# ----------------------------------------------------------------- 2. arbol

# Misma base que la etapa anterior: ya está descargada, así que no cuesta nada.
FROM php:8.4-cli-bookworm AS arbol

COPY . /build/html
# Los módulos reales viven en docker/build/modules; en el contexto, modules/
# está excluido salvo la plantilla.
COPY docker/build/modules /build/html/modules
COPY modules/_plantilla /build/html/modules/_plantilla
COPY tests/lib/ui_handwritten_criteria.php /build/html/tests/lib/ui_handwritten_criteria.php
COPY --from=vendor /app/vendor /build/html/vendor

RUN set -eux; \
    # Material de construcción: fuera del árbol que se publica.
    rm -rf /build/html/docker /build/html/node_modules; \
    mkdir -p /build/html/storage/cache /build/html/storage/logs /build/html/uploads; \
    # Permisos normalizados AQUÍ, no en la imagen final. storage y uploads se
    # dejan al margen: son los únicos directorios donde la aplicación escribe.
    find /build/html \
        \( -path /build/html/storage -o -path /build/html/uploads \) -prune \
        -o -type d -exec chmod 755 {} + ; \
    find /build/html \
        \( -path /build/html/storage -o -path /build/html/uploads \) -prune \
        -o -type f -exec chmod 644 {} +

# ----------------------------------------------------------------- 3. final

FROM serversideup/php:8.4-fpm-nginx-bookworm

WORKDIR /var/www/html

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql pdo_sqlite mbstring intl zip gd redis opcache \
    && command -v php >/dev/null \
    && php -v >/dev/null \
    && php -r "if (!extension_loaded('openssl') || !extension_loaded('sodium')) { fwrite(STDERR, 'Faltan las extensiones PHP openssl y/o sodium, obligatorias para las firmas del CRM.'); exit(1); }"

# Configuración de nginx y de PHP. Se traen del contexto, no del árbol de la
# aplicación: así docker/ no tiene que acabar dentro de /var/www/html.
COPY docker/nginx/50-deny-exec-uploads-storage.conf /etc/nginx/server-opts.d/50-deny-exec-uploads-storage.conf
COPY docker/nginx/55-deny-direct-modules.conf /etc/nginx/server-opts.d/55-deny-direct-modules.conf
COPY docker/nginx/60-static-cache-and-buffers.conf /etc/nginx/server-opts.d/60-static-cache-and-buffers.conf
COPY docker/nginx/70-error-pages.conf /etc/nginx/server-opts.d/70-error-pages.conf
COPY docker/php/opcache.prod.ini /usr/local/etc/php/conf.d/99-opcache-prod.ini
COPY docker/php/performance.prod.ini /usr/local/etc/php/conf.d/98-performance-prod.ini

# La aplicación, ya con sus permisos puestos, en una sola capa.
#
# Sin --chown a propósito: el código queda de root y la aplicación corre como
# www-data, así que no puede reescribirse a sí misma. Solo storage y uploads
# cambian de dueño, y son dos directorios vacíos: esa capa no pesa nada.
COPY --from=arbol /build/html /var/www/html

RUN chmod 644 /etc/nginx/server-opts.d/50-deny-exec-uploads-storage.conf \
               /etc/nginx/server-opts.d/55-deny-direct-modules.conf \
               /etc/nginx/server-opts.d/60-static-cache-and-buffers.conf \
               /etc/nginx/server-opts.d/70-error-pages.conf \
    && chown www-data:www-data /etc/nginx/server-opts.d/50-deny-exec-uploads-storage.conf \
                                /etc/nginx/server-opts.d/55-deny-direct-modules.conf \
                                /etc/nginx/server-opts.d/60-static-cache-and-buffers.conf \
                                /etc/nginx/server-opts.d/70-error-pages.conf \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads

ENV APP_ENV=production \
    NGINX_WEBROOT=/var/www/html \
    PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 \
    PHP_FPM_PM_CONTROL=ondemand \
    PHP_FPM_PM_MAX_CHILDREN=30 \
    PHP_FPM_PM_MAX_REQUESTS=500 \
    PHP_FPM_PM_PROCESS_IDLE_TIMEOUT=10s \
    PHP_FPM_CLEAR_ENV=no

USER www-data
