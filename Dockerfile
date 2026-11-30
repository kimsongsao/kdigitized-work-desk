# syntax=docker/dockerfile:1.7
#
# WorkDesk production image, built in stages:
#   assets  – compiles CSS/JS with Vite
#   vendor  – installs PHP packages with Composer
#   app     – PHP-FPM with the app (also used for the queue worker and scheduler)
#   web     – Nginx serving public files and passing PHP requests to the app

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

FROM node:${NODE_VERSION}-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
# The Inter and Kantumruy Pro fonts are committed (see resources/fonts/README.md), so the build never needs to
# reach fonts.bunny.net. That server is often blocked on company networks.
RUN mkdir -p node_modules/.cache/laravel-vite-plugin \
    && cp -r resources/fonts/vite-cache node_modules/.cache/laravel-vite-plugin/fonts \
    && npm run build

FROM composer:2 AS vendor
# Set COMPOSER_DEV=1 to include dev packages (needed for `db:seed` demo data on a test server).
ARG COMPOSER_DEV=0
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader --ignore-platform-reqs \
    $( [ "$COMPOSER_DEV" = "1" ] || echo --no-dev )

FROM php:${PHP_VERSION}-fpm-alpine AS app
ARG COMPOSER_DEV=0

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
# PHP ships its own time zone data, and the entrypoint waits for the database with PHP itself,
# so no extra Alpine packages are needed.
RUN install-php-extensions pdo_pgsql gd intl zip opcache pcntl bcmath

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-workdesk.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-workdesk.conf
COPY docker/php/entrypoint.sh /usr/local/bin/workdesk-entrypoint

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /build/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /build/public/build ./public/build

RUN composer dump-autoload --optimize --classmap-authoritative $( [ "$COMPOSER_DEV" = "1" ] || echo --no-dev ) \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn /var/www/html/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/workdesk-entrypoint

USER www-data
EXPOSE 9000
ENTRYPOINT ["workdesk-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.27-alpine AS web
COPY docker/nginx/http.conf docker/nginx/https.conf docker/nginx/app.conf docker/nginx/php.conf docker/nginx/acme.conf /etc/nginx/workdesk/
COPY docker/nginx/select-config.sh /docker-entrypoint.d/40-workdesk-config.sh
COPY --from=app /var/www/html/public /var/www/html/public
RUN chmod +x /docker-entrypoint.d/40-workdesk-config.sh \
    && rm -f /etc/nginx/conf.d/default.conf
