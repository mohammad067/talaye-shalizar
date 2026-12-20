FROM dunglas/frankenphp:1-php8.4-trixie AS php
WORKDIR /app
RUN install-php-extensions bcmath gd intl opcache pcntl pdo_mysql zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && setcap -r /usr/local/bin/frankenphp

FROM php AS backend
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY artisan ./
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY resources/ resources/
COPY routes/ routes/
RUN mkdir -p bootstrap/cache storage/app/public storage/app/private storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev

FROM node:24-bookworm-slim AS theme
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --include=dev --include=optional --ignore-scripts --no-audit --no-fund
# Tailwind scans the Filament resources installed by Composer.
COPY --from=backend /app/ ./
COPY vite.config.js ./
RUN npm run build && grep -q 'resources/css/filament/admin/theme.css' public/build/manifest.json

FROM php AS runner
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=8000
COPY --from=backend /app/ ./
COPY --from=theme /app/public/build/ ./public/build/
COPY Caddyfile /etc/caddy/Caddyfile
RUN chown -R www-data:www-data storage bootstrap/cache /config /data
USER www-data
RUN frankenphp validate --config /etc/caddy/Caddyfile \
    && test -w storage/framework/views && test -w bootstrap/cache \
    && test -s public/build/manifest.json && test -d public/js/filament
EXPOSE 8000
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
