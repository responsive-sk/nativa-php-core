#!/usr/bin/env bash
#
# benchmark-docker.sh — run the benchmark in Docker with MariaDB, PostgreSQL and
# SQLite, nginx and Apache, seven routes and a page-cache pass.
#
# Usage:
#   bin/lab/benchmark-docker.sh [--engine=sqlite|mariadb|pgsql|all]
#                               [--server=nginx|apache|all] [--skip-build] [all]
#
# Options:
#   --engine=<name>   database engine: sqlite, mariadb, pgsql or all (default: all)
#   --server=<name>   web server: nginx, apache or all (default: all)
#   --skip-build      reuse existing Docker images
#   --help            print this help and exit
#
# Environment:
#   LAB_ROOT        results and staging root (default: /tmp/php-bench-docker)
#   RUNS            measured rounds per side and route (default: 7)
#   WARMUP          warm-up seconds per route (default: 5)
#   DURATION        seconds per measured run (default: 10)
#   CONCURRENCY     concurrent connections per run (default: PHP_WORKERS)
#   RATE            fixed requests/s for oha (default: unset = saturation)
#   ORDER           interleaved or grouped (default: interleaved)
#   PAGE_CACHE      page-cache scenario for /bench (default: false)
#   PAGE_CACHE_TTL  page-cache TTL seconds (default: 3600)
#   DOCKER_BIN      docker CLI binary (default: docker)
#   APP_CPUS        CPU limit per app container (default: 1.0)
#   APP_MEMORY      memory limit per app container (default: 512m)
#   DB_MEMORY       memory limit per database container (default: 512m)
#   LOADGEN_CPUS    CPU limit for the load generator (default: 1.0)
#   LOADGEN_MEMORY  memory limit for the load generator (default: 256m)
#   PHP_WORKERS     PHP-FPM static workers (default: 4)
#   NGINX_WORKERS   nginx worker processes (default: 2)
#   APACHE_WORKERS  Apache event MPM workers (default: 4)
#
# The script owns the method; the published article owns the numbers.
# A full run refuses a dirty tracked worktree. A smoke run (RUNS=1 DURATION=1
# WARMUP=1) allows a dirty worktree and records dirty=true in environment.txt.
set -euo pipefail

ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
# shellcheck source=bin/lab/bench/versions.env
. "$ROOT/bin/lab/bench/versions.env"
# shellcheck source=bin/lab/bench/lib.sh
. "$ROOT/bin/lab/bench/lib.sh"

LAB_ROOT=${LAB_ROOT:-/tmp/php-bench-docker}
RUNS=${RUNS:-7}
WARMUP=${WARMUP:-5}
DURATION=${DURATION:-10}
CONCURRENCY=${CONCURRENCY:-}
RATE=${RATE:-}
ORDER=${ORDER:-interleaved}
PAGE_CACHE=${PAGE_CACHE:-false}
PAGE_CACHE_TTL=${PAGE_CACHE_TTL:-3600}
DOCKER_BIN=${DOCKER_BIN:-docker}
APP_CPUS=${APP_CPUS:-1.0}
APP_MEMORY=${APP_MEMORY:-512m}
DB_MEMORY=${DB_MEMORY:-512m}
LOADGEN_CPUS=${LOADGEN_CPUS:-1.0}
LOADGEN_MEMORY=${LOADGEN_MEMORY:-256m}
PHP_WORKERS=${PHP_WORKERS:-4}
NGINX_WORKERS=${NGINX_WORKERS:-2}
APACHE_WORKERS=${APACHE_WORKERS:-4}
COMPOSE_PROJECT_NAME=${COMPOSE_PROJECT_NAME:-php-bench-docker}

usage() {
    awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "${BASH_SOURCE[0]}"
}

ENGINE_ARG=all
SERVER_ARG=all
SKIP_BUILD=false
while [ $# -gt 0 ]; do
    case "$1" in
        -h|--help) usage; exit 0 ;;
        --skip-build) SKIP_BUILD=true ;;
        --engine=*) ENGINE_ARG=${1#--engine=} ;;
        --engine)
            [ $# -ge 2 ] || { echo "--engine needs a value" >&2; exit 2; }
            ENGINE_ARG=$2
            shift
            ;;
        --server=*) SERVER_ARG=${1#--server=} ;;
        --server)
            [ $# -ge 2 ] || { echo "--server needs a value" >&2; exit 2; }
            SERVER_ARG=$2
            shift
            ;;
        all) ENGINE_ARG=all; SERVER_ARG=all ;;
        sqlite|mariadb|pgsql) ENGINE_ARG=$1 ;;
        nginx|apache) SERVER_ARG=$1 ;;
        *) echo "unknown argument '$1' (see --help)" >&2; exit 2 ;;
    esac
    shift
done

case "$ENGINE_ARG" in
    sqlite|mariadb|pgsql|all) ;;
    *) echo "unknown engine '$ENGINE_ARG' (sqlite|mariadb|pgsql|all)" >&2; exit 2 ;;
esac

case "$SERVER_ARG" in
    nginx|apache|all) ;;
    *) echo "unknown server '$SERVER_ARG' (nginx|apache|all)" >&2; exit 2 ;;
esac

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

for name_value in "RUNS=$RUNS" "WARMUP=$WARMUP" "DURATION=$DURATION"; do
    name=${name_value%%=*}
    value=${name_value#*=}
    case "$value" in
        ''|*[!0-9]*) echo "$name must be a positive integer" >&2; exit 2 ;;
    esac
    if [ "$value" -le 0 ]; then
        echo "$name must be a positive integer" >&2
        exit 2
    fi
done

if [ -n "$RATE" ]; then
    case "$RATE" in
        ''|*[!0-9]*) echo "RATE must be a positive integer" >&2; exit 2 ;;
    esac
    if [ "$RATE" -le 0 ]; then
        echo "RATE must be a positive integer" >&2
        exit 2
    fi
fi

for name_value in "PHP_WORKERS=$PHP_WORKERS" "NGINX_WORKERS=$NGINX_WORKERS" "APACHE_WORKERS=$APACHE_WORKERS"; do
    name=${name_value%%=*}
    value=${name_value#*=}
    case "$value" in
        ''|*[!0-9]*) echo "$name must be a positive integer" >&2; exit 2 ;;
    esac
    if [ "$value" -le 0 ]; then
        echo "$name must be a positive integer" >&2
        exit 2
    fi
done

case "$APP_CPUS" in
    ''|*[!0-9.]*|*.*.*|.[0-9]*|*.) echo "APP_CPUS must be a positive number" >&2; exit 2 ;;
esac

if [ -z "$CONCURRENCY" ]; then
    CONCURRENCY=$PHP_WORKERS
fi
case "$CONCURRENCY" in
    ''|*[!0-9]*) echo "CONCURRENCY must be a positive integer" >&2; exit 2 ;;
esac
if [ "$CONCURRENCY" -le 0 ]; then
    echo "CONCURRENCY must be a positive integer" >&2
    exit 2
fi

if ! command -v "$DOCKER_BIN" >/dev/null 2>&1; then
    echo "missing prerequisite: Docker Compose (Docker Engine with Compose v2); docker command not found: $DOCKER_BIN" >&2
    exit 2
fi

if ! "$DOCKER_BIN" compose version >/dev/null 2>&1; then
    echo "missing prerequisite: Docker Compose v2 (docker compose is not available through $DOCKER_BIN)" >&2
    exit 2
fi

if ! "$DOCKER_BIN" info >/dev/null 2>&1; then
    echo "missing prerequisite: Docker daemon is not reachable; start Docker Engine and rerun" >&2
    exit 2
fi

IS_SMOKE=false
if [ "$RUNS" -eq 1 ] && [ "$DURATION" -eq 1 ] && [ "$WARMUP" -eq 1 ]; then
    IS_SMOKE=true
fi

DIRTY=false
if git -C "$ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    if [ -n "$(git -C "$ROOT" status --porcelain --untracked-files=no)" ]; then
        DIRTY=true
    fi
fi

if [ "$DIRTY" = true ] && [ "$IS_SMOKE" = false ]; then
    echo "refusing a full run on a dirty tracked worktree; commit your changes or use RUNS=1 DURATION=1 WARMUP=1" >&2
    exit 2
fi

if ! ls "$ROOT"/public/dist/*/manifest.json >/dev/null 2>&1; then
    echo "missing built public/dist: run make assets first" >&2
    exit 2
fi

WORK="$LAB_ROOT/docker/work"
mkdir -p "$LAB_ROOT/docker/env" "$WORK"
umask 077
if [ -z "${BENCH_DB_PASSWORD:-}" ]; then
    BENCH_DB_PASSWORD=$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')
fi
BENCH_DB_USER=${BENCH_DB_USER:-bench}
export BENCH_DB_PASSWORD BENCH_DB_USER
cat > "$LAB_ROOT/docker/env/bench.env" <<EOF
BENCH_DB_PASSWORD=${BENCH_DB_PASSWORD}
BENCH_DB_USER=${BENCH_DB_USER}
EOF
chmod 600 "$LAB_ROOT/docker/env/bench.env"
umask 022

export PHP_IMAGE NGINX_IMAGE APACHE_IMAGE MARIADB_IMAGE POSTGRES_IMAGE COMPOSER_IMAGE OHA_IMAGE OHA_VERSION LARAVEL_VERSION SYMFONY_VERSION
export LAB_ROOT APP_CPUS APP_MEMORY DB_MEMORY LOADGEN_CPUS LOADGEN_MEMORY PHP_WORKERS NGINX_WORKERS APACHE_WORKERS
export RUNS WARMUP DURATION CONCURRENCY RATE ORDER PAGE_CACHE_TTL COMPOSE_PROJECT_NAME
export BENCH_CONTEXT="$LAB_ROOT/docker/context" BENCH_WORK_DIR="$WORK"

CURRENT_ENGINE=sqlite
CURRENT_SERVER=nginx
CURRENT_PAGE_CACHE=false
CURRENT_PAGE_CACHE_PASS=false
CURRENT_BENCH_PAGE_CACHE=0
CURRENT_ENGINE_LABEL=sqlite
NATIVA_DB_DSN="sqlite:/app/storage/data/bench.sqlite"
LARAVEL_DB_DSN="sqlite:/app/storage/data/bench.sqlite"
SYMFONY_DB_DSN="sqlite:/app/var/bench.sqlite"
PASS_ROOT=""
STACK_ACTIVE=false
MEMORY_SAMPLER_PID=""
CURRENT_RECORD_ENGINE=""
CURRENT_RECORD_SERVER=""
CURRENT_RECORD_PAGE_CACHE=""
CURRENT_RECORD_PATH=""
CURRENT_RECORD_DONE=true
GLOBAL_MANIFEST="$LAB_ROOT/docker/run-manifest.tsv"

compose() {
    local args=(-f "$ROOT/bin/lab/docker/compose.yaml" --env-file "$LAB_ROOT/docker/env/bench.env" --profile "$CURRENT_SERVER")
    case "$CURRENT_ENGINE" in
        mariadb|pgsql) args+=(--profile "$CURRENT_ENGINE") ;;
    esac
    "$DOCKER_BIN" compose "${args[@]}" "$@"
}

cleanup() {
    if [ -n "$MEMORY_SAMPLER_PID" ]; then
        kill "$MEMORY_SAMPLER_PID" 2>/dev/null || true
        wait "$MEMORY_SAMPLER_PID" 2>/dev/null || true
        MEMORY_SAMPLER_PID=""
    fi
    if [ "$CURRENT_RECORD_DONE" = false ] && [ -n "$CURRENT_RECORD_PATH" ]; then
        printf '%s\t%s\t%s\tfailed\t%s\n' "$CURRENT_RECORD_ENGINE" "$CURRENT_RECORD_SERVER" "$CURRENT_RECORD_PAGE_CACHE" "$CURRENT_RECORD_PATH" >> "$GLOBAL_MANIFEST"
        printf 'engine\tserver\tpage_cache\tstatus\tpath\n%s\t%s\t%s\tfailed\t%s\n' \
            "$CURRENT_RECORD_ENGINE" "$CURRENT_RECORD_SERVER" "$CURRENT_RECORD_PAGE_CACHE" "$CURRENT_RECORD_PATH" > "$CURRENT_RECORD_PATH/manifest.tsv"
        CURRENT_RECORD_DONE=true
    fi
    if [ "$STACK_ACTIVE" = true ]; then
        compose down --remove-orphans -v >/dev/null 2>&1 || true
        STACK_ACTIVE=false
    fi
}
trap cleanup EXIT

set_pass_env() {
    local engine="$1" server="$2" page_cache="$3"
    CURRENT_ENGINE_LABEL="$engine"
    CURRENT_ENGINE="$engine"
    CURRENT_SERVER="$server"
    CURRENT_PAGE_CACHE="$page_cache"

    if [ "$page_cache" = true ]; then
        CURRENT_PAGE_CACHE_PASS=true
        CURRENT_BENCH_PAGE_CACHE=1
        CURRENT_ENGINE=sqlite
        CURRENT_ENGINE_LABEL=none
    else
        CURRENT_PAGE_CACHE_PASS=false
        CURRENT_BENCH_PAGE_CACHE=0
    fi

    case "$CURRENT_ENGINE" in
        sqlite)
            NATIVA_DB_DSN="sqlite:/app/storage/data/bench.sqlite"
            LARAVEL_DB_DSN="sqlite:/app/storage/data/bench.sqlite"
            SYMFONY_DB_DSN="sqlite:/app/var/bench.sqlite"
            ;;
        mariadb)
            NATIVA_DB_DSN="mysql:host=mariadb;dbname=bench_nativa;charset=utf8mb4"
            LARAVEL_DB_DSN="mysql:host=mariadb;dbname=bench_laravel;charset=utf8mb4"
            SYMFONY_DB_DSN="mysql:host=mariadb;dbname=bench_symfony;charset=utf8mb4"
            ;;
        pgsql)
            NATIVA_DB_DSN="pgsql:host=postgres;dbname=bench_nativa"
            LARAVEL_DB_DSN="pgsql:host=postgres;dbname=bench_laravel"
            SYMFONY_DB_DSN="pgsql:host=postgres;dbname=bench_symfony"
            ;;
    esac

    export WEB_SERVER="$server" PAGE_CACHE="$page_cache" BENCH_PAGE_CACHE="$CURRENT_BENCH_PAGE_CACHE"
    export BENCH_DB_ENGINE="$CURRENT_ENGINE" NATIVA_DB_DSN LARAVEL_DB_DSN SYMFONY_DB_DSN
    export BENCH_CONTEXT BENCH_WORK_DIR BENCH_DB_USER BENCH_DB_PASSWORD
    export PHP_WORKERS NGINX_WORKERS APACHE_WORKERS APP_CPUS APP_MEMORY DB_MEMORY LOADGEN_CPUS LOADGEN_MEMORY
    export PHP_IMAGE NGINX_IMAGE APACHE_IMAGE MARIADB_IMAGE POSTGRES_IMAGE COMPOSER_IMAGE OHA_IMAGE OHA_VERSION LARAVEL_VERSION SYMFONY_VERSION
}

stage_context() {
    local page_cache="$1"
    local ctx="$LAB_ROOT/docker/context"

    rm -rf "$ctx"
    mkdir -p "$ctx"
    git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$ctx"
    rm -rf "$ctx/.git" "$ctx/vendor" "$ctx/storage"

    # The lab files come from the working tree so a dirty smoke run tests the
    # current lab code; on a clean tree they are identical to HEAD.
    rm -rf "$ctx/bin/lab"
    mkdir -p "$ctx/bin/lab"
    cp -a "$ROOT/bin/lab/." "$ctx/bin/lab/"

    mkdir -p "$ctx/public"
    cp -a "$ROOT/public/dist" "$ctx/public/dist"

    rm -rf "$ctx/src/Modules/Bench"
    cp -a "$ROOT/bin/lab/bench/nativa-module" "$ctx/src/Modules/Bench"

    if [ "$page_cache" = true ]; then
        rm -rf "$ctx/src/Modules/PageCache" "$ctx/src/Modules/ContentLocale"
        cp -a "$ROOT/modules/PageCache" "$ctx/src/Modules/PageCache"
        cp -a "$ROOT/modules/ContentLocale" "$ctx/src/Modules/ContentLocale"
    fi

    rm -rf "$ctx/.git" "$ctx/vendor" "$ctx/storage"

    if ! ls "$ctx"/public/dist/*/manifest.json >/dev/null 2>&1; then
        echo "staging context has no public/dist/*/manifest.json" >&2
        return 1
    fi
    if [ -e "$ctx/.git" ] || [ -e "$ctx/vendor" ] || [ -e "$ctx/storage" ]; then
        echo "staging context carries forbidden host state" >&2
        return 1
    fi
}

wait_ready() {
    local deadline=$((SECONDS + 240))
    local side

    case "$CURRENT_ENGINE" in
        mariadb)
            until compose exec -T mariadb sh -c 'mariadb -h 127.0.0.1 -u"$BENCH_DB_USER" -p"$BENCH_DB_PASSWORD" -e "USE bench_laravel" >/dev/null 2>&1'; do
                if [ "$SECONDS" -ge "$deadline" ]; then
                    echo "mariadb did not become ready" >&2
                    return 1
                fi
                sleep 0.5
            done
            ;;
        pgsql)
            until compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d bench_laravel -c "SELECT 1" >/dev/null 2>&1'; do
                if [ "$SECONDS" -ge "$deadline" ]; then
                    echo "postgres did not become ready" >&2
                    return 1
                fi
                sleep 0.5
            done
            ;;
    esac

    for side in nativa laravel symfony; do
        until compose exec -T loadgen sh -c "curl -fsS -m 2 http://${side}:8080/api/ping >/dev/null 2>&1"; do
            if [ "$SECONDS" -ge "$deadline" ]; then
                echo "side $side did not answer" >&2
                return 1
            fi
            sleep 0.5
        done
    done
}

assert_php_all() {
    local side
    for side in nativa laravel symfony; do
        compose exec -T "$side" php -r '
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
        ' || {
            echo "PHP prerequisite failed in $side" >&2
            return 1
        }
    done
}

curl_request() {
    local side="$1" method="$2" path="$3" body="${4:-}" ctype="${5:-}" cookie_jar="${6:-}"
    local args=(-sS -m 20 -X "$method" -D /work/preflight.headers -o /work/preflight.body -w '%{http_code}')

    if [ -n "$body" ] && [ "$body" != "-" ]; then
        args+=(-H "Content-Type: ${ctype:-application/json}" --data-binary "@/opt/bench/docker/${body}")
    fi
    if [ -n "$cookie_jar" ]; then
        args+=(-b "/work/${cookie_jar}" -c "/work/${cookie_jar}")
    fi

    rm -f "$WORK/preflight.headers" "$WORK/preflight.body"

    local status
    status=$(compose exec -T loadgen curl "${args[@]}" "http://${side}:8080${path}")
    status=${status//$'\r'/}
    status=${status//$'\n'/}
    printf '%s' "$status"
}

cookie_from_headers() {
    grep -i '^set-cookie:' "$WORK/preflight.headers" | head -n1 \
        | sed -E 's/^[Ss]et-[Cc]ookie:[[:space:]]*([^;]+).*/\1/' \
        | tr -d '\r\n'
}

check_status() {
    local got="$1" want="$2" label="$3"
    if [ "$got" != "$want" ]; then
        echo "preflight failed for $label: expected HTTP $want, got $got" >&2
        return 1
    fi
}

check_body() {
    local expect="$1" label="$2"
    if ! php -r '
        $bodyFile = $argv[1];
        $expect = json_decode($argv[2], true);
        if (!is_array($expect)) { exit(2); }
        $kind = $expect["kind"] ?? "";
        if ("file" === $kind) {
            $path = rtrim($argv[3], "/") . "/" . (string) ($expect["path"] ?? "");
            exit(hash_file("sha256", $bodyFile) === hash_file("sha256", $path) ? 0 : 1);
        }
        $data = json_decode((string) file_get_contents($bodyFile), true);
        if (!is_array($data)) { exit(1); }
        if (array_key_exists("equals", $expect)) {
            exit($data === $expect["equals"] ? 0 : 1);
        }
        if (isset($expect["key"])) {
            $value = $data[$expect["key"]] ?? null;
            $type = $expect["type"] ?? "";
            if ("int" === $type) { exit(is_int($value) ? 0 : 1); }
            if ("positive-int" === $type) { exit(is_int($value) && $value > 0 ? 0 : 1); }
        }
        exit(1);
    ' "$WORK/preflight.body" "$expect" "$ROOT/bin/lab/bench"; then
        echo "preflight failed for $label: body $(head -c 200 "$WORK/preflight.body" 2>/dev/null)" >&2
        return 1
    fi
}

check_visits() {
    local want="$1" label="$2"
    if ! php -r '$d = json_decode((string) file_get_contents($argv[1]), true); exit(is_array($d) && ($d["visits"] ?? null) === (int) $argv[2] ? 0 : 1);' "$WORK/preflight.body" "$want"; then
        echo "preflight failed for $label: expected visits=$want, body $(head -c 200 "$WORK/preflight.body")" >&2
        return 1
    fi
}

state_snapshot() {
    local side="$1" out="$2" dirs
    case "$side" in
        nativa) dirs="storage/sessions storage/cache" ;;
        laravel) dirs="storage/framework/sessions storage/framework/cache" ;;
        symfony) dirs="var/sessions var/cache" ;;
        *) echo "unknown side $side" >&2; return 1 ;;
    esac
    local script='for dir in '"$dirs"'; do if [ -d "$dir" ]; then find "$dir" -type f -printf "%p\t%s\t%T@\n" 2>/dev/null | sort; fi; done'
    compose exec -T "$side" sh -c "$script" > "$out"
}

db_counts() {
    local side="$1" out="$2"
    compose exec -T "$side" php /opt/bench/docker/helper.php db-counts > "$out"
}

check_no_write() {
    local side="$1" label="$2" before="$3" after="$4"
    if ! cmp -s "$before" "$after"; then
        echo "no-write check failed for $side $label: storage changed during preflight" >&2
        diff -u "$before" "$after" | sed -n '1,40p' >&2 || true
        return 1
    fi
}

reset_side() {
    local side="$1" scope="${2:-all}" sessions cache
    case "$side" in
        nativa) sessions="storage/sessions"; cache="storage/cache/pages" ;;
        laravel) sessions="storage/framework/sessions"; cache="storage/framework/cache/bench-page.html" ;;
        symfony) sessions="var/sessions"; cache="var/cache/bench-page.html" ;;
        *) echo "unknown side $side" >&2; return 1 ;;
    esac
    compose exec -T "$side" php /opt/bench/docker/helper.php state-clear /app "$sessions" "$cache" "$scope" >/dev/null
    compose exec -T "$side" php /opt/bench/docker/helper.php db-reset "$CURRENT_ENGINE" >/dev/null
}

declare -a r_names=() r_methods=() r_paths=() r_bodies=() r_ctypes=() r_statuses=() r_mutations=() r_expects=()

load_routes() {
    r_names=() r_methods=() r_paths=() r_bodies=() r_ctypes=() r_statuses=() r_mutations=() r_expects=()
    local name method path body ctype status mutation kind expect
    while IFS=$'\t' read -r name method path body ctype status mutation kind expect; do
        [ -n "$name" ] || continue
        if [ "$CURRENT_PAGE_CACHE_PASS" = true ] && [ "$path" != "/bench" ]; then
            continue
        fi
        r_names+=("$name")
        r_methods+=("$method")
        r_paths+=("$path")
        r_bodies+=("$body")
        r_ctypes+=("$ctype")
        r_statuses+=("$status")
        r_mutations+=("$mutation")
        r_expects+=("$expect")
    done < <(php "$ROOT/bin/lab/bench/docker/routes.php")
    if [ ${#r_names[@]} -eq 0 ]; then
        echo "no routes selected" >&2
        return 1
    fi
}

preflight_all() {
    local side idx name method path body ctype status mutation expect
    local code count_before count_after

    for side in nativa laravel symfony; do
        echo "==> preflight $side"
        reset_side "$side" all

        # Compile-cache warm-up: Blade and Twig view compilation must not look
        # like a read-only write during the preflight snapshots.
        for idx in "${!r_names[@]}"; do
            curl_request "$side" "${r_methods[$idx]}" "${r_paths[$idx]}" "${r_bodies[$idx]}" "${r_ctypes[$idx]}" >/dev/null
        done

        for idx in "${!r_names[@]}"; do
            name=${r_names[$idx]}
            method=${r_methods[$idx]}
            path=${r_paths[$idx]}
            body=${r_bodies[$idx]}
            ctype=${r_ctypes[$idx]}
            status=${r_statuses[$idx]}
            mutation=${r_mutations[$idx]}
            expect=${r_expects[$idx]}

            reset_side "$side" all

            if [ "$CURRENT_PAGE_CACHE_PASS" = true ] && [ "$path" = "/bench" ]; then
                code=$(curl_request "$side" GET /bench - -)
                check_status "$code" 200 "$side $path cache prime"
            fi

            case "$mutation" in
                read-only)
                    state_snapshot "$side" "$WORK/state-before.txt"
                    db_counts "$side" "$WORK/db-before.txt"
                    code=$(curl_request "$side" "$method" "$path" "$body" "$ctype")
                    check_status "$code" "$status" "$side $path"
                    check_body "$expect" "$side $path"
                    if [ "$CURRENT_PAGE_CACHE_PASS" = true ] && [ "$path" = "/bench" ]; then
                        if ! grep -qi '^x-cache:[[:space:]]*HIT' "$WORK/preflight.headers"; then
                            echo "preflight failed for $side $path: expected X-Cache: HIT" >&2
                            return 1
                        fi
                    fi
                    state_snapshot "$side" "$WORK/state-after.txt"
                    db_counts "$side" "$WORK/db-after.txt"
                    check_no_write "$side" "$path" "$WORK/state-before.txt" "$WORK/state-after.txt"
                    check_no_write "$side" "$path db" "$WORK/db-before.txt" "$WORK/db-after.txt"
                    cp "$WORK/preflight.headers" "$PASS_ROOT/preflight/${side}-${name}.headers"
                    cp "$WORK/preflight.body" "$PASS_ROOT/preflight/${side}-${name}.body"
                    echo "    ok $side $method $path $status"
                    ;;
                session)
                    rm -f "$WORK/session-$side.jar"
                    state_snapshot "$side" "$WORK/state-before.txt"
                    code=$(curl_request "$side" "$method" "$path" - - "session-$side.jar")
                    check_status "$code" "$status" "$side $path first"
                    check_visits 1 "$side $path first"
                    state_snapshot "$side" "$WORK/state-after.txt"
                    if cmp -s "$WORK/state-before.txt" "$WORK/state-after.txt"; then
                        echo "session check failed for $side $path: first request did not change session storage" >&2
                        return 1
                    fi
                    cp "$WORK/preflight.headers" "$PASS_ROOT/preflight/${side}-${name}-first.headers"
                    cp "$WORK/preflight.body" "$PASS_ROOT/preflight/${side}-${name}-first.body"
                    code=$(curl_request "$side" "$method" "$path" - - "session-$side.jar")
                    check_status "$code" "$status" "$side $path second"
                    check_visits 2 "$side $path second"
                    cp "$WORK/preflight.headers" "$PASS_ROOT/preflight/${side}-${name}-second.headers"
                    cp "$WORK/preflight.body" "$PASS_ROOT/preflight/${side}-${name}-second.body"
                    echo "    ok $side $method $path 1 -> 2"
                    ;;
                insert-row)
                    db_counts "$side" "$WORK/db-before.txt"
                    code=$(curl_request "$side" "$method" "$path" "$body" "$ctype")
                    check_status "$code" "$status" "$side $path"
                    check_body "$expect" "$side $path"
                    db_counts "$side" "$WORK/db-after.txt"
                    count_before=$(awk -F'\t' '$1 == "bench_item" { print $2 }' "$WORK/db-before.txt")
                    count_after=$(awk -F'\t' '$1 == "bench_item" { print $2 }' "$WORK/db-after.txt")
                    if [ "$count_after" -ne $((count_before + 1)) ]; then
                        echo "mutation check failed for $side $path: bench_item rows $count_before -> $count_after" >&2
                        return 1
                    fi
                    cp "$WORK/preflight.headers" "$PASS_ROOT/preflight/${side}-${name}.headers"
                    cp "$WORK/preflight.body" "$PASS_ROOT/preflight/${side}-${name}.body"
                    echo "    ok $side $method $path rows $count_before -> $count_after"
                    ;;
                *)
                    echo "unknown mutation rule '$mutation' for $path" >&2
                    return 1
                    ;;
            esac
        done
    done
}

prepare_measure_state() {
    local side="$1" name="$2" path="$3"

    if [ "$name" = "session" ]; then
        reset_side "$side" session
        rm -f "$PASS_ROOT/cookies/session-$side.txt"
        curl_request "$side" GET /session - - >/dev/null
        local cookie
        cookie=$(cookie_from_headers)
        if [ -z "$cookie" ]; then
            echo "session seed for $side returned no Set-Cookie" >&2
            return 1
        fi
        printf '%s\n' "$cookie" > "$PASS_ROOT/cookies/session-$side.txt"
    else
        reset_side "$side" cache
        if [ "$CURRENT_PAGE_CACHE_PASS" = true ] && [ "$path" = "/bench" ]; then
            curl_request "$side" GET /bench - - >/dev/null
        fi
    fi
}

load_gen_args() {
    local side="$1" method="$2" path="$3" body="$4" ctype="$5" seconds="$6"
    LOADGEN_ARGS=(-z "${seconds}s" -c "$CONCURRENCY" --no-tui --output-format json)
    if [ -n "$RATE" ]; then
        LOADGEN_ARGS+=(-q "$RATE" --latency-correction)
    fi
    if [ "$method" != "GET" ]; then
        LOADGEN_ARGS+=(-m "$method")
    fi
    if [ -n "$body" ] && [ "$body" != "-" ]; then
        LOADGEN_ARGS+=(-D "/opt/bench/docker/$body" -T "${ctype:-application/json}")
    fi
    if [ "$method" = "GET" ] && [ "$path" = "/session" ] && [ -f "$PASS_ROOT/cookies/session-$side.txt" ]; then
        LOADGEN_ARGS+=(-H "Cookie: $(cat "$PASS_ROOT/cookies/session-$side.txt")")
    fi
    LOADGEN_ARGS+=("http://${side}:8080${path}")
}

warmup_all() {
    local side idx name method path body ctype
    for side in nativa laravel symfony; do
        mkdir -p "$PASS_ROOT/results/$side"
        for idx in "${!r_names[@]}"; do
            name=${r_names[$idx]}
            method=${r_methods[$idx]}
            path=${r_paths[$idx]}
            body=${r_bodies[$idx]}
            ctype=${r_ctypes[$idx]}
            echo "==> warmup $side $name ${WARMUP}s"
            prepare_measure_state "$side" "$name" "$path"
            load_gen_args "$side" "$method" "$path" "$body" "$ctype" "$WARMUP"
            compose exec -T loadgen oha "${LOADGEN_ARGS[@]}" > "$PASS_ROOT/results/$side/${name}-warmup.json"
        done
    done
}

measure_run() {
    local side="$1" name="$2" method="$3" path="$4" body="$5" ctype="$6" round="$7"
    local file="$PASS_ROOT/results/$side/${name}-round-${round}.json"
    load_gen_args "$side" "$method" "$path" "$body" "$ctype" "$DURATION"
    compose exec -T loadgen oha "${LOADGEN_ARGS[@]}" > "$file"
    local line a b c d e
    line=$(php "$ROOT/bin/lab/bench/oha-metrics.php" "$file")
    IFS=$'\t' read -r a b c d e <<<"$line"
    if ! awk -v e="$e" 'BEGIN { exit (e + 0 == 1 ? 0 : 1) }'; then
        echo "run failed for $side $name round $round: success_rate=$e (see $file)" >&2
        return 1
    fi
    printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
        "$side" "$name" "$round" "$a" "$b" "$c" "$d" "$e" >> "$PASS_ROOT/runs.tsv"
}

measure_rounds() {
    local r i j route_idx side_idx
    local sides=(nativa laravel symfony)

    if [ "$ORDER" = grouped ]; then
        for side in "${sides[@]}"; do
            for i in "${!r_names[@]}"; do
                for r in $(seq 1 "$RUNS"); do
                    measure_run "$side" "${r_names[$i]}" "${r_methods[$i]}" "${r_paths[$i]}" "${r_bodies[$i]}" "${r_ctypes[$i]}" "$r"
                done
            done
        done
        return 0
    fi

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
}

start_memory_sampler() {
    : > "$PASS_ROOT/memory-samples.tsv"
    (
        while true; do
            "$DOCKER_BIN" stats --no-stream --format '{{.Names}}\t{{.MemUsage}}' 2>/dev/null | while IFS=$'\t' read -r cname usage; do
                side=$(printf '%s' "$cname" | sed -nE 's/^.*-(nativa|laravel|symfony)-[0-9]+$/\1/p')
                [ -n "$side" ] || continue
                kb=$(printf '%s' "$usage" | awk '{
                    unit = $1;
                    sub(/^[0-9.]+/, "", unit);
                    number = $1;
                    sub(/[A-Za-z]+$/, "", number);
                    number += 0;
                    if (unit ~ /^GiB/) kb = number * 1024 * 1024;
                    else if (unit ~ /^MiB/) kb = number * 1024;
                    else if (unit ~ /^KiB/) kb = number;
                    else if (unit ~ /^B/) kb = number / 1024;
                    else kb = number;
                    printf "%.0f", kb;
                }')
                [ -n "$kb" ] && printf '%s\t%s\n' "$side" "$kb" >> "$PASS_ROOT/memory-samples.tsv"
            done || true
            sleep 0.5
        done
    ) &
    MEMORY_SAMPLER_PID=$!
}

stop_memory_sampler() {
    if [ -n "$MEMORY_SAMPLER_PID" ]; then
        kill "$MEMORY_SAMPLER_PID" 2>/dev/null || true
        wait "$MEMORY_SAMPLER_PID" 2>/dev/null || true
        MEMORY_SAMPLER_PID=""
    fi
}

collect_memory() {
    local side bytes kb origin
    printf 'side\tpeak_memory_kb\tsource\n' > "$PASS_ROOT/memory.tsv"
    for side in nativa laravel symfony; do
        bytes=$(compose exec -T "$side" sh -c 'if [ -r /sys/fs/cgroup/memory.peak ]; then cat /sys/fs/cgroup/memory.peak; elif [ -r /sys/fs/cgroup/memory/memory.max_usage_in_bytes ]; then cat /sys/fs/cgroup/memory/memory.max_usage_in_bytes; fi' 2>/dev/null | tr -d ' \r\n')
        if [[ "$bytes" =~ ^[0-9]+$ ]] && [ "$bytes" -gt 0 ]; then
            kb=$((bytes / 1024))
            origin="cgroup-memory.peak"
        else
            kb=$(awk -F'\t' -v s="$side" '$1 == s && $2 + 0 > max { max = $2 + 0 } END { print max + 0 }' "$PASS_ROOT/memory-samples.tsv" 2>/dev/null || echo 0)
            origin="docker-stats"
            [ -n "$kb" ] || kb=0
        fi
        printf '%s\t%s\t%s\n' "$side" "$kb" "$origin" >> "$PASS_ROOT/memory.tsv"
    done
}

collect_sizes() {
    local side image row
    printf 'side\ttotal_bytes\ttotal_files\tvendor_bytes\tvendor_files\tphp_files\n' > "$PASS_ROOT/sizes.tsv"
    for side in nativa laravel symfony; do
        image=$(compose images -q "$side" 2>/dev/null | head -n1 | tr -d '\r')
        if [ -z "$image" ]; then
            printf '%s\tunknown\tunknown\tunknown\tunknown\tunknown\n' "$side" >> "$PASS_ROOT/sizes.tsv"
            continue
        fi
        row=$("$DOCKER_BIN" run --rm --entrypoint sh "$image" -c '
            total_bytes=$(du -sb /app | cut -f1)
            total_files=$(find /app -type f | wc -l | tr -d " ")
            if [ -d /app/vendor ]; then
                vendor_bytes=$(du -sb /app/vendor | cut -f1)
                vendor_files=$(find /app/vendor -type f | wc -l | tr -d " ")
            else
                vendor_bytes=0
                vendor_files=0
            fi
            php_files=$(find /app -type f -name "*.php" | wc -l | tr -d " ")
            printf "%s\t%s\t%s\t%s\t%s" "$total_bytes" "$total_files" "$vendor_bytes" "$vendor_files" "$php_files"
        ' | tr -d '\r\n')
        printf '%s\t%s\n' "$side" "$row" >> "$PASS_ROOT/sizes.tsv"
    done
}

write_summary() {
    local side name stats p50 p95 p99
    printf 'side\troute\tmedian_rps\tmin_rps\tmax_rps\tstddev_rps\tcv\tp50_ms\tp95_ms\tp99_ms\n' > "$PASS_ROOT/result-table.tsv"
    for side in nativa laravel symfony; do
        for name in "${r_names[@]}"; do
            stats=$(rps_stats "$PASS_ROOT/runs.tsv" "$side" "$name")
            p50=$(column_median "$PASS_ROOT/runs.tsv" "$side" "$name" 5)
            p95=$(column_median "$PASS_ROOT/runs.tsv" "$side" "$name" 6)
            p99=$(column_median "$PASS_ROOT/runs.tsv" "$side" "$name" 7)
            printf '%s\t%s\t%s\t%s\t%s\t%s\n' \
                "$side" "$name" "$stats" "$p50" "$p95" "$p99" >> "$PASS_ROOT/result-table.tsv"
        done
    done
}

image_id_for() {
    compose images -q "$1" 2>/dev/null | head -n1 | tr -d '\r'
}

image_digest_for() {
    local image="$1"
    if [ -z "$image" ]; then
        printf 'none'
        return 0
    fi
    local digest
    digest=$("$DOCKER_BIN" image inspect --format '{{join .RepoDigests ","}}' "$image" 2>/dev/null | tr -d '\r\n') || true
    printf '%s' "${digest:-none}"
}

framework_version() {
    local side="$1" package="$2" out
    out=$(compose exec -T "$side" php -r '
        $file = "/app/vendor/composer/installed.json";
        if (!is_file($file)) { echo "artifact"; exit(0); }
        $data = json_decode((string) file_get_contents($file), true);
        $packages = is_array($data) ? ($data["packages"] ?? $data) : [];
        foreach ($packages as $package) {
            if (is_array($package) && ($package["name"] ?? "") === $argv[1]) {
                echo (string) ($package["version"] ?? "unknown");
                exit(0);
            }
        }
        echo "unknown";
    ' "$package" 2>/dev/null | tr -d '\r\n') || out="unknown"
    printf '%s' "${out:-unknown}"
}

write_environment() {
    local commit dirty_value date_utc host_cpus
    local php_version php_extensions webserver_version db_version
    local id_nativa id_laravel id_symfony digest_nativa digest_laravel digest_symfony
    local laravel_version symfony_version engine_label routes_csv load_version
    local limit_workers

    date_utc=$(date -u '+%Y-%m-%dT%H:%M:%SZ')
    commit=$(git -C "$ROOT" rev-parse HEAD 2>/dev/null || echo unknown)
    if [ "$DIRTY" = true ]; then dirty_value=true; else dirty_value=false; fi
    host_cpus=$(getconf _NPROCESSORS_ONLN 2>/dev/null || nproc 2>/dev/null || echo unknown)
    engine_label=$CURRENT_ENGINE_LABEL

    php_version=$(compose exec -T nativa php -r 'echo PHP_VERSION;' 2>/dev/null | tr -d '\r\n') || php_version="unknown"
    [ -n "$php_version" ] || php_version="unknown"
    php_extensions=$(compose exec -T nativa php -r 'echo implode(",", get_loaded_extensions());' 2>/dev/null | tr -d '\r\n') || php_extensions="unknown"
    [ -n "$php_extensions" ] || php_extensions="unknown"

    webserver_version=$(compose exec -T nativa sh -c 'if [ "$WEB_SERVER" = "nginx" ]; then nginx -v 2>&1; else apache2 -v 2>&1 | head -n1; fi' 2>/dev/null | tr -d '\r\n') || webserver_version="unknown"
    [ -n "$webserver_version" ] || webserver_version="unknown"

    case "$engine_label" in
        mariadb) db_version=$(compose exec -T mariadb mariadb -V 2>/dev/null | tr -d '\r\n') || true ;;
        pgsql) db_version=$(compose exec -T postgres postgres --version 2>/dev/null | tr -d '\r\n') || true ;;
        sqlite) db_version=$(compose exec -T nativa php -r 'echo SQLite3::version()["versionString"];' 2>/dev/null | tr -d '\r\n') || true ;;
        *) db_version="none" ;;
    esac
    [ -n "${db_version:-}" ] || db_version="unknown"

    laravel_version=$(framework_version laravel laravel/framework)
    symfony_version=$(framework_version symfony symfony/framework-bundle)

    id_nativa=$(image_id_for nativa)
    id_laravel=$(image_id_for laravel)
    id_symfony=$(image_id_for symfony)
    digest_nativa=$(image_digest_for "$id_nativa")
    digest_laravel=$(image_digest_for "$id_laravel")
    digest_symfony=$(image_digest_for "$id_symfony")

    routes_csv=$(IFS=,; printf '%s' "${r_paths[*]}")
    load_version=$(compose exec -T loadgen oha --version 2>&1 | head -n1 | tr -d '\r\n') || load_version="unknown"
    [ -n "$load_version" ] || load_version="unknown"

    limit_workers="php_workers=${PHP_WORKERS} nginx_workers=${NGINX_WORKERS} apache_workers=${APACHE_WORKERS}"

    {
        echo "date_utc=${date_utc}"
        echo "commit=${commit}"
        echo "dirty=${dirty_value}"
        echo "smoke=${IS_SMOKE}"
        echo "engine=${engine_label}"
        echo "server=${CURRENT_SERVER}"
        echo "page_cache=${CURRENT_PAGE_CACHE}"
        if [ "$CURRENT_PAGE_CACHE_PASS" = true ]; then
            echo "page_cache_ttl=${PAGE_CACHE_TTL}"
        else
            echo "page_cache_ttl=none"
        fi
        echo "url_template=http://<side>:8080"
        echo "php_image=${PHP_IMAGE}"
        echo "nginx_image=${NGINX_IMAGE}"
        echo "apache_image=${APACHE_IMAGE}"
        echo "mariadb_image=${MARIADB_IMAGE}"
        echo "postgres_image=${POSTGRES_IMAGE}"
        echo "composer_image=${COMPOSER_IMAGE}"
        echo "oha_image=${OHA_IMAGE}"
        echo "oha_version=${OHA_VERSION}"
        echo "image_tag_nativa=${COMPOSE_PROJECT_NAME}-nativa"
        echo "image_id_nativa=${id_nativa:-unknown}"
        echo "image_digest_nativa=${digest_nativa}"
        echo "image_tag_laravel=${COMPOSE_PROJECT_NAME}-laravel"
        echo "image_id_laravel=${id_laravel:-unknown}"
        echo "image_digest_laravel=${digest_laravel}"
        echo "image_tag_symfony=${COMPOSE_PROJECT_NAME}-symfony"
        echo "image_id_symfony=${id_symfony:-unknown}"
        echo "image_digest_symfony=${digest_symfony}"
        echo "php_version=${php_version}"
        echo "php_extensions=${php_extensions}"
        echo "php_required_extensions=curl,json,mbstring,pdo,pdo_sqlite,sqlite3,pdo_mysql,pdo_pgsql"
        echo "web_server=${CURRENT_SERVER}"
        echo "web_server_version=${webserver_version}"
        echo "database_engine=${engine_label}"
        echo "database_version=${db_version:-unknown}"
        echo "framework_laravel_pin=${LARAVEL_VERSION}"
        echo "framework_laravel_version=${laravel_version}"
        echo "framework_symfony_pin=${SYMFONY_VERSION}"
        echo "framework_symfony_version=${symfony_version}"
        echo "framework_nativa_version=artifact@${commit}"
        echo "app_cpus=${APP_CPUS}"
        echo "app_memory=${APP_MEMORY}"
        echo "db_memory=${DB_MEMORY}"
        echo "loadgen_cpus=${LOADGEN_CPUS}"
        echo "loadgen_memory=${LOADGEN_MEMORY}"
        echo "php_workers=${PHP_WORKERS}"
        echo "nginx_workers=${NGINX_WORKERS}"
        echo "apache_workers=${APACHE_WORKERS}"
        echo "host_cpu_count=${host_cpus}"
        echo "php_flags=xdebug off, opcache on, opcache.validate_timestamps=0, memory_limit=256M"
        echo "worker_counts=${limit_workers}"
        echo "load_tool=${load_version}"
        echo "warmup_s=${WARMUP}"
        echo "runs=${RUNS}"
        echo "duration_s=${DURATION}"
        echo "concurrency=${CONCURRENCY}"
        if [ -n "$RATE" ]; then
            echo "load_mode=fixed-rate"
        else
            echo "load_mode=saturation"
        fi
        echo "rate=${RATE:-none}"
        echo "order=${ORDER}"
        echo "routes=${routes_csv}"
        echo "db_seed=bench_item(id=1,value=one row),bench_page_item(item-01..item-20)"
    } > "$PASS_ROOT/environment.txt"
}

run_pass() {
    local engine="$1" server="$2" page_cache="$3"

    if [ "$page_cache" = true ]; then
        PASS_ROOT="$LAB_ROOT/docker/page-cache/$server"
    else
        PASS_ROOT="$LAB_ROOT/docker/$engine/$server"
    fi
    mkdir -p "$PASS_ROOT/results" "$PASS_ROOT/preflight" "$PASS_ROOT/cookies"
    rm -rf "$PASS_ROOT/results" "$PASS_ROOT/preflight" "$PASS_ROOT/cookies"
    mkdir -p "$PASS_ROOT/results" "$PASS_ROOT/preflight" "$PASS_ROOT/cookies"
    rm -f "$WORK"/preflight.* "$WORK"/state-*.txt "$WORK"/db-*.txt "$WORK"/session-*.jar

    echo "==> pass engine=$engine server=$server page_cache=$page_cache"
    stage_context "$page_cache"

    if [ "$SKIP_BUILD" = false ]; then
        echo "==> build images"
        compose build nativa laravel symfony loadgen > "$PASS_ROOT/build.log" 2>&1
    fi

    echo "==> start stack"
    compose up -d --remove-orphans > "$PASS_ROOT/start.log" 2>&1
    STACK_ACTIVE=true

    wait_ready
    assert_php_all
    load_routes
    preflight_all

    printf 'side\troute\tround\trps\tp50_ms\tp95_ms\tp99_ms\tsuccess_rate\n' > "$PASS_ROOT/runs.tsv"
    warmup_all

    start_memory_sampler
    measure_rounds
    stop_memory_sampler

    collect_memory
    collect_sizes
    write_summary
    write_environment

    echo "==> stop stack"
    compose down --remove-orphans -v >/dev/null 2>&1 || true
    STACK_ACTIVE=false
}

run_pass_recorded() {
    local engine="$1" server="$2" page_cache="$3"
    set_pass_env "$engine" "$server" "$page_cache"

    if [ "$page_cache" = true ]; then
        PASS_ROOT="$LAB_ROOT/docker/page-cache/$server"
        CURRENT_RECORD_ENGINE="page-cache"
    else
        PASS_ROOT="$LAB_ROOT/docker/$engine/$server"
        CURRENT_RECORD_ENGINE="$engine"
    fi
    CURRENT_RECORD_SERVER="$server"
    CURRENT_RECORD_PAGE_CACHE="$page_cache"
    CURRENT_RECORD_PATH="$PASS_ROOT"
    CURRENT_RECORD_DONE=false
    mkdir -p "$PASS_ROOT"

    run_pass "$engine" "$server" "$page_cache"

    CURRENT_RECORD_DONE=true
    printf 'engine\tserver\tpage_cache\tstatus\tpath\n%s\t%s\t%s\tok\t%s\n' \
        "$CURRENT_RECORD_ENGINE" "$CURRENT_RECORD_SERVER" "$CURRENT_RECORD_PAGE_CACHE" "$CURRENT_RECORD_PATH" > "$PASS_ROOT/manifest.tsv"
    printf '%s\t%s\t%s\tok\t%s\n' \
        "$CURRENT_RECORD_ENGINE" "$CURRENT_RECORD_SERVER" "$CURRENT_RECORD_PAGE_CACHE" "$CURRENT_RECORD_PATH" >> "$GLOBAL_MANIFEST"
}

mkdir -p "$LAB_ROOT/docker"
printf 'engine\tserver\tpage_cache\tstatus\tpath\n' > "$GLOBAL_MANIFEST"

engines=()
servers=()
if [ "$PAGE_CACHE" = true ]; then
    case "$SERVER_ARG" in
        all) servers=(nginx apache) ;;
        *) servers=("$SERVER_ARG") ;;
    esac
    for server in "${servers[@]}"; do
        run_pass_recorded sqlite "$server" true
    done
else
    case "$ENGINE_ARG" in
        all) engines=(sqlite mariadb pgsql) ;;
        *) engines=("$ENGINE_ARG") ;;
    esac
    case "$SERVER_ARG" in
        all) servers=(nginx apache) ;;
        *) servers=("$SERVER_ARG") ;;
    esac
    for engine in "${engines[@]}"; do
        for server in "${servers[@]}"; do
            run_pass_recorded "$engine" "$server" false
        done
    done
fi
