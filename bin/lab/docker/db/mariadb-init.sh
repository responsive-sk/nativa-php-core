#!/bin/bash
set -euo pipefail

user="${BENCH_DB_USER:-bench}"
pass="${BENCH_DB_PASSWORD:?BENCH_DB_PASSWORD is required}"
root="${MARIADB_ROOT_PASSWORD:?MARIADB_ROOT_PASSWORD is required}"

for db in bench_nativa bench_laravel bench_symfony; do
    mariadb --protocol=socket -uroot -p"${root}" -e \
        "CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${db}\`.* TO '${user}'@'%' IDENTIFIED BY '${pass}'; FLUSH PRIVILEGES;"
done
