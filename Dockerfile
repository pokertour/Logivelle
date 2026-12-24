FROM dunglas/frankenphp:1-php8.4-alpine AS base
WORKDIR /app
RUN apk upgrade --no-cache busybox busybox-binsh ssl_client \
    && apk add --no-cache su-exec curl openssl zstd \
    && openssl list -signature-algorithms | grep -q ML-DSA-65 \
    && install-php-extensions pcntl ftp opcache sodium pdo_pgsql pdo_mysql redis \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

FROM base AS backend
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
RUN apk add --no-cache unzip
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

FROM node:22-alpine AS assets
WORKDIR /app
COPY package*.json .npmrc ./
RUN npm ci
COPY . .
COPY --from=backend /app/vendor ./vendor
RUN npm run build

FROM base
RUN apk add --no-cache s6-overlay redis && test -x /init && id redis
ENV APP_ENV=production APP_DEBUG=false APP_NAME=Logivelle DB_CONNECTION=sqlite DB_DATABASE=/data/logivelle.sqlite LOG_CHANNEL=stderr
COPY --from=backend /app/ ./
COPY --from=assets /app/public/build ./public/build
ENV REDIS_CLIENT=phpredis REDIS_HOST=/run/logivelle/redis.sock REDIS_PORT=0
ENV LOGIVELLE_GEO_ROOT=/data/geo OCTANE_SERVER=frankenphp LOGIVELLE_ARCHIVE_ROOT=/data/archives XDG_CONFIG_HOME=/tmp/config XDG_DATA_HOME=/tmp/data
RUN touch /app/.logivelle-container && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/ \
    && mkdir -p /data && chmod -R a+rX . && chown -R www-data:www-data storage bootstrap/cache /data
ARG REVISION
ENV LOGIVELLE_REVISION=$REVISION
VOLUME /data
EXPOSE 8000
HEALTHCHECK --interval=10s --timeout=5s --start-period=15s --retries=5 CMD ["sh", "/app/docker/health.sh"]
ENTRYPOINT ["sh", "/app/docker/start.sh"]
CMD ["standalone"]
