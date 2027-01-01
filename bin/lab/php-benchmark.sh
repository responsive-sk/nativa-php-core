#!/usr/bin/env bash
#
# php-benchmark.sh — build one lab row per framework and print the measured
# table. The script owns the method; the published article owns the numbers.
#
# Usage:
#   bin/lab/php-benchmark.sh [--skip-build] [--order=interleaved|grouped] [nativa|laravel|symfony|all]
#
# Options:
#   --skip-build             reuse existing rows under LAB_ROOT
#   --order=<mode>           interleaved (default) or grouped order
#
# Environment:
#   LAB_ROOT     where rows and results are built   (default: /tmp/php-bench)
#   PHP_BIN      PHP binary                         (default: php)
#   LARAVEL_VERSION  laravel/laravel version       (default: 13.11.0)
#   SYMFONY_VERSION  symfony/skeleton version      (default: 8.2.99)
#   PHP_WORKERS  built-in server workers per side   (default: nproc)
#   RUNS         measured rounds per side and route (default: 7)
#   WARMUP       warm-up seconds per route          (default: 5)
#   DURATION     seconds per measured run           (default: 10)
#   CONCURRENCY  concurrent connections per run     (default: PHP_WORKERS)
#   RATE         fixed requests/s for oha           (default: unset = saturation)
#   ORDER        interleaved or grouped             (default: interleaved)
#   PORT_BASE    first port used                    (default: 8160)
#   PAGE_CACHE   page cache scenario for /bench     (default: false)
#   PAGE_CACHE_TTL  Nativa page cache TTL seconds   (default: 3600)
#
# Requirements: git, tar, composer, curl, php, and oha or wrk on PATH.
# Xdebug is disabled and OPcache is enabled for every side with the same PHP
# flags. Every side is served by the PHP built-in server with the same worker
# count: it is a like-for-like lab, not a production server.
set -euo pipefail

ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
LAB_ROOT=${LAB_ROOT:-/tmp/php-bench}
PHP_BIN=${PHP_BIN:-php}
LARAVEL_VERSION=${LARAVEL_VERSION:-13.11.0}
SYMFONY_VERSION=${SYMFONY_VERSION:-8.2.99}
PHP_WORKERS=${PHP_WORKERS:-}
RUNS=${RUNS:-7}
WARMUP=${WARMUP:-5}
DURATION=${DURATION:-10}
CONCURRENCY=${CONCURRENCY:-}
RATE=${RATE:-}
ORDER=${ORDER:-interleaved}
PORT_BASE=${PORT_BASE:-8160}
PAGE_CACHE=${PAGE_CACHE:-false}
PAGE_CACHE_TTL=${PAGE_CACHE_TTL:-3600}

usage() {
    awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "${BASH_SOURCE[0]}"
}

SIDE_ARG=all
SKIP_BUILD=false
while [ $# -gt 0 ]; do
    case "$1" in
        -h|--help) usage; exit 0 ;;
        --skip-build) SKIP_BUILD=true ;;
        --order=*) ORDER=${1#--order=} ;;
        --order)
            [ $# -ge 2 ] || { echo "--order needs a value" >&2; exit 2; }
            ORDER=$2
            shift
            ;;
        nativa|laravel|symfony|all) SIDE_ARG=$1 ;;
        *) echo "unknown argument '$1' (see --help)" >&2; exit 2 ;;
    esac
    shift
done

case "$ORDER" in
    interleaved|grouped) ;;
    *) echo "unknown order '$ORDER' (interleaved|grouped)" >&2; exit 2 ;;
esac

case "$PAGE_CACHE" in
    true|false) ;;
    *) echo "PAGE_CACHE must be true or false" >&2; exit 2 ;;
esac

if [ "$PAGE_CACHE" = true ]; then
    case "$PAGE_CACHE_TTL" in
        ''|*[!0-9]*) echo "PAGE_CACHE_TTL must be a positive integer" >&2; exit 2 ;;
    esac
    if [ "$PAGE_CACHE_TTL" -le 0 ]; then
        echo "PAGE_CACHE_TTL must be a positive integer" >&2
        exit 2
    fi
fi

BENCH_PAGE_CACHE=0
if [ "$PAGE_CACHE" = true ]; then
    BENCH_PAGE_CACHE=1
fi
export BENCH_PAGE_CACHE

for tool in git tar composer curl find du cmp nproc ps pgrep; do
    command -v "$tool" >/dev/null 2>&1 || {
        echo "missing required tool: $tool" >&2
        exit 2
    }
done

LOAD_TOOL=""
LOAD_NAME=""
if command -v oha >/dev/null 2>&1; then
    LOAD_TOOL="oha"
    LOAD_NAME="oha"
elif command -v wrk >/dev/null 2>&1; then
    LOAD_TOOL="wrk"
    LOAD_NAME="wrk"
else
    echo "missing load tool: install oha (https://github.com/hatoo/oha/releases)" >&2
    echo "or wrk, and rerun. The lab exits 2 when neither is on PATH." >&2
    exit 2
fi

if [ -n "$RATE" ]; then
    if [ "$LOAD_TOOL" != "oha" ]; then
        echo "RATE needs oha: wrk has no fixed-rate option" >&2
        exit 2
    fi
    LOAD_MODE="fixed-rate"
else
    LOAD_MODE="saturation"
fi

PHP_FLAGS=(-d xdebug.mode=off -d opcache.enable_cli=1 -d opcache.validate_timestamps=0)

if ! OPCHECK=$("$PHP_BIN" "${PHP_FLAGS[@]}" -r 'echo ini_get("opcache.enable_cli");' 2>/dev/null); then
    echo "cannot run $PHP_BIN" >&2
    exit 2
fi
if [ "$OPCHECK" != "1" ]; then
    echo "OPcache is not available for the built-in server (opcache.enable_cli=1 refused)" >&2
    exit 2
fi

if [ -z "$PHP_WORKERS" ]; then
    PHP_WORKERS=$(nproc)
fi
if [ -z "$CONCURRENCY" ]; then
    CONCURRENCY=$PHP_WORKERS
fi

mkdir -p "$LAB_ROOT"

BENCH_PAGE="$ROOT/bin/lab/bench/page.html"
BENCH_DB="$LAB_ROOT/bench.sqlite"
export BENCH_PAGE BENCH_DB

if [ ! -f "$BENCH_DB" ]; then
    "$PHP_BIN" -r '$pdo = new PDO("sqlite:" . $argv[1]); $pdo->exec((string) file_get_contents($argv[2]));' \
        "$BENCH_DB" "$ROOT/bin/lab/bench/seed.sql"
fi

SERVER_PID=""
RSS_SAMPLER_PID=""
declare -A SERVER_PIDS=()
declare -A SIDE_PORT=()
sides=()
routes=(/api/ping /bench /db)

stop_server_pid() {
    local pid="$1"
    [ -n "$pid" ] || return 0

    local kids
    kids=$(pgrep -P "$pid" 2>/dev/null || true)
    if [ -n "$kids" ]; then
        kill $kids 2>/dev/null || true
    fi
    kill "$pid" 2>/dev/null || true
    wait "$pid" 2>/dev/null || true
}

stop_servers() {
    local side pid
    for side in "${sides[@]}"; do
        pid="${SERVER_PIDS[$side]:-}"
        if [ -n "$pid" ]; then
            stop_server_pid "$pid"
            unset "SERVER_PIDS[$side]"
        fi
    done
}

start_rss_sampler() {
    : > "$LAB_ROOT/rss-samples.tsv"
    (
        while true; do
            for side in "${sides[@]}"; do
                pid="${SERVER_PIDS[$side]:-}"
                [ -n "$pid" ] || continue
                rss=$(ps -o rss= -p "$pid" --ppid "$pid" 2>/dev/null | awk '{ s += $1 } END { print s + 0 }')
                printf '%s\t%s\n' "$side" "${rss:-0}" >> "$LAB_ROOT/rss-samples.tsv"
            done
            sleep 0.5
        done
    ) &
    RSS_SAMPLER_PID=$!
}

stop_rss_sampler() {
    if [ -z "$RSS_SAMPLER_PID" ]; then
        return 0
    fi
    kill "$RSS_SAMPLER_PID" 2>/dev/null || true
    wait "$RSS_SAMPLER_PID" 2>/dev/null || true
    RSS_SAMPLER_PID=""
}

write_rss() {
    local side peak
    printf 'side\tpeak_rss_kb\n' > "$LAB_ROOT/rss.tsv"
    for side in "${sides[@]}"; do
        peak=$(awk -F'\t' -v s="$side" '$1 == s && $2 + 0 > max { max = $2 + 0 } END { print max + 0 }' "$LAB_ROOT/rss-samples.tsv")
        printf '%s\t%s\n' "$side" "$peak" >> "$LAB_ROOT/rss.tsv"
    done
}

cleanup() {
    stop_rss_sampler
    stop_servers
}
trap cleanup EXIT

build_nativa() {
    local row="$LAB_ROOT/nativa"
    local stage="$LAB_ROOT/nativa-src"
    local log="$LAB_ROOT/build-nativa.log"

    if [ ! -d "$ROOT/public/dist" ] || ! ls "$ROOT"/public/dist/*/manifest.json >/dev/null 2>&1; then
        echo "missing built public/dist: run make assets first" >&2
        exit 2
    fi

    rm -rf "$row" "$stage"
    mkdir -p "$stage"
    git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$stage"
    cp -a "$ROOT/public/dist" "$stage/public/"
    cp -a "$ROOT/bin/lab/bench/nativa-module" "$stage/src/Modules/Bench"

    if [ "$PAGE_CACHE" = true ]; then
        cp -a "$ROOT/modules/PageCache" "$stage/src/Modules/PageCache"
        cp -a "$ROOT/modules/ContentLocale" "$stage/src/Modules/ContentLocale"
    fi

    if ! bash "$stage/bin/build/build-dist.sh" --to "$row" --skip-assets --skip-smoke >"$log" 2>&1; then
        echo "build-dist failed for nativa; see $log" >&2
        tail -20 "$log" >&2 || true
        exit 1
    fi
    rm -rf "$stage"

    if [ -e "$row/vendor" ]; then
        echo "nativa artifact unexpectedly carries vendor/" >&2
        exit 1
    fi

    cp "$ROOT/bin/lab/core.env" "$row/.env"
    sed -i -e 's/^APP_ENV=.*/APP_ENV=production/' -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' "$row/.env"

    if [ "$PAGE_CACHE" = true ]; then
        sed -i -e 's/^PAGE_CACHE=.*/PAGE_CACHE=true/' "$row/.env"

        if grep -q '^PAGE_CACHE_TTL=' "$row/.env"; then
            sed -i -e "s/^PAGE_CACHE_TTL=.*/PAGE_CACHE_TTL=${PAGE_CACHE_TTL}/" "$row/.env"
        else
            echo "PAGE_CACHE_TTL=${PAGE_CACHE_TTL}" >> "$row/.env"
        fi
    fi

    mkdir -p "$row/storage/logs"
    ln -sfn /dev/null "$row/storage/logs/php-error.log"
}

build_laravel() {
    local row="$LAB_ROOT/laravel"
    rm -rf "$row"
    composer create-project "laravel/laravel:${LARAVEL_VERSION}" "$row" --no-interaction --prefer-dist --no-progress >/dev/null
    (
        cd "$row"
        composer install --no-dev --optimize-autoloader --no-interaction --no-progress >/dev/null
        sed -i \
            -e 's/^APP_ENV=.*/APP_ENV=production/' \
            -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
            -e 's/^SESSION_DRIVER=.*/SESSION_DRIVER=array/' \
            -e 's/^CACHE_STORE=.*/CACHE_STORE=array/' \
            -e 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/' .env
        grep -q '^APP_ENV=' .env || echo 'APP_ENV=production' >> .env
        grep -q '^APP_DEBUG=' .env || echo 'APP_DEBUG=false' >> .env
        grep -q '^SESSION_DRIVER=' .env || echo 'SESSION_DRIVER=array' >> .env
        grep -q '^CACHE_STORE=' .env || echo 'CACHE_STORE=array' >> .env
        grep -q '^QUEUE_CONNECTION=' .env || echo 'QUEUE_CONNECTION=sync' >> .env
        rm -f database/database.sqlite
        cp "$ROOT/bin/lab/bench/laravel/routes.php" routes/web.php
        "$PHP_BIN" artisan config:cache >/dev/null
    )
}

build_symfony() {
    local row="$LAB_ROOT/symfony"
    rm -rf "$row"
    composer create-project "symfony/skeleton:${SYMFONY_VERSION}" "$row" --no-interaction --prefer-dist --no-progress >/dev/null
    (
        cd "$row"
        if ! grep -q 'symfony/framework-bundle' composer.json; then
            composer require symfony/framework-bundle --no-interaction --no-progress >/dev/null
        fi
        composer install --no-dev --optimize-autoloader --no-interaction --no-progress >/dev/null
        mkdir -p config src/Controller
        cp "$ROOT/bin/lab/bench/symfony/BenchController.php" src/Controller/BenchController.php
        cp "$ROOT/bin/lab/bench/symfony/routes.yaml" config/routes.yaml
        sed -i -e 's/^APP_ENV=.*/APP_ENV=prod/' -e 's/^APP_DEBUG=.*/APP_DEBUG=0/' .env
        grep -q '^APP_ENV=' .env || echo 'APP_ENV=prod' >> .env
        grep -q '^APP_DEBUG=' .env || echo 'APP_DEBUG=0' >> .env
        "$PHP_BIN" bin/console cache:warmup --env=prod >/dev/null
    )
}

start_server() {
    local side="$1" port="$2"
    local row="$LAB_ROOT/$side"
    local log="$LAB_ROOT/server-$side.log"
    local i code
    if [ "$side" = nativa ]; then
        mkdir -p "$row/storage/logs"
        ln -sfn /dev/null "$row/storage/logs/php-error.log"
    fi
    ( cd "$row" && PHP_CLI_SERVER_WORKERS="$PHP_WORKERS" exec "$PHP_BIN" "${PHP_FLAGS[@]}" \
        -S "127.0.0.1:$port" -t "$row/public" "$row/public/index.php" ) >"$log" 2>&1 &
    SERVER_PID=$!

    for i in $(seq 1 80); do
        code=$(curl -s -o /dev/null -m 2 -w '%{http_code}' "http://127.0.0.1:$port/api/ping" || true)
        if [ "${code:-000}" != "000" ]; then
            return 0
        fi
        sleep 0.25
    done

    echo "server for $side did not answer on port $port; see $log" >&2
    return 1
}

column_median() {
    local side="$1" route="$2" col="$3"
    awk -F'\t' -v s="$side" -v r="$route" -v c="$col" '$1 == s && $2 == r { print $c }' "$LAB_ROOT/runs.tsv" \
        | sort -n \
        | awk '
            { v[NR] = $1 }
            END {
                if (NR == 0) { printf "0.000\n"; exit }
                if (NR % 2 == 1) { printf "%.3f\n", v[(NR + 1) / 2] }
                else { printf "%.3f\n", (v[NR / 2] + v[NR / 2 + 1]) / 2 }
            }'
}

rps_stats() {
    local side="$1" route="$2"
    awk -F'\t' -v s="$side" -v r="$route" '
        $1 == s && $2 == r {
            n++
            v[n] = $4 + 0
            sum += $4
            if (n == 1 || $4 < min) min = $4
            if (n == 1 || $4 > max) max = $4
        }
        END {
            if (n == 0) { printf "0.00\t0.00\t0.00\t0.00\t0.0000"; exit }
            for (i = 1; i <= n; i++) {
                for (j = i + 1; j <= n; j++) {
                    if (v[j] < v[i]) { t = v[i]; v[i] = v[j]; v[j] = t }
                }
            }
            med = (n % 2) ? v[(n + 1) / 2] : (v[n / 2] + v[n / 2 + 1]) / 2
            mean = sum / n
            for (i = 1; i <= n; i++) ss += (v[i] - mean) ^ 2
            sd = sqrt(ss / n)
            cv = med > 0 ? sd / med : 0
            printf "%.2f\t%.2f\t%.2f\t%.2f\t%.4f", med, min, max, sd, cv
        }' "$LAB_ROOT/runs.tsv"
}

load_oha() {
    local url="$1" file="$2" seconds="$3"
    local args=(-z "${seconds}s" -c "$CONCURRENCY" --no-tui --output-format json)
    if [ -n "$RATE" ]; then
        args+=(-q "$RATE" --latency-correction)
    fi
    "$LOAD_TOOL" "${args[@]}" "$url" >"$file"
}

load_wrk() {
    local url="$1" file="$2" seconds="$3"
    # wrk reports RPS and latency on stdout; the caller reads its text form.
    "$LOAD_TOOL" -t "$PHP_WORKERS" -c "$CONCURRENCY" -d "${seconds}s" --latency "$url" >"$file" 2>&1
}

warm_page_cache() {
    local side="$1" port="$2"
    curl -sS -m 5 -o /dev/null "http://127.0.0.1:$port/bench" || {
        echo "page cache warmup failed for $side /bench" >&2
        return 1
    }
}

preflight_side() {
    local side="$1" port="$2"
    local base="http://127.0.0.1:$port"
    local tmp="$LAB_ROOT/preflight-$side"
    local route code body
    mkdir -p "$tmp"

    for route in /api/ping /bench /db; do
        body="$tmp/body"
        code=$(curl -sS -m 5 -D "$tmp/headers" -o "$body" -w '%{http_code}' "$base$route") || {
            echo "preflight failed for $side $route: request failed" >&2
            return 1
        }
        if [ "$code" != "200" ]; then
            echo "preflight failed for $side $route: expected HTTP 200, got $code" >&2
            return 1
        fi
        case "$route" in
            /api/ping)
                "$PHP_BIN" -r '$d = json_decode((string) file_get_contents($argv[1]), true); exit($d === ["pong" => true] ? 0 : 1);' "$body" || {
                    echo "preflight failed for $side $route: body $(head -c 200 "$body")" >&2
                    return 1
                }
                ;;
            /bench)
                "$PHP_BIN" -r 'exit(hash_file("sha256", $argv[1]) === hash_file("sha256", $argv[2]) ? 0 : 1);' "$BENCH_PAGE" "$body" || {
                    echo "preflight failed for $side $route: body hash differs from $BENCH_PAGE" >&2
                    return 1
                }

                if [ "$PAGE_CACHE" = true ] && ! grep -qi '^X-Cache: HIT' "$tmp/headers"; then
                    echo "preflight failed for $side $route: expected X-Cache: HIT" >&2
                    return 1
                fi
                ;;
            /db)
                "$PHP_BIN" -r '$d = json_decode((string) file_get_contents($argv[1]), true); exit($d === ["value" => "one row"] ? 0 : 1);' "$body" || {
                    echo "preflight failed for $side $route: body $(head -c 200 "$body")" >&2
                    return 1
                }
                ;;
        esac
        echo "    ok $side $route 200"
    done
}

parse_wrk() {
    awk '
        /Requests\/sec:/ { rps = $2 }
        /50%/ { p50 = $2 }
        /95%/ { p95 = $2 }
        /99%/ { p99 = $2 }
        /Non-2xx or 3xx responses:/ { bad = $5 }
        END { printf "%s\t%s\t%s\t%s\t%s\n", rps, p50, p95, p99, (bad ? 0 : 1) }
    ' "$1"
}

warmup_route() {
    local side="$1" route="$2"
    local url="http://127.0.0.1:${SIDE_PORT[$side]}$route"
    local safe=${route//\//_}
    local dir="$LAB_ROOT/results/$side"
    mkdir -p "$dir"

    if [ "$LOAD_TOOL" = "oha" ]; then
        load_oha "$url" "$dir/${safe}-warmup.json" "$WARMUP"
    else
        load_wrk "$url" "$dir/${safe}-warmup.txt" "$WARMUP"
    fi
}

side_state_dirs() {
    case "$1" in
        nativa) printf '%s\n' "storage/sessions" "storage/cache" ;;
        laravel) printf '%s\n' "storage/framework/sessions" "storage/framework/cache" ;;
        symfony) printf '%s\n' "var/sessions" "var/cache" ;;
    esac
}

snapshot_side_state() {
    local side="$1" out="$2" dir
    : > "$out"
    while IFS= read -r dir; do
        [ -d "$LAB_ROOT/$side/$dir" ] || continue
        find "$LAB_ROOT/$side/$dir" -type f -printf "$dir/%P\t%s\t%T@\n" 2>/dev/null | sort >> "$out"
    done < <(side_state_dirs "$side")
}

check_no_write() {
    local side="$1" before="$2" after="$3"
    if ! cmp -s "$before" "$after"; then
        echo "no-write check failed for $side: session or cache files changed during preflight" >&2
        diff -u "$before" "$after" | sed -n '1,40p' >&2 || true
        return 1
    fi
}

measure_run() {
    local side="$1" route="$2" round="$3"
    local url="http://127.0.0.1:${SIDE_PORT[$side]}$route"
    local safe=${route//\//_}
    local dir="$LAB_ROOT/results/$side"
    mkdir -p "$dir"

    local file line a b c d e
    if [ "$LOAD_TOOL" = "oha" ]; then
        file="$dir/${safe}-round-${round}.json"
        load_oha "$url" "$file" "$DURATION"
        line=$("$PHP_BIN" "$ROOT/bin/lab/bench/oha-metrics.php" "$file")
    else
        file="$dir/${safe}-round-${round}.txt"
        load_wrk "$url" "$file" "$DURATION"
        line=$(parse_wrk "$file")
    fi
    IFS=$'\t' read -r a b c d e <<<"$line"
    if ! awk -v e="$e" 'BEGIN { exit (e + 0 == 1 ? 0 : 1) }'; then
        echo "run failed for $side $route round $round: success_rate=$e (see $file)" >&2
        return 1
    fi
    printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
        "$side" "$route" "$round" "$a" "$b" "$c" "$d" "$e" >> "$LAB_ROOT/runs.tsv"
}

measure_all() {
    local side route r i
    local ordered_sides=() ordered_routes=()

    if [ "$ORDER" = "grouped" ]; then
        for side in "${sides[@]}"; do
            for route in "${routes[@]}"; do
                for r in $(seq 1 "$RUNS"); do
                    measure_run "$side" "$route" "$r" || exit 1
                done
            done
        done
        return 0
    fi

    for r in $(seq 1 "$RUNS"); do
        echo "==> round $r/$RUNS"
        ordered_sides=()
        ordered_routes=()
        for ((i = 0; i < ${#sides[@]}; i++)); do
            ordered_sides+=("${sides[$(((i + r - 1) % ${#sides[@]}))]}")
        done
        for ((i = 0; i < ${#routes[@]}; i++)); do
            ordered_routes+=("${routes[$(((i + r - 1) % ${#routes[@]}))]}")
        done
        for route in "${ordered_routes[@]}"; do
            for side in "${ordered_sides[@]}"; do
                measure_run "$side" "$route" "$r" || exit 1
            done
        done
    done
}

write_summary() {
    local side route stats p50 p95 p99
    : > "$LAB_ROOT/result.tsv"
    for side in "${sides[@]}"; do
        for route in "${routes[@]}"; do
            stats=$(rps_stats "$side" "$route")
            p50=$(column_median "$side" "$route" 5)
            p95=$(column_median "$side" "$route" 6)
            p99=$(column_median "$side" "$route" 7)
            printf '%s\t%s\t%s\t%s\t%s\t%s\n' \
                "$side" "$route" "$stats" "$p50" "$p95" "$p99" >> "$LAB_ROOT/result.tsv"
        done
    done
    printf 'side\troute\tmedian_rps\tmin_rps\tmax_rps\tstddev_rps\tcv\tp50_ms\tp95_ms\tp99_ms\n' > "$LAB_ROOT/result-header.tsv"
    {
        cat "$LAB_ROOT/result-header.tsv"
        cat "$LAB_ROOT/result.tsv"
    } > "$LAB_ROOT/result-table.tsv"
}

composer_version() {
    local side="$1" package="$2" out
    if [ ! -d "$LAB_ROOT/$side" ]; then
        printf 'not-built'
        return 0
    fi
    out=$( ( cd "$LAB_ROOT/$side" && composer show --format=json "$package" 2>/dev/null ) \
        | "$PHP_BIN" -r '$d = json_decode(stream_get_contents(STDIN), true); echo is_array($d) && isset($d["versions"][0]) ? $d["versions"][0] : "unknown";' 2>/dev/null ) || out="unknown"
    printf '%s' "${out:-unknown}"
}

size_row() {
    local side="$1" dir="$2"
    local total_bytes total_files vendor_bytes=0 vendor_files=0 php_files
    total_bytes=$(du -sb "$dir" | cut -f1)
    total_files=$(find "$dir" -type f | wc -l | tr -d ' ')
    if [ -d "$dir/vendor" ]; then
        vendor_bytes=$(du -sb "$dir/vendor" | cut -f1)
        vendor_files=$(find "$dir/vendor" -type f | wc -l | tr -d ' ')
    fi
    php_files=$(find "$dir" -type f -name '*.php' | wc -l | tr -d ' ')
    printf '%s\t%s\t%s\t%s\t%s\t%s\n' \
        "$side" "$total_bytes" "$total_files" "$vendor_bytes" "$vendor_files" "$php_files"
}

measure_sizes() {
    local side
    printf 'side\ttotal_bytes\ttotal_files\tvendor_bytes\tvendor_files\tphp_files\n'

    for side in "${sides[@]}"; do
        size_row "$side" "$LAB_ROOT/$side"
    done
}

case "$SIDE_ARG" in
    all) sides=(nativa laravel symfony) ;;
    *) sides=("$SIDE_ARG") ;;
esac

if [ "$SKIP_BUILD" = true ]; then
    echo "==> reusing rows in $LAB_ROOT"
    for side in "${sides[@]}"; do
        if [ ! -f "$LAB_ROOT/$side/public/index.php" ]; then
            echo "row $side is missing under $LAB_ROOT; run without --skip-build" >&2
            exit 2
        fi
        if [ "$side" = nativa ] && [ ! -d "$LAB_ROOT/$side/src/Modules/Bench" ]; then
            echo "nativa row has no src/Modules/Bench; run without --skip-build" >&2
            exit 2
        fi
    done
else
    echo "==> building rows in $LAB_ROOT"
    for side in "${sides[@]}"; do
        echo "==> build $side"
        "build_${side}"
    done
fi

case " ${sides[*]} " in
    *" nativa "*)
        mkdir -p "$LAB_ROOT/nativa/storage/logs"
        ln -sfn /dev/null "$LAB_ROOT/nativa/storage/logs/php-error.log"
        ;;
esac
measure_sizes > "$LAB_ROOT/sizes.tsv"

: > "$LAB_ROOT/runs.tsv"
printf 'side\troute\tround\trps\tp50_ms\tp95_ms\tp99_ms\tsuccess_rate\n' > "$LAB_ROOT/runs.tsv"

SERVER_PIDS=()
SIDE_PORT=()
port=$PORT_BASE
for side in "${sides[@]}"; do
    echo "==> start $side on port $port"
    start_server "$side" "$port" || { cleanup; exit 1; }
    SERVER_PIDS[$side]=$SERVER_PID
    SIDE_PORT[$side]=$port
    port=$((port + 1))
done

if [ "$PAGE_CACHE" = true ]; then
    for side in "${sides[@]}"; do
        echo "==> warm page cache $side"
        warm_page_cache "$side" "${SIDE_PORT[$side]}" || exit 1
    done
fi

for side in "${sides[@]}"; do
    echo "==> preflight $side"
    snapshot_side_state "$side" "$LAB_ROOT/preflight-$side.before"
    preflight_side "$side" "${SIDE_PORT[$side]}" || exit 1
    snapshot_side_state "$side" "$LAB_ROOT/preflight-$side.after"
    check_no_write "$side" "$LAB_ROOT/preflight-$side.before" "$LAB_ROOT/preflight-$side.after" || exit 1
done

start_rss_sampler

rm -rf "$LAB_ROOT/results"
mkdir -p "$LAB_ROOT/results"
for side in "${sides[@]}"; do
    for route in "${routes[@]}"; do
        echo "==> warmup $side $route"
        warmup_route "$side" "$route"
    done
done

measure_all

stop_rss_sampler
write_rss
stop_servers
write_summary

{
    echo "date_utc=$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    echo "commit=$(git -C "$ROOT" rev-parse HEAD)"
    echo "laravel_pin=$LARAVEL_VERSION"
    echo "symfony_pin=$SYMFONY_VERSION"
    echo "laravel_version=$(composer_version laravel laravel/framework)"
    echo "symfony_version=$(composer_version symfony symfony/framework-bundle)"
    echo "php=$("$PHP_BIN" "${PHP_FLAGS[@]}" -v | head -1)"
    echo "os=$(uname -srm)"
    echo "cpu=$(grep -m1 'model name' /proc/cpuinfo | cut -d: -f2- | sed 's/^ //' || uname -m)"
    echo "server=php -S with PHP_CLI_SERVER_WORKERS=$PHP_WORKERS"
    echo "php_flags=${PHP_FLAGS[*]}"
    echo "xdebug=$("$PHP_BIN" "${PHP_FLAGS[@]}" -r 'echo extension_loaded("xdebug") ? "loaded, disabled with -d xdebug.mode=off" : "not-installed";')"
    echo "load_tool=$("$LOAD_NAME" --version 2>&1 | head -1)"
    echo "warmup_s=$WARMUP"
    echo "runs=$RUNS"
    echo "duration_s=$DURATION"
    echo "concurrency=$CONCURRENCY"
    echo "load_mode=$LOAD_MODE"
    echo "rate=${RATE:-none}"
    echo "order=$ORDER"
    echo "page_cache=$PAGE_CACHE"
    if [ "$PAGE_CACHE" = true ]; then
        echo "page_cache_ttl=$PAGE_CACHE_TTL"
    else
        echo "page_cache_ttl=none"
    fi
    echo "rss_sampling=peak sum every 0.5s"
    echo "routes=/api/ping,/bench,/db"
    echo "db_seed=bench_item(id=1,value=one row)"
} | tee "$LAB_ROOT/environment.txt"

echo
echo "==> results"
cat "$LAB_ROOT/result-table.tsv"
echo
echo "==> rss"
cat "$LAB_ROOT/rss.tsv"
echo
echo "==> sizes"
cat "$LAB_ROOT/sizes.tsv"
