#!/bin/bash
set -euo pipefail

SIDE=${SIDE:?SIDE is required}
WEB_SERVER=${WEB_SERVER:-nginx}
PHP_WORKERS=${PHP_WORKERS:-4}
NGINX_WORKERS=${NGINX_WORKERS:-2}
APACHE_WORKERS=${APACHE_WORKERS:-4}

php -r '
$minimum = "8.5.12";
$required = ["curl", "json", "mbstring", "pdo", "pdo_sqlite", "sqlite3", "pdo_mysql", "pdo_pgsql"];
if (version_compare(PHP_VERSION, $minimum, "<")) {
    fwrite(STDERR, "PHP " . PHP_VERSION . " is below " . $minimum . PHP_EOL);
    exit(1);
}
$missing = array_values(array_filter($required, static fn (string $extension): bool => !extension_loaded($extension)));
if ([] !== $missing) {
    fwrite(STDERR, "Missing PHP extensions: " . implode(", ", $missing) . PHP_EOL);
    exit(1);
}
'

case "$SIDE" in
    nativa)
        mkdir -p /app/storage/sessions /app/storage/cache /app/storage/logs /app/storage/data /app/storage/uploads
        ln -sfn /dev/null /app/storage/logs/php-error.log 2>/dev/null || true
        chown -R www-data:www-data /app/storage 2>/dev/null || true
        ;;
    laravel)
        mkdir -p /app/storage/framework/sessions /app/storage/framework/cache/data /app/storage/framework/views /app/storage/logs /app/storage/data /app/bootstrap/cache
        chown -R www-data:www-data /app/storage /app/bootstrap/cache 2>/dev/null || true
        ;;
    symfony)
        mkdir -p /app/var/sessions /app/var/cache /app/var/log
        chown -R www-data:www-data /app/var 2>/dev/null || true
        if [ -x /app/bin/console ] || [ -f /app/bin/console ]; then
            APP_ENV=prod APP_DEBUG=0 php /app/bin/console cache:warmup --env=prod >/dev/null 2>&1 || true
            chown -R www-data:www-data /app/var 2>/dev/null || true
        fi
        ;;
esac

sed \
    -e "s/__PHP_WORKERS__/${PHP_WORKERS}/g" \
    -e "s/__SIDE__/${SIDE}/g" \
    /opt/bench-php/php-fpm.pool.conf > /usr/local/etc/php-fpm.d/www.conf

if [ "$SIDE" = "nativa" ]; then
    echo 'php_admin_value[auto_prepend_file] = /opt/bench-php/nativa-prepend.php' >> /usr/local/etc/php-fpm.d/www.conf
fi

if [ "$WEB_SERVER" = "nginx" ]; then
    sed -e "s/__NGINX_WORKERS__/${NGINX_WORKERS}/g" /opt/bench-php/nginx.conf > /etc/nginx/nginx.conf
else
    # event MPM keeps a thread for every lingering close and every keepalive
    # handoff. With thread count equal to the concurrency it closes kept-alive
    # connections under load; 4x the base worker count keeps the headroom
    # above connection churn.
    APACHE_THREADS=$((APACHE_WORKERS * 4))
    sed \
        -e "s/__APACHE_WORKERS__/${APACHE_WORKERS}/g" \
        -e "s/__APACHE_THREADS__/${APACHE_THREADS}/g" \
        /opt/bench-php/mpm_event.conf > /etc/apache2/mods-available/mpm_event.conf
    sed -e "s/__APACHE_WORKERS__/${APACHE_WORKERS}/g" /opt/bench-php/apache.conf > /etc/apache2/sites-available/000-default.conf
    a2ensite 000-default >/dev/null 2>&1 || true
fi

php-fpm -F &
FPM_PID=$!

if [ "$WEB_SERVER" = "nginx" ]; then
    nginx -g 'daemon off;' &
else
    # Debian's apache2 binary needs the APACHE_* variables from envvars and
    # the run and lock directories, which package postinst creates on a host
    # but not in a fresh container image.
    # envvars reads APACHE_CONFDIR without a default and this script runs
    # with set -u.
    export APACHE_CONFDIR=${APACHE_CONFDIR:-/etc/apache2}
    . /etc/apache2/envvars
    mkdir -p "$APACHE_RUN_DIR" "$APACHE_LOCK_DIR"
    apache2 -DFOREGROUND &
fi
WEB_PID=$!

trap 'kill "$FPM_PID" "$WEB_PID" 2>/dev/null || true; wait 2>/dev/null || true' TERM INT

STATUS=0
wait -n "$FPM_PID" "$WEB_PID" || STATUS=$?
kill "$FPM_PID" "$WEB_PID" 2>/dev/null || true
exit "$STATUS"
