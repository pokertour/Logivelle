FROM php:8.4-apache-bookworm AS base
WORKDIR /var/www/html
RUN if ! php -m | grep -qx ftp; then docker-php-ext-install ftp; fi && a2enmod rewrite && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

FROM base AS backend
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package*.json .npmrc ./
RUN npm ci
COPY . .
COPY --from=backend /app/vendor ./vendor
RUN npm run build

FROM base
ENV APP_ENV=production APP_DEBUG=false APP_NAME=Logivelle DB_CONNECTION=sqlite DB_DATABASE=/data/logivelle.sqlite LOG_CHANNEL=stderr
COPY --from=backend /app/ ./
COPY --from=assets /app/public/build ./public/build
RUN mkdir /data && chmod -R a+rX . && chown -R www-data:www-data storage bootstrap/cache /data
VOLUME /data
ENTRYPOINT ["sh", "/var/www/html/docker/start.sh"]
CMD ["apache2-foreground"]
