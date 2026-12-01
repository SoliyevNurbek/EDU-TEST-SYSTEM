# EDU Test backend — Laravel API (nginx + php-fpm in one image).
# The same image runs three Coolify services by overriding the command:
#   web        (default)                         -> serves /api/v1 on port 8080
#   worker     php artisan queue:work --tries=3  -> queued jobs / notifications
#   scheduler  php artisan schedule:work         -> expired-attempt finalization etc.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM serversideup/php:8.3-fpm-nginx AS runtime

ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_STORAGE_LINK=false \
    SSL_MODE=off

WORKDIR /var/www/html
COPY --chown=www-data:www-data --from=vendor /app /var/www/html

USER root
# gd: required by phpoffice/phpspreadsheet (and used by dompdf for images); the
# vendor stage installs with --ignore-platform-reqs, CI checks the result.
# mbstring: native instead of the much slower symfony polyfill.
RUN install-php-extensions gd mbstring
RUN rm -rf tests .env .env.* database/database.sqlite \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://localhost:8080/up || exit 1
