---
title: "Docker benchmark Nativa PHP proti Laravelu a Symfony ... diel 3: kód laboratória od obrazu po štatistiku"
date: "2027-01-02"
version: "1.0.0"
series: "Nativa PHP benchmark"
series-part: "3"
tags: ["php", "performance", "nativa", "benchmark", "docker", "laravel", "symfony"]
excerpt: "Druhý diel priniesol čísla. Tretí diel otvára kód, ktorý ich vyrába, od Dockerfilu a Compose cez nginx, Apache a sedem ciest v troch frameworkoch až po preflight, striedané kolá a štatistiku v shelli."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: true
---

## Čo prináša tretí diel

[Prvý diel](/blog/nativa-php-benchmark) meria tri cesty cez `php -S` na hoste.
[Druhý diel](/blog/nativa-php-benchmark-docker)
tú istú otázku stavia do Docker kontajnerov a prináša čísla.
Tretí diel nepridáva nové meranie.
Ukazuje kód, ktorý čísla vyrába.
Celý lab je v `bin/lab/` a hlavný skript je `bin/lab/benchmark-docker.sh`.
Úryvky nižšie sú z tohto stromu a niektoré sú skrátené, ako to článok povie.

## Jeden obraz, tri strany

`bin/lab/docker/php/Dockerfile` drží spoločnú základňu `base`.
Tam pribudnú rozšírenia `pdo_mysql` a `pdo_pgsql`, nginx aj Apache.
Každá strana potom stavia z tej istej základne.

```dockerfile
FROM ${PHP_IMAGE} AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        nginx apache2 libpq-dev curl ca-certificates procps findutils \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && a2dismod -f mpm_prefork mpm_worker \
    && a2enmod mpm_event proxy proxy_fcgi rewrite setenvif headers \
    && rm -rf /var/lib/apt/lists/*
```

Vetva `nativa-builder` volá ten istý build ako produkcia.
Je to `bin/build/build-dist.sh` a potom úprava `.env` pre lab.

```dockerfile
FROM base AS nativa-builder
ARG PAGE_CACHE=false
WORKDIR /src
COPY . /src
RUN bash bin/build/build-dist.sh --to /dist --skip-assets --skip-smoke \
    && cp bin/lab/core.env /dist/.env \
    && sed -i \
        -e 's/^APP_ENV=.*/APP_ENV=production/' \
        -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
        /dist/.env
```

Laravel a Symfony stavajú z obrazu `composer:2.8.3`.
Composer vytvorí projekt s pevnou verziou a nakopíruje lab súbory.
Blok je skrátený, úprava `.env` a príkaz `config:cache` v ňom chýbajú.

```dockerfile
FROM ${COMPOSER_IMAGE} AS laravel-builder
ARG LARAVEL_VERSION=13.11.0
WORKDIR /app
RUN composer create-project "laravel/laravel:${LARAVEL_VERSION}" /app --no-interaction --prefer-dist --no-progress \
    && composer install --no-dev --optimize-autoloader --no-interaction --no-progress
COPY bin/lab/bench /opt/bench
RUN mkdir -p resources/views \
    && cp /opt/bench/laravel/routes.php routes/web.php \
    && cp /opt/bench/laravel/bench-page.blade.php resources/views/bench-page.blade.php
```

## Compose drží rovnaké limity

`bin/lab/docker/compose.yaml` definuje tri aplikačné služby, tri databázy
a loadgen.
Každá služba má vlastný profil, takže prechod spustí len to, čo potrebuje.
Limit CPU a pamäte je pri každej strane rovnaký.

```yaml
services:
  nativa:
    build:
      context: ${BENCH_CONTEXT:-../..}
      dockerfile: bin/lab/docker/php/Dockerfile
      target: nativa-app
    environment:
      BENCH_DB_DSN: ${NATIVA_DB_DSN:-sqlite:/app/storage/data/bench.sqlite}
      PAGE_CACHE: ${PAGE_CACHE:-false}
    cpus: ${APP_CPUS:-1.0}
    mem_limit: ${APP_MEMORY:-512m}
    volumes:
      - nativa-sessions:/app/storage/sessions
      - nativa-cache:/app/storage/cache
    healthcheck:
      test: ["CMD-SHELL", "curl -fsS -m 2 http://127.0.0.1:8080/api/ping >/dev/null || exit 1"]
      interval: 2s
      timeout: 3s
      retries: 90
      start_period: 5s
    profiles: ["nginx", "apache"]
```

Healthcheck volá `/api/ping`, takže skript čaká na živú odpoveď.
MariaDB a PostgreSQL majú vlastný profil a vlastných 512 MB.
SQLite je súbor v kontajneri aplikácie, preto nemá samostatnú službu.
Loadgen má 1 CPU a 256 MB a drží `oha 1.17.0`.

## Entrypoint spustí FPM, nginx aj Apache

`bin/lab/docker/php/entrypoint.sh` je vstupný bod všetkých troch strán.
Najprv skontroluje verziu PHP a zoznam rozšírení.
Potom pripraví adresáre a spustí `php-fpm -F` na pozadí.

```sh
php-fpm -F &
FPM_PID=$!

if [ "$WEB_SERVER" = "nginx" ]; then
    nginx -g 'daemon off;' &
else
    APACHE_THREADS=$((APACHE_WORKERS * 4))
    sed \
        -e "s/__APACHE_WORKERS__/${APACHE_WORKERS}/g" \
        -e "s/__APACHE_THREADS__/${APACHE_THREADS}/g" \
        /opt/bench-php/mpm_event.conf > /etc/apache2/mods-available/mpm_event.conf
    apache2 -DFOREGROUND &
fi
WEB_PID=$!

trap 'kill "$FPM_PID" "$WEB_PID" 2>/dev/null || true; wait 2>/dev/null || true' TERM INT
wait -n "$FPM_PID" "$WEB_PID" || STATUS=$?
```

Nativa dostane navyše `auto_prepend_file` s malým súborom `nativa-prepend.php`.
Ten nastaví serverovú premennú `NATIVELLA_INTERNAL` na jednotku.

```php
$_SERVER['NATIVELLA_INTERNAL'] = '1';
```

Kernel potom vie, že POST požiadavka prišla z labu, a preskočí CSRF token.
Hlavička túto premennú sfalšovať nevie a súbor sa načíta len v kontajneri
Nativa PHP.
Laravel a Symfony ho nikdy nevidia.

## nginx a Apache na tom istom FPM

Oba servery bežia v kontajneri aplikácie a posielajú PHP do FPM na porte 9000.
`bin/lab/docker/php/nginx.conf` je malý server blok s `try_files`.

```nginx
server {
    listen 8080 default_server;
    server_name _;
    root /app/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass 127.0.0.1:9000;
    }
}
```

Apache používa event MPM a `SetHandler` na ten istý FPM.
Súbor `bin/lab/docker/php/apache.conf` drží keepalive otvorený.

```apache
KeepAlive On
MaxKeepAliveRequests 0
KeepAliveTimeout 65

DirectoryIndex index.php

<FilesMatch \.php$>
    SetHandler "proxy:fcgi://127.0.0.1:9000"
</FilesMatch>
```

Predvolený `MaxKeepAliveRequests 100` by počas desiatich sekúnd zatváral
spojenia a `oha` by ich počítal ako chyby.
Preto je hodnota nula a `KeepAliveTimeout 65` sedí s nginx.
Event MPM dostane štyri pracovníkov a šestnásť vlákien, teda štvornásobok.

## PHP-FPM pool a vlajky

`bin/lab/docker/php/php-fpm.pool.conf` je spoločný pre všetky strany.
Štyri statické procesy obsluhujú požiadavky a OPcache drží čas súborov vypnutý.

```ini
[www]
user = www-data
group = www-data
listen = 127.0.0.1:9000
pm = static
pm.max_children = __PHP_WORKERS__
clear_env = no
php_admin_value[memory_limit] = 256M
php_admin_value[opcache.enable] = 1
php_admin_value[opcache.validate_timestamps] = 0
```

Placeholder `__PHP_WORKERS__` prepíše entrypoint na štyri.
`clear_env = no` pustí premenné z Compose do PHP, preto každá strana vidí
`BENCH_DB_DSN` a `BENCH_PAGE`.
Rovnaký pool platí aj pre Apache prechod, mení sa len spôsob pripojenia.

## Sedem ciest v jednom manifeste

`bin/lab/bench/docker/routes.json` vlastní zoznam ciest.
Každá položka nesie metódu, telo, očakávaný stav a pravidlo mutácie.

```json
{
  "name": "items",
  "method": "POST",
  "path": "/api/items",
  "body": "bodies/items.json",
  "content_type": "application/json",
  "status": 201,
  "expect": {"kind": "json", "key": "id", "type": "positive-int"},
  "mutation": "insert-row"
}
```

Shell číta manifest cez `bin/lab/bench/docker/routes.php`.
Ten vypíše TSV riadky, takže skript aj testy čítajú rovnaký zoznam.
SQL pre reset databázy je v `bin/lab/bench/docker/db/`.

```sql
CREATE TABLE IF NOT EXISTS bench_item (
    id INTEGER PRIMARY KEY,
    value TEXT NOT NULL
);
DELETE FROM bench_item;
INSERT INTO bench_item (id, value) VALUES (1, 'one row');
```

Seed vloží jeden riadok pre `/db` a dvadsať riadkov `bench_page_item`
pre `/page`.
Helper `bin/lab/bench/docker/helper.php` vie databázu resetovať, spočítať
riadky a vyčistiť sessions aj cache.

## Tri strany, sedem ciest

Nativa strana je modul `Modules\Bench`
v `bin/lab/bench/nativa-module/Interfaces/HTTP/Actions/BenchAction.php`.
Cesty deklaruje atribútmi a obsluhuje ich v jednej triede.

```php
#[Route(path: '/api/ping', method: 'GET', name: 'bench.ping', handlerMethod: 'ping')]
#[Route(path: '/bench', method: 'GET', name: 'bench.html')]
#[Route(path: '/db', method: 'GET', name: 'bench.db', handlerMethod: 'db')]
#[Route(path: '/api/echo', method: 'POST', name: 'bench.echo', handlerMethod: 'echo')]
#[Route(path: '/session', method: 'GET', name: 'bench.session', handlerMethod: 'session')]
#[Route(path: '/page', method: 'GET', name: 'bench.page', handlerMethod: PageSurface::PAGE)]
#[Route(path: '/api/items', method: 'POST', name: 'bench.items', handlerMethod: 'items')]
final readonly class BenchAction
{
    public function items(Request $request): Response
    {
        $body = self::jsonBody();
        $value = $body['value'] ?? null;

        if (!is_string($value)) {
            return Response::json(['error' => 'missing value'], 422);
        }

        $pdo = self::pdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ('pgsql' === $driver) {
            $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
            $statement->execute([$value]);
            $id = (int) $statement->fetchColumn();
        } else {
            $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
            $id = (int) $pdo->lastInsertId();
        }

        return Response::json(['id' => $id], 201);
    }
}
```

Laravel stavia trasy v `bin/lab/bench/laravel/routes.php`.
Ľahké cesty vypnú session a CSRF middleware, aby merali réžiu routingu.

```php
$light = static fn ($route) => $route->withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    ValidateCsrfToken::class,
    VerifyCsrfToken::class,
]);

$light(Route::post('/api/items', static function (Request $request) use ($benchJson, $benchPdo): SymfonyResponse {
    $body = $benchJson($request);
    $value = $body['value'] ?? null;

    if (!is_string($value)) {
        return response()->json(['error' => 'missing value'], 422);
    }

    $pdo = $benchPdo();
    $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

    if ('pgsql' === $driver) {
        $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
        $statement->execute([$value]);
        $id = (int) $statement->fetchColumn();
    } else {
        $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
        $id = (int) $pdo->lastInsertId();
    }

    return response()->json(['id' => $id], 201);
}));
```

Symfony controller `bin/lab/bench/symfony/BenchController.php` používa
atribút `Route` a metódu `pdo()` v tej istej triede.

```php
#[Route('/api/items', name: 'bench_items', methods: ['POST'])]
public function items(Request $request): JsonResponse
{
    $data = json_decode($request->getContent(), true);
    $body = is_array($data) ? $data : [];
    $value = $body['value'] ?? null;

    if (!is_string($value)) {
        return new JsonResponse(['error' => 'missing value'], 422);
    }

    $pdo = $this->pdo();
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ('pgsql' === $driver) {
        $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
        $statement->execute([$value]);
        $id = (int) $statement->fetchColumn();
    } else {
        $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
        $id = (int) $pdo->lastInsertId();
    }

    return new JsonResponse(['id' => $id], 201);
}
```

Všetky tri strany robia to isté SQL cez PDO.
`/api/items` vracia 201 a nové `id`, `/db` číta jediný riadok a `/page`
vykreslí spoločnú šablónu s dvadsiatimi položkami.

## Preflight pred meraním

Skript `bin/lab/benchmark-docker.sh` po štarte stacku prejde každú cestu.
Pre read-only cestu porovná stav adresárov aj počty riadkov
pred a po požiadavke.

```sh
state_snapshot "$side" "$WORK/state-before.txt"
db_counts "$side" "$WORK/db-before.txt"
code=$(curl_request "$side" "$method" "$path" "$body" "$ctype")
check_status "$code" "$status" "$side $path"
check_body "$expect" "$side $path"
state_snapshot "$side" "$WORK/state-after.txt"
db_counts "$side" "$WORK/db-after.txt"
check_no_write "$side" "$path" "$WORK/state-before.txt" "$WORK/state-after.txt"
check_no_write "$side" "$path db" "$WORK/db-before.txt" "$WORK/db-after.txt"
```

Mutácia `insert-row` overí, že pribudol presne jeden riadok.

```sh
count_before=$(awk -F'\t' '$1 == "bench_item" { print $2 }' "$WORK/db-before.txt")
count_after=$(awk -F'\t' '$1 == "bench_item" { print $2 }' "$WORK/db-after.txt")
if [ "$count_after" -ne $((count_before + 1)) ]; then
    echo "mutation check failed for $side $path: bench_item rows $count_before -> $count_after" >&2
    return 1
fi
```

Session cesta prejde dvakrát po sebe a skontroluje hodnotu `visits` 1 a 2.
Preflight tiež overí `X-Cache: HIT` pri page-cache prechode.
Každá požiadavka prejde teda kontrolu, ktorú na hoste nemá kto spraviť.

## Striedané kolá a štatistika

Skript najprv pustí warm-up a potom sedem kôl.
V každom kole sa poradie ciest aj strán posunie o jedno.

```sh
for r in $(seq 1 "$RUNS"); do
    echo "==> round $r/$RUNS"
    for ((i = 0; i < ${#r_names[@]}; i++)); do
        route_idx=$(((i + r - 1) % ${#r_names[@]}))
        for ((j = 0; j < ${#sides[@]}; j++)); do
            side_idx=$(((j + r - 1) % ${#sides[@]}))
            measure_run "${sides[$side_idx]}" "${r_names[$route_idx]}" "${r_methods[$route_idx]}" "${r_paths[$route_idx]}" "${r_bodies[$route_idx]}" "${r_ctypes[$route_idx]}" "$r"
        done
    done
done
```

Jedno kolo je `oha -z 10s -c 4 --no-tui --output-format json`.
JSON prečíta `bin/lab/bench/oha-metrics.php` a zapíše interval do `runs.tsv`.
Štatistiku počíta `bin/lab/bench/lib.sh`.
Úryvok vynecháva načítanie a triedenie poľa.

```sh
END {
    if (n == 0) { printf "0.00\t0.00\t0.00\t0.00\t0.0000"; exit }
    med = (n % 2) ? v[(n + 1) / 2] : (v[n / 2] + v[n / 2 + 1]) / 2
    mean = sum / n
    for (i = 1; i <= n; i++) ss += (v[i] - mean) ^ 2
    sd = sqrt(ss / n)
    cv = med > 0 ? sd / med : 0
    printf "%.2f\t%.2f\t%.2f\t%.2f\t%.4f", med, min, max, sd, cv
}
```

Výsledkom je `result-table.tsv` so stĺpcami pre medián, min, max, smerodajnú
odchýlku, CV a p50, p95 a p99.
`write_summary` z nich postaví riadky pre všetky strany a cesty.

## Ako lab spustiť

Smoke beh overí celú cestu za pár sekúnd a dovolí špinavý worktree.

```sh
RUNS=1 DURATION=1 WARMUP=1 bin/lab/benchmark-docker.sh --engine=mariadb --server=nginx
```

Plný prechod s jednou databázou a jedným serverom vyzerá takto.

```sh
bin/lab/benchmark-docker.sh --engine=mariadb --server=nginx
```

Page-cache prechod spustíš príznakom `PAGE_CACHE=true`.

```sh
PAGE_CACHE=true bin/lab/benchmark-docker.sh --server=nginx
```

Súbory skončia pod `$LAB_ROOT/docker/<engine>/<server>/`.
Vlastné commit id, verzie obrazov, vlajky a počty kôl nájdeš
v `environment.txt` vedľa výsledkov.

## Čo kód nehovorí

Lab meria minimálne cesty a jedno PDO volanie.
Nemerá ORM, zložité dopyty ani produkčnú záťaž.
Plný beh nad špinavým worktree skončí chybou, smoke beh ho dovolí a zapíše
príznak `dirty=true` v `environment.txt`.
Čísla z tohto kódu patria do [druhého dielu](/blog/nativa-php-benchmark-docker).
Tento článok ukazuje iba konštrukciu.

## Zdroje

- [Docker Compose](https://docs.docker.com/compose/): definícia stacku
- [PHP-FPM](https://www.php.net/manual/en/install.fpm.php) a
  [OPcache](https://www.php.net/manual/en/book.opcache.php)
- [oha](https://github.com/hatoo/oha): záťažový nástroj použitý v meraní
- [Druhý diel série](/blog/nativa-php-benchmark-docker): podmienky a čísla
- [Nativa runtime](/docs/runtime): dva profily a odkaz na meranie
