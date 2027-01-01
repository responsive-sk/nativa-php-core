ARG PHP_IMAGE=php:8.5.12-fpm-bookworm
ARG COMPOSER_IMAGE=composer:2.8.3

FROM ${PHP_IMAGE} AS base
ARG NGINX_IMAGE
ARG APACHE_IMAGE
LABEL benchmark.nginx.image="${NGINX_IMAGE}"
LABEL benchmark.apache.image="${APACHE_IMAGE}"

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        nginx \
        apache2 \
        libpq-dev \
        curl \
        ca-certificates \
        procps \
        findutils \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && { a2dismod -f mpm_prefork mpm_worker >/dev/null 2>&1 || true; } \
    && a2enmod mpm_event proxy proxy_fcgi rewrite setenvif headers >/dev/null 2>&1 \
    && { a2dissite 000-default >/dev/null 2>&1 || true; } \
    && rm -rf /var/lib/apt/lists/*

COPY bin/lab/bench /opt/bench
COPY bin/lab/docker/php /opt/bench-php
RUN chmod 755 /opt/bench-php/entrypoint.sh

FROM base AS nativa-builder
ARG PAGE_CACHE=false
WORKDIR /src
COPY . /src
RUN bash bin/build/build-dist.sh --to /dist --skip-assets --skip-smoke \
    && cp bin/lab/core.env /dist/.env \
    && sed -i \
        -e 's/^APP_ENV=.*/APP_ENV=production/' \
        -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
        /dist/.env \
    && if [ "$PAGE_CACHE" = "true" ]; then \
        sed -i -e 's/^PAGE_CACHE=.*/PAGE_CACHE=true/' /dist/.env; \
        if grep -q '^PAGE_CACHE_TTL=' /dist/.env; then \
            sed -i -e 's/^PAGE_CACHE_TTL=.*/PAGE_CACHE_TTL=3600/' /dist/.env; \
        else \
            echo 'PAGE_CACHE_TTL=3600' >> /dist/.env; \
        fi; \
    fi \
    && mkdir -p /dist/storage/sessions /dist/storage/cache /dist/storage/logs /dist/storage/data

FROM base AS nativa-app
ARG SIDE=nativa
ARG WEB_SERVER=nginx
LABEL benchmark.side="${SIDE}"
LABEL benchmark.web_server="${WEB_SERVER}"
WORKDIR /app
COPY --from=nativa-builder /dist /app
ENV SIDE=nativa
EXPOSE 8080
ENTRYPOINT ["/opt/bench-php/entrypoint.sh"]

FROM ${COMPOSER_IMAGE} AS laravel-builder
ARG LARAVEL_VERSION=13.11.0
WORKDIR /app
RUN composer create-project "laravel/laravel:${LARAVEL_VERSION}" /app --no-interaction --prefer-dist --no-progress \
    && composer install --no-dev --optimize-autoloader --no-interaction --no-progress
COPY bin/lab/bench /opt/bench
RUN mkdir -p resources/views \
    && cp /opt/bench/laravel/routes.php routes/web.php \
    && cp /opt/bench/laravel/bench-page.blade.php resources/views/bench-page.blade.php \
    && sed -i \
        -e 's/^APP_ENV=.*/APP_ENV=production/' \
        -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
        -e 's/^SESSION_DRIVER=.*/SESSION_DRIVER=file/' \
        -e 's/^CACHE_STORE=.*/CACHE_STORE=array/' \
        -e 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/' .env \
    && { grep -q '^APP_ENV=' .env || echo 'APP_ENV=production' >> .env; } \
    && { grep -q '^APP_DEBUG=' .env || echo 'APP_DEBUG=false' >> .env; } \
    && { grep -q '^SESSION_DRIVER=' .env || echo 'SESSION_DRIVER=file' >> .env; } \
    && { grep -q '^CACHE_STORE=' .env || echo 'CACHE_STORE=array' >> .env; } \
    && { grep -q '^QUEUE_CONNECTION=' .env || echo 'QUEUE_CONNECTION=sync' >> .env; } \
    && php artisan config:cache

FROM base AS laravel-app
ARG SIDE=laravel
ARG WEB_SERVER=nginx
LABEL benchmark.side="${SIDE}"
LABEL benchmark.web_server="${WEB_SERVER}"
WORKDIR /app
COPY --from=laravel-builder /app /app
ENV SIDE=laravel
EXPOSE 8080
ENTRYPOINT ["/opt/bench-php/entrypoint.sh"]

FROM ${COMPOSER_IMAGE} AS symfony-builder
ARG SYMFONY_VERSION=8.2.99
WORKDIR /app
RUN composer create-project "symfony/skeleton:${SYMFONY_VERSION}" /app --no-interaction --prefer-dist --no-progress \
    && composer require symfony/framework-bundle symfony/twig-bundle --no-interaction --no-progress \
    && composer install --no-dev --optimize-autoloader --no-interaction --no-progress
COPY bin/lab/bench /opt/bench
RUN mkdir -p config/packages src/Controller templates var \
    && cp /opt/bench/symfony/BenchController.php src/Controller/BenchController.php \
    && cp /opt/bench/symfony/routes.yaml config/routes.yaml \
    && cp /opt/bench/symfony/bench_page.html.twig templates/bench_page.html.twig \
    && cp /opt/bench/symfony/framework.yaml config/packages/framework.yaml \
    && cp /opt/bench/symfony/twig.yaml config/packages/twig.yaml \
    && sed -i \
        -e 's/^APP_ENV=.*/APP_ENV=prod/' \
        -e 's/^APP_DEBUG=.*/APP_DEBUG=0/' .env \
    && { grep -q '^APP_ENV=' .env || echo 'APP_ENV=prod' >> .env; } \
    && { grep -q '^APP_DEBUG=' .env || echo 'APP_DEBUG=0' >> .env; } \
    && php bin/console cache:warmup --env=prod

FROM base AS symfony-app
ARG SIDE=symfony
ARG WEB_SERVER=nginx
LABEL benchmark.side="${SIDE}"
LABEL benchmark.web_server="${WEB_SERVER}"
WORKDIR /app
COPY --from=symfony-builder /app /app
ENV SIDE=symfony
EXPOSE 8080
ENTRYPOINT ["/opt/bench-php/entrypoint.sh"]
