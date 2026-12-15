# syntax=docker/dockerfile:1

# Pin patch release for PHP security advisories (php2shell + 2026-11-19).
# Bump the patch when pulling newer official php:8.5.*-bookworm images.
FROM php:8.5.13-cli-bookworm AS vendor

RUN php -r 'exit(version_compare(PHP_VERSION, "8.5.13", ">=") ? 0 : 1);' \
    && apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libpng-dev \
        libwebp-dev \
        libavif-dev \
        libaom-dev \
        libdav1d-dev \
        libzip-dev \
        libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" \
        exif \
        gd \
        intl \
        pdo_pgsql \
        zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist

COPY . .

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

FROM node:24-alpine AS assets

WORKDIR /app

ARG VITE_REVERB_APP_KEY=
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ARG VITE_APP_NAME=nerdik

ENV VITE_REVERB_APP_KEY="${VITE_REVERB_APP_KEY}"
ENV VITE_REVERB_HOST="${VITE_REVERB_HOST}"
ENV VITE_REVERB_PORT="${VITE_REVERB_PORT}"
ENV VITE_REVERB_SCHEME="${VITE_REVERB_SCHEME}"
ENV VITE_APP_NAME="${VITE_APP_NAME}"

COPY package.json package-lock.json ./
RUN npm ci

COPY --from=vendor /app /app

RUN npm run build

FROM php:8.5.13-fpm-bookworm AS runtime

RUN php -r 'exit(version_compare(PHP_VERSION, "8.5.13", ">=") ? 0 : 1);' \
    && apt-get update && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        gosu \
        nginx \
        supervisor \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libavif-dev \
        libaom-dev \
        libdav1d-dev \
        libpq-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install \
        bcmath \
        exif \
        gd \
        intl \
        pcntl \
        pdo_pgsql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false $PHPIZE_DEPS \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY docker/production/conf.d/ /usr/local/etc/php/conf.d/
# zz- prefix: override stock www.conf pool sizing after image defaults.
COPY docker/production/php-fpm/zz-nerdik.conf /usr/local/etc/php-fpm.d/zz-nerdik.conf

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

COPY docker/production/nginx/default.conf /etc/nginx/sites-available/default
COPY docker/production/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/production/entrypoint.sh /usr/local/bin/entrypoint

RUN ln -sf /etc/nginx/sites-available/default /etc/nginx/sites-enabled/default \
    && rm -f /etc/nginx/sites-enabled/default.bak \
    && chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    LOG_CHANNEL=stderr

RUN php artisan package:discover --ansi \
    && php artisan filament:upgrade --ansi

ENTRYPOINT ["/usr/local/bin/entrypoint"]

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
