# syntax=docker/dockerfile:1

# --- PHP runtime shared by the vendor and final stages -----------------------
FROM php:8.4-fpm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions bcmath exif gd gmp imagick intl opcache pcntl pdo_mysql soap zip
RUN install-php-extensions calendar

WORKDIR /var/www/html

# --- Composer dependencies ---------------------------------------------------
FROM base AS vendor

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# composer-merge-plugin reads plugins/*/*/composer.json and the optimized
# autoloader scans these directories, so the sources must be there first.
COPY composer.json composer.lock ./
COPY app app
COPY database database
COPY plugins plugins

RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader

# --- Front-end assets --------------------------------------------------------
FROM node:22-slim AS assets

WORKDIR /var/www/html

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

# The Filament themes import CSS from vendor/ and scan the Blade/PHP sources.
COPY . .
COPY --from=vendor /var/www/html/vendor vendor
RUN npm run build

# --- Final image -------------------------------------------------------------
FROM base

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl nginx supervisor \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default /var/www/html/index.nginx-debian.html \
    && rm -f /usr/local/etc/php-fpm.d/*.conf \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log \
    && mkdir -p /run/php

COPY docker/openship/php.ini /usr/local/etc/php/conf.d/99-aureus.ini
COPY docker/openship/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/openship/nginx.conf /etc/nginx/conf.d/aureus.conf
COPY docker/openship/supervisord.conf /etc/supervisor/supervisord.conf
COPY --chmod=755 docker/openship/entrypoint.sh /usr/local/bin/entrypoint.sh

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor vendor
COPY --chown=www-data:www-data --from=assets /var/www/html/public/build public/build
COPY --chown=www-data:www-data --from=assets /var/www/html/public/css/filament public/css/filament

RUN mkdir -p storage/app/public storage/logs bootstrap/cache \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && chown www-data:www-data . \
    && chown -R www-data:www-data storage bootstrap/cache \
    && setpriv --reuid=www-data --regid=www-data --init-groups sh -c '\
        php artisan package:discover --ansi \
        && php artisan filament:assets \
        && php artisan vendor:publish --tag=laravel-assets --force --ansi'

EXPOSE 80

# The first boot runs the ERP installer before Nginx starts.
HEALTHCHECK --interval=30s --timeout=5s --start-period=300s --retries=3 \
    CMD curl -fsS http://127.0.0.1/health || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]
