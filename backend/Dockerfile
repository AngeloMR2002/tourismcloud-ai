# syntax=docker/dockerfile:1.7
#
# backend: PHP 8.4 + Apache, sin privilegios de root y escuchando en $PORT (8080 por
# defecto, el mismo que espera Cloud Run). La configuración llega por variables de entorno.

# --- Base común: PHP con las extensiones que usa el servicio y Apache apuntando a public/ ---
FROM php:8.4-apache AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql opcache

# APACHE_MAX_WORKERS: procesos simultáneos. Debe quedar por debajo del cupo de conexiones a la base
# de datos del servicio (docker/postgres/limites-por-servicio.sql), para que un pico espere en Apache.
ENV PORT=8080 \
    APACHE_MAX_WORKERS=25
RUN <<'EOF'
set -eu
cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
# Los valores de serie (2 MB por archivo) descartan las portadas de destinos, actividades y rutas, que admiten
# hasta 5 MB. La petición completa queda en 10 MB, el mismo límite que el gateway (client_max_body_size).
printf 'upload_max_filesize = 5M\npost_max_size = 10M\n' > "$PHP_INI_DIR/conf.d/tourismcloud-cargas.ini"
sed -ri 's!^Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf
sed -ri 's!^(\s*MaxRequestWorkers\s+).*!\1${APACHE_MAX_WORKERS}!' /etc/apache2/mods-available/mpm_prefork.conf
sed -ri -e 's!<VirtualHost \*:80>!<VirtualHost *:${PORT}>!' \
        -e 's!DocumentRoot /var/www/html!DocumentRoot /var/www/html/public!' \
        -e 's!CustomLog .*!CustomLog /proc/self/fd/1 tourismcloud!' \
        /etc/apache2/sites-available/000-default.conf
cat > /etc/apache2/conf-available/tourismcloud.conf <<'CONF'
ServerName localhost
ServerTokens Prod
ServerSignature Off
# Sin conexiones persistentes: con procesos limitados (APACHE_MAX_WORKERS), una conexión que reutiliza
# su proceso acapararía ese proceso y dejaría al resto de clientes sin atender. Detrás del gateway, abrir
# una conexión por petición en la red interna cuesta poco y reparte los procesos de forma equitativa.
KeepAlive Off
# Registra el identificador de petición que asigna el gateway, para seguir una petición entre servicios.
LogFormat "%h %l %u %t \"%r\" %>s %O %D \"%{X-Request-ID}i\"" tourismcloud
<Directory /var/www/html/public>
    AllowOverride All
    Require all granted
</Directory>
CONF
a2enconf tourismcloud
a2enmod rewrite
# Apache se ejecuta como www-data: necesita escribir en sus directorios de ejecución.
chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2
EOF

WORKDIR /var/www/html

# --- Dependencias de Composer, sin paquetes de desarrollo ---
FROM base AS dependencias
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --no-interaction

# --- Recursos de la interfaz (Vite + Tailwind). Tailwind lee vistas de vendor/, por eso parte de las dependencias ---
FROM node:22-alpine AS recursos
WORKDIR /app
COPY package.json package-lock.json ./
# npm ci instala exactamente las versiones de package-lock.json. Las dependencias opcionales se
# conservan porque incluyen los binarios nativos de Vite para Linux.
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY --from=dependencias /var/www/html ./
RUN npm run build

# --- Imagen final ---
FROM base

COPY <<'EOF' /usr/local/bin/iniciar-servicio
#!/bin/sh
# Prepara Laravel con la configuración del entorno y ejecuta el comando del contenedor.
set -eu
php artisan config:cache --no-interaction > /dev/null
# Las migraciones se ejecutan como tarea aparte (docker-compose, Cloud Run Job o Job de Kubernetes), una vez
# por despliegue. EJECUTAR_MIGRACIONES=true solo es adecuado con una única instancia: varias a la vez competirían.
if [ "${EJECUTAR_MIGRACIONES:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi
exec "$@"
EOF

COPY --from=dependencias --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=recursos --chown=www-data:www-data /app/public/build /var/www/html/public/build
RUN <<'EOF'
set -eu
chmod 0755 /usr/local/bin/iniciar-servicio
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
# Archivos públicos heredados del monolito, servidos con asset('storage/...').
ln -sfn ../storage/app/public public/storage
chown -R www-data:www-data storage bootstrap/cache public/storage
EOF

USER www-data
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=5 \
    CMD curl -fsS "http://127.0.0.1:${PORT}/up" > /dev/null || exit 1
ENTRYPOINT ["iniciar-servicio"]
CMD ["apache2-foreground"]
