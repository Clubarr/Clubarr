# syntax=docker/dockerfile:1
# Clubarr: one container with nginx, PHP-FPM, the scheduler and the queue.
# Everything that must be kept lives in /config.

# One Alpine release and one PHP for building and for running, so Composer
# checks the real PHP version and extensions (no --ignore-platform-reqs).
ARG ALPINE_VERSION=3.24
ARG PHP=php84
# The PHP extensions Clubarr runs with (Alpine packages "$PHP-<name>").
ARG PHP_EXTENSIONS="bcmath ctype curl dom fileinfo gd iconv intl mbstring opcache openssl pcntl pdo pdo_mysql pdo_pgsql pdo_sqlite phar posix session simplexml sodium sqlite3 tokenizer xml xmlreader xmlwriter zip"

FROM --platform=$BUILDPLATFORM composer:2.11 AS composer

# PHP code is the same on every platform: install it natively, once.
FROM --platform=$BUILDPLATFORM alpine:${ALPINE_VERSION} AS vendor
ARG PHP
ARG PHP_EXTENSIONS
RUN apk add --no-cache "$PHP" $(for e in $PHP_EXTENSIONS; do printf '%s-%s ' "$PHP" "$e"; done) \
 && ln -sf "/usr/bin/$PHP" /usr/bin/php
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
# Only what runs is kept: no tests, docs, build tooling or Vue sources (compiled below).
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
 && composer check-platform-reqs --no-dev --no-interaction \
 && rm -rf tests docs docker .github unraid resources/js resources/css node_modules \
      package.json package-lock.json vite.config.js phpunit.xml phpstan.neon .env* database/*.sqlite* \
 && find vendor -type d -name .git -prune -exec rm -rf {} +

FROM --platform=$BUILDPLATFORM node:26-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# Alpine's own PHP packages: built already for every platform, so nothing is
# compiled here (an arm64 image builds in minutes instead of ~20).
FROM alpine:${ALPINE_VERSION}
ARG PHP
ARG PHP_EXTENSIONS
ARG VERSION=dev
LABEL org.opencontainers.image.title="Clubarr Next" \
      org.opencontainers.image.description="Invitations, accounts and a member page for Plex, Jellyfin, Emby and Silo" \
      org.opencontainers.image.licenses="AGPL-3.0-or-later" \
      org.opencontainers.image.source="https://github.com/Lolles1911/Clubarr-next" \
      org.opencontainers.image.version="${VERSION}"

RUN apk add --no-cache nginx supervisor su-exec shadow tzdata ca-certificates \
      "$PHP" "$PHP-fpm" $(for e in $PHP_EXTENSIONS; do printf '%s-%s ' "$PHP" "$e"; done) \
 && ln -sf "/usr/bin/$PHP" /usr/bin/php \
 && ln -sf "/usr/sbin/php-fpm${PHP#php}" /usr/sbin/php-fpm \
 && addgroup -g 1000 clubarr && adduser -D -H -u 1000 -G clubarr -s /sbin/nologin clubarr

COPY docker/php.ini /etc/${PHP}/conf.d/zz-clubarr.ini
COPY docker/php-fpm.conf /etc/${PHP}/php-fpm.d/zz-clubarr.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/clubarr-entrypoint

WORKDIR /app
# The code stays root's; Clubarr (php-fpm, queue, scheduler) may only write its storage.
COPY --from=vendor /app /app
COPY --from=frontend /app/public/build /app/public/build
# Keep the release version in the image itself, outside the persistent /config.
# Non-release builds (dev, main) keep the source version for plugin compatibility.
RUN php -r '$version = ltrim($argv[1], "vV"); if (preg_match("/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/D", $version)) { if (file_put_contents("/app/.build-version", $version.PHP_EOL) === false) exit(1); }' "$VERSION"
RUN chown -R clubarr:clubarr /app/storage /app/bootstrap/cache

ENV APP_ENV=production \
    APP_NAME="Clubarr Next" \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/config/clubarr.sqlite \
    SESSION_DRIVER=database \
    SESSION_ENCRYPT=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    CLUBARR_SETUP_TOKEN_PATH=/config/setup-token \
    CLUBARR_PLUGINS_PATH=/config/plugins \
    PUID=1000 \
    PGID=1000 \
    TZ=UTC

VOLUME /config
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1

# supervisord stops the programs gracefully on SIGTERM (see docker/supervisord.conf);
# give it about 30 s: docker run --stop-timeout 30, or stop_grace_period in Compose.
STOPSIGNAL SIGTERM
ENTRYPOINT ["clubarr-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
