# Imagen de producción: Apache entrega el frontend compilado y la API en el mismo dominio.
# Se construye desde la raíz del repositorio (ver compose.yaml).

FROM node:24-alpine AS frontend
WORKDIR /src
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM composer:2 AS librerias
WORKDIR /src
COPY backend/composer.json backend/composer.lock ./
# Las extensiones se comprueban en la imagen final.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY backend/ ./
RUN composer dump-autoload --no-dev --no-scripts --optimize --ignore-platform-reqs

FROM php:8.5-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip gd pcntl \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers expires \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY despliegue/php.ini "$PHP_INI_DIR/conf.d/zz-nautic.ini"
COPY despliegue/apache.conf /etc/apache2/sites-available/000-default.conf
COPY despliegue/entrada.sh /usr/local/bin/entrada

WORKDIR /var/www/html
COPY --from=librerias /src ./
COPY --from=frontend /src/dist ./public
COPY --from=composer:2 /usr/bin/composer /tmp/composer
RUN /tmp/composer check-platform-reqs --no-dev \
    && rm /tmp/composer \
    && php artisan package:discover \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/entrada

ENTRYPOINT ["entrada"]
CMD ["apache2-foreground"]
