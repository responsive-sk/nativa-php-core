#!/bin/bash
set -euo pipefail

user="${POSTGRES_USER:-bench}"

for db in bench_laravel bench_symfony; do
    psql -v ON_ERROR_STOP=1 --username "${user}" --dbname postgres -c "CREATE DATABASE \"${db}\";"
done

for db in bench_nativa bench_laravel bench_symfony; do
    psql -v ON_ERROR_STOP=1 --username "${user}" --dbname "${db}" -c "GRANT ALL ON SCHEMA public TO \"${user}\";"
done
