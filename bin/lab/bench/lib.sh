#!/usr/bin/env bash
# Pure statistics helpers shared by the host and Docker benchmark labs.
#
# Every function reads a runs.tsv whose first four columns are side, route,
# round, rps and whose latency columns are 5 (p50), 6 (p95) and 7 (p99).

column_median() {
    local file="$1" side="$2" route="$3" col="$4"
    awk -F'\t' -v s="$side" -v r="$route" -v c="$col" '$1 == s && $2 == r { print $c }' "$file" \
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
    local file="$1" side="$2" route="$3"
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
        }' "$file"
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
