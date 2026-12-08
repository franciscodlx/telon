# syntax=docker/dockerfile:1
# Imagen única de Telón (contexto = raíz del repo):  docker build -t telon .
# El mismo binario corre los 4 roles del compose: web (FrankenPHP), worker (cola), scheduler y reverb.

# 1) Web compilada (React + Vite). El typecheck y las pruebas corren en CI, no aquí.
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources resources
RUN npx vite build

# 2) Dependencias PHP de producción.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 3) Runtime: FrankenPHP (Caddy + PHP 8.4), sin Node ni Composer.
FROM dunglas/frankenphp:1-php8.4-bookworm
RUN install-php-extensions pdo_sqlite intl pcntl opcache bcmath \
  && useradd --uid 1000 --create-home telon \
  && mkdir -p /var/lib/telon \
  && chown -R telon:telon /var/lib/telon /data /config
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-telon.ini
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 deploy/entrypoint.sh /usr/local/bin/telon
WORKDIR /app
COPY --from=vendor --chown=telon:telon /app /app
COPY --from=assets --chown=telon:telon /app/public/build /app/public/build
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite DB_DATABASE=/var/lib/telon/telon.sqlite \
    QUEUE_CONNECTION=database CACHE_STORE=database SESSION_DRIVER=array
USER telon
VOLUME ["/var/lib/telon"]
EXPOSE 7270
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:7270/healthz") ? 0 : 1);'
ENTRYPOINT ["telon"]
CMD ["web"]
