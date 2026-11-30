#!/usr/bin/env bash
# =============================================================================
# lekalo-cli.sh — the pinned Lekalo CLI, resolved from toolchain.json.
# =============================================================================
# The gates run the version the registry names, not whatever `lekalo` happens to
# be on PATH. The two binaries disagree about the lock digest and about whether
# a gitignored tree belongs to the project, so one checkout answered `lock.stale`
# on 0.6.5 and `ok` on 1.2.0. The version, target and sha256 are read from
# `toolchain.json` here; the only other file that spells them is the CI install
# step, and the registry's needles assert that copy.
#
# The release is cached under `storage/cache/lekalo/<version>-<target>/`, so the
# second run is offline. `make ... LEKALO=<path>` still wins, because the
# Makefile only uses this resolver as the default.
#
# Usage: bin/build/lekalo-cli.sh   (prints the binary path on stdout)
# =============================================================================

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

PHP="${PHP:-php}"

mapfile -t PIN < <("$PHP" -r '
    $tools = json_decode((string) file_get_contents("toolchain.json"), true)["tools"];

    foreach ($tools as $tool) {
        if ("lekalo" === $tool["name"]) {
            echo $tool["version"], PHP_EOL,
                $tool["target"], PHP_EOL,
                $tool["sha256"], PHP_EOL;
            exit(0);
        }
    }

    exit(1);
')

VERSION="${PIN[0]:-}"
TARGET="${PIN[1]:-}"
SHA256="${PIN[2]:-}"

if [ -z "$VERSION" ] || [ -z "$TARGET" ] || [ -z "$SHA256" ]; then
    echo "lekalo-cli: toolchain.json names no complete lekalo pin" >&2
    exit 1
fi

CACHE="$ROOT/storage/cache/lekalo/$VERSION-$TARGET"
BIN="$CACHE/lekalo"

if [ -x "$BIN" ]; then
    printf '%s\n' "$BIN"
    exit 0
fi

case "$(uname -s):$(uname -m)" in
    Linux:x86_64|Linux:amd64) ;;
    *)
        echo "lekalo-cli: the pin is $VERSION for $TARGET; pass LEKALO=<path> on this platform" >&2
        exit 1
        ;;
esac

ARCHIVE="lekalo-$VERSION-$TARGET.tar.gz"
URL="https://github.com/ichinya/lekalo/releases/download/$VERSION/$ARCHIVE"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

echo "lekalo-cli: fetching $VERSION ($TARGET)" >&2

if ! curl -fsSL -o "$TMP/$ARCHIVE" "$URL"; then
    echo "lekalo-cli: could not download $URL" >&2
    exit 1
fi

if ! printf '%s  %s\n' "$SHA256" "$TMP/$ARCHIVE" | sha256sum -c - >/dev/null; then
    echo "lekalo-cli: $ARCHIVE does not match the pinned sha256" >&2
    exit 1
fi

tar xzf "$TMP/$ARCHIVE" -C "$TMP"
mkdir -p "$CACHE"
install -m 0755 "$TMP/lekalo-$VERSION-$TARGET/lekalo" "$BIN"

printf '%s\n' "$BIN"
