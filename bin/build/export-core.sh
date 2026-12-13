#!/bin/bash
#
# =============================================================================
# export-core.sh — assemble a published tree from a commit of this one.
# =============================================================================
# `responsive-sk/nativa-core` and `responsive-sk/nativa-resp` are GENERATED.
# This script is the generator, and this tree is the source of truth: a change
# to an export is made here, committed, and exported again.
#
# The PROFILE owns every fact that differs between the two trees: the
# repository, the module set, the content, the database seed, the deploy
# identity and the marker.
# The file is read from the archive, not from the working tree, for the same
# reason the bytes are: an uncommitted edit to a profile must be invisible here.
#
# The bytes come from `git archive HEAD`, never from the working tree. That is
# the same rule `dist-check.sh` keeps for the deployment artifact: a tree
# assembled from one developer's checkout cannot be reproduced by anyone else,
# and an uncommitted edit would leak into a published repository.
#
# What the export drops is `bin/export/<slug>/prune.txt` — one path and one
# reason per line. What replaces a dropped file is
# `bin/export/<slug>/<same name>`: Makefile, phpunit.xml, .gitignore, README.md,
# AGENTS.md, the CI workflow and the composer identity. `config/deploy.php` is
# generated from the profile's `deploy` object, so the theme name is not spelled
# in a second PHP literal.
#
# Before it reports success it asserts:
#   - every prune entry removed something (a moved path is a red run);
#   - a database seed carries a portable manifest and files whose hashes match;
#   - every named module exists in the catalogue, and every catalogue entry the
#     profile does not name is gone;
#   - the installed slices match the pruned catalogue;
#   - the exported composer.json keeps the source `require` block, and the
#     lockfile's content-hash is recomputed for the new name;
#   - every profile target exists in the source Makefile;
#   - every `bin/...` path an exported recipe names exists in the export;
#   - every `make` call in the exported workflow is an exported target;
#   - every phpunit exclusion names a real test file, and that file is not
#     shipped at all;
#   - no exported surface names a pruned path.
#
# Usage:
#   bin/build/export-core.sh                          # → the profile's default
#   bin/build/export-core.sh --profile <dir>          # default bin/export/core
#   bin/build/export-core.sh --to <dir>               # → <dir> (must be empty)
#   bin/build/export-core.sh --check                  # → temp dir, then lint + suite
#   bin/build/export-core.sh --ref <commit>           # export a commit (default HEAD)
#   bin/build/export-core.sh --force                  # replace a non-empty --to dir
#                                                     # (a checkout keeps its .git)
#
# `--profile-overlay <file>` merges the five keys the installer owns
# (install_modules, modules, themes, deploy, migrate_before_tests) over the profile
# read from the commit. It is the only way a choice made outside the commit
# reaches an export; the base profile and every other staged file still come
# from the archive.
# =============================================================================

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
PROFILE="bin/export/core"
TARGET=""
REF="HEAD"
CHECK=false
FORCE=false
OVERLAY=""
OVERLAY_BASE=""
CLEANUP=""
GIT_DIR_BACKUP=""
STAGE=""
RUNTIME_BACKUP=""
RUNTIME_PATHS="storage/data storage/logs storage/cache storage/sessions storage/uploads public/dist"
LABEL="export-core"

usage() {
    awk 'NR>1 && /^set -euo pipefail$/{exit} NR>1{print}' "$0" | sed 's/^# \?//'
}

fail() {
    echo "$LABEL: $1" >&2
    exit "${2:-1}"
}

step() {
    echo "==> $*"
}

# Runtime state and built assets are the operator's, not the export's: the
# database, the logs, the cache, the sessions, the uploads and the built
# bundles survive a replacement. Each kept directory is merged into the one
# the archive writes, so a tracked owner (.gitkeep) and the operator's files
# end up together.
restore_runtime() {
    # An `if`, not `[ -n ] && ...`: see the note in cleanup().
    if [ -z "$RUNTIME_BACKUP" ]; then
        return 0
    fi

    # A kept directory can share a name with one the archive carries: the
    # committed `public/dist/moonshine` is in both. Merge recursively instead
    # of refusing to overwrite a non-empty directory.
    merge_tree() {
        if [ -d "$1" ] && [ -d "$2" ]; then
            (
                shopt -s dotglob nullglob
                for entry in "$1"/*; do
                    merge_tree "$entry" "$2/$(basename "$entry")"
                done
            )
            rmdir "$1" 2>/dev/null || true
        else
            mv "$1" "$2"
        fi
    }

    for path in $RUNTIME_PATHS; do
        if [ ! -d "$RUNTIME_BACKUP/$path" ]; then
            continue
        fi
        mkdir -p "$TARGET/$path"
        merge_tree "$RUNTIME_BACKUP/$path" "$TARGET/$path"
    done

    # The shared `storage` parent of the kept paths stays behind: this is our
    # own temporary tree, so it goes whole.
    rm -rf "$RUNTIME_BACKUP"
    RUNTIME_BACKUP=""
}

cleanup() {
    # An `if`, not `[ -n ] && rm`: a trap that ends on a false test returns 1,
    # and bash makes the EXIT trap's status the script's status.
    # A failure can land after the tree was deleted and before it was made
    # again: the target has to exist before a kept path can go back into it.
    if [ -n "$TARGET" ] && { [ -n "$GIT_DIR_BACKUP" ] || [ -n "$RUNTIME_BACKUP" ]; }; then
        mkdir -p "$TARGET"
    fi
    if [ -n "$GIT_DIR_BACKUP" ] && [ -d "$GIT_DIR_BACKUP/git" ]; then
        if [ ! -e "$TARGET/.git" ]; then
            mv "$GIT_DIR_BACKUP/git" "$TARGET/.git"
        fi
        rmdir "$GIT_DIR_BACKUP" 2>/dev/null || true
    fi
    if [ -n "$RUNTIME_BACKUP" ]; then
        restore_runtime
    fi
    if [ -n "$CLEANUP" ]; then
        rm -rf "$CLEANUP"
    fi
    if [ -n "$STAGE" ]; then
        rm -rf "$STAGE"
    fi
    if [ -n "$OVERLAY_BASE" ]; then
        rm -f "$OVERLAY_BASE"
    fi
}
trap cleanup EXIT

while [ $# -gt 0 ]; do
    case "$1" in
        --profile) PROFILE="${2:-}"; [ -n "$PROFILE" ] || fail "--profile needs a directory"; shift ;;
        --profile=*) PROFILE="${1#*=}" ;;
        --to) TARGET="${2:-}"; [ -n "$TARGET" ] || fail "--to needs a directory"; shift ;;
        --ref) REF="${2:-}"; [ -n "$REF" ] || fail "--ref needs a commit"; shift ;;
        --profile-overlay) OVERLAY="${2:-}"; [ -n "$OVERLAY" ] || fail "--profile-overlay needs a file"; shift ;;
        --profile-overlay=*) OVERLAY="${1#*=}" ;;
        --check) CHECK=true ;;
        --force) FORCE=true ;;
        --help|-h) usage; exit 0 ;;
        *) fail "unknown argument: $1 (see --help)" ;;
    esac
    shift
done

PROFILE="${PROFILE%/}"

case "$PROFILE" in
    /*|..|../*|*/../*|*/..) fail "--profile must be a repo-relative directory, got: $PROFILE" 2 ;;
    "") fail "--profile needs a directory" 2 ;;
esac

git -C "$ROOT" rev-parse --git-dir >/dev/null 2>&1 || fail "not a git work tree" 1
COMMIT="$(git -C "$ROOT" rev-parse "$REF^{commit}")" || fail "cannot resolve --ref=$REF to a commit" 1
SHORT="$(git -C "$ROOT" rev-parse --short "$COMMIT")"
COMMIT_DATE="$(git -C "$ROOT" show -s --format=%cI "$COMMIT")"

PROFILE_JSON="$(git -C "$ROOT" show "$COMMIT:$PROFILE/profile.json" 2>/dev/null)" \
    || fail "the commit does not carry $PROFILE/profile.json" 1

if [ -n "$OVERLAY" ]; then
    [ -f "$OVERLAY" ] || fail "--profile-overlay names no file: $OVERLAY" 2

    OVERLAY_BASE="$(mktemp "${TMPDIR:-/tmp}/nativa-overlay-base.XXXXXX")"
    printf '%s' "$PROFILE_JSON" > "$OVERLAY_BASE"

    PROFILE_JSON="$(php "$ROOT/bin/ops/export-profile-overlay.php" \
        --base="$OVERLAY_BASE" \
        --overlay="$OVERLAY")" \
        || fail "the profile overlay was refused (problems above)" 1

    rm -f "$OVERLAY_BASE"
    OVERLAY_BASE=""
fi

profile_field() {
    printf '%s' "$PROFILE_JSON" | php -r '
        $profile = json_decode((string) stream_get_contents(STDIN), true);
        $path = explode(".", $argv[1]);

        foreach ($path as $key) {
            if (!is_array($profile) || !array_key_exists($key, $profile)) {
                fwrite(STDERR, "missing profile key: " . $argv[1] . PHP_EOL);
                exit(1);
            }

            $profile = $profile[$key];
        }

        if (is_bool($profile)) {
            echo $profile ? "true" : "false";
        } else {
            echo (string) $profile;
        }
    ' "$1"
}

SLUG="$(profile_field slug)"
SOURCE="$(profile_field source)"
MARKER="$(profile_field marker)"
DEFAULT_TARGET="$(profile_field default_target)"
INSTALL_MODULES="$(profile_field install_modules)"
MIGRATE_BEFORE_TESTS="$(profile_field migrate_before_tests)"
MINIMUM_TESTS="$(profile_field minimum_tests)"

# An installed export prunes the catalogue to its chosen closure, so the suite
# it runs is smaller than the kernel-only one. The profile owns both floors; a
# profile that carries only one keeps it.
if [ "$INSTALL_MODULES" = true ] && printf '%s' "$PROFILE_JSON" | php -r '
    $profile = json_decode((string) stream_get_contents(STDIN), true);
    exit(isset($profile["minimum_tests_installed"]) ? 0 : 1);
'; then
    MINIMUM_TESTS="$(profile_field minimum_tests_installed)"
fi

DEPLOY_THEME="$(profile_field deploy.theme)"

# The themes the profile ships. Absent means every theme the catalogue carries,
# which is the kernel sample's shape; a profile that ships a subset names it,
# and the prune below removes the rest with their bundles and packages.
THEMES="$(printf '%s' "$PROFILE_JSON" | php -r '
    $profile = json_decode((string) stream_get_contents(STDIN), true);
    $themes = $profile["themes"] ?? [];

    if (!is_array($themes) || !array_is_list($themes)) {
        fwrite(STDERR, "export-core: themes must be a list of theme names\n");
        exit(1);
    }

    foreach ($themes as $theme) {
        if (!is_string($theme) || 1 !== preg_match("/^[a-z][a-z0-9]*$/", $theme)) {
            fwrite(STDERR, "export-core: a themes entry must be a lowercase theme name\n");
            exit(1);
        }
    }

    echo implode(",", $themes);
')"

LABEL="export-$SLUG"

case "$SLUG" in
    [a-z]*) ;;
    *) fail "the profile slug must start with a lowercase letter: $SLUG" 1 ;;
esac

case "$SLUG" in
    *[!a-z0-9-]*) fail "the profile slug may contain only a-z, 0-9 and -: $SLUG" 1 ;;
esac

case "$MARKER" in
    .*.json) ;;
    *) fail "the profile marker must be a dotfile ending in .json: $MARKER" 1 ;;
esac

case "$INSTALL_MODULES" in true|false) ;; *) fail "install_modules must be true or false" 1 ;; esac
case "$MIGRATE_BEFORE_TESTS" in true|false) ;; *) fail "migrate_before_tests must be true or false" 1 ;; esac
case "$MINIMUM_TESTS" in ''|*[!0-9]*) fail "minimum_tests must be a number" 1 ;; esac
[ -n "$DEPLOY_THEME" ] || fail "deploy.theme is empty" 1
[ -n "$DEFAULT_TARGET" ] || fail "default_target is empty" 1
[ -n "$SOURCE" ] || fail "source is empty" 1

if [ "$CHECK" = true ]; then
    TARGET="$(mktemp -d "${TMPDIR:-/tmp}/nativa-$SLUG-check.XXXXXX")"
    CLEANUP="$TARGET"
    FORCE=true
elif [ -z "$TARGET" ]; then
    TARGET="$ROOT/$DEFAULT_TARGET"
fi

case "$TARGET" in
    /*) ;;
    *) TARGET="$ROOT/$TARGET" ;;
esac

if [ "$CHECK" != true ] && [ -e "$TARGET" ] && [ -n "$(ls -A "$TARGET" 2>/dev/null)" ]; then
    if [ "$FORCE" != true ]; then
        fail "refusing to write into non-empty $TARGET (pass --force to replace it)" 2
    fi
    # A target that is a checkout keeps its repository: `--force` replaces the
    # tree the export owns, never the history an operator keeps beside it.
    # `.git` is moved, not deleted, so a failure before the export starts still
    # leaves the repository whole.
    if [ -e "$TARGET/.git" ]; then
        GIT_DIR_BACKUP="$(mktemp -d "$(dirname "$TARGET")/.export-git.XXXXXX")"
        mv "$TARGET/.git" "$GIT_DIR_BACKUP/git"
    fi
    RUNTIME_BACKUP="$(mktemp -d "$(dirname "$TARGET")/.export-runtime.XXXXXX")"
    for path in $RUNTIME_PATHS; do
        if [ -e "$TARGET/$path" ]; then
            mkdir -p "$RUNTIME_BACKUP/$(dirname "$path")"
            mv "$TARGET/$path" "$RUNTIME_BACKUP/$path"
        fi
    done
    rm -rf "$TARGET"
fi

mkdir -p "$TARGET"

if [ -n "$GIT_DIR_BACKUP" ]; then
    mv "$GIT_DIR_BACKUP/git" "$TARGET/.git"
    rmdir "$GIT_DIR_BACKUP"
    GIT_DIR_BACKUP=""
fi

step "Exporting $REF ($SHORT) with profile $SLUG into $TARGET"
git -C "$ROOT" archive --format=tar "$COMMIT" | tar -x -C "$TARGET"

# After the extraction: the archive's placeholders and the operator's files
# share one directory, and no tracked file overwrites a kept one.
restore_runtime

[ -d "$TARGET/$PROFILE" ] || fail "the exported archive carries no $PROFILE" 1
[ -f "$TARGET/$PROFILE/profile.json" ] || fail "the exported archive carries no $PROFILE/profile.json" 1

# The profile is read from the archive, not from the working tree: an
# uncommitted edit to it must be invisible here, like every other source file.
STAGE="$(mktemp -d "${TMPDIR:-/tmp}/nativa-$SLUG-profile.XXXXXX")"
cp -a "$TARGET/$PROFILE/." "$STAGE/"
printf '%s\n' "$PROFILE_JSON" > "$STAGE/profile.json"
cp "$TARGET/toolchain.json" "$STAGE/toolchain.source.json"
cp "$TARGET/composer.json" "$STAGE/composer.source.json"
cp "$TARGET/phpunit.xml" "$STAGE/phpunit.source.xml"

for file in profile.json prune.txt phpunit.exclude composer.identity.json Makefile .gitignore README.md AGENTS.md .github/workflows/ci.yml; do
    [ -f "$STAGE/$file" ] || fail "the profile is missing $file" 1
done

# A client that is not the source site starts empty: the seed replaces the
# source content before the source tree is pruned. It is optional, and a
# profile without it keeps the content the source carries.
CONTENT_SEED="$(printf '%s' "$PROFILE_JSON" | php -r '
    $profile = json_decode((string) stream_get_contents(STDIN), true);
    echo (string) ($profile["content_seed"] ?? "");
')"

DATABASE_SEED="$(printf '%s' "$PROFILE_JSON" | php -r '
    $profile = json_decode((string) stream_get_contents(STDIN), true);
    $seed = $profile["database_seed"] ?? "";
    echo is_string($seed) ? $seed : "";
')"

if [ -n "$CONTENT_SEED" ]; then
    case "$CONTENT_SEED" in
        /*|..|../*|*/../*|*/..) fail "content_seed must be a repo-relative directory, got: $CONTENT_SEED" 1 ;;
    esac

    [ -d "$TARGET/$CONTENT_SEED" ] || fail "content_seed names no directory: $CONTENT_SEED" 1

    for path in pages blog blog-images; do
        [ -d "$TARGET/$CONTENT_SEED/$path" ] || fail "content_seed has no $path directory: $CONTENT_SEED" 1
    done

    mkdir -p "$STAGE/content"
    cp -a "$TARGET/$CONTENT_SEED/." "$STAGE/content/"
fi

if [ -n "$DATABASE_SEED" ]; then
    case "$DATABASE_SEED" in
        /*|..|../*|*/../*|*/..) fail "database_seed must be a repo-relative directory, got: $DATABASE_SEED" 1 ;;
    esac

    [ -d "$TARGET/$DATABASE_SEED" ] || fail "database_seed names no directory: $DATABASE_SEED" 1
    [ -f "$TARGET/$DATABASE_SEED/manifest.json" ] || fail "database_seed has no manifest.json: $DATABASE_SEED" 1

    mkdir -p "$STAGE/database-seed"
    cp -a "$TARGET/$DATABASE_SEED/." "$STAGE/database-seed/"
fi

step "Pruning what belongs to the source tree"
PRUNE_FILE="$STAGE/prune.txt"

if [ "$INSTALL_MODULES" = true ] && [ -f "$STAGE/prune.installed.txt" ]; then
    PRUNE_FILE="$STAGE/prune.installed.txt"
fi

# The verifier checks a short checklist in the profile, not the whole prune
# list. An installed export keeps docs, Frontend, themes and the article
# corpus, so the checklist drops every entry this run did not prune.
php -r '
    $path = $argv[1];
    $profile = json_decode((string) file_get_contents($path), true);
    $pruned = [];

    foreach (file($argv[2], FILE_IGNORE_NEW_LINES) as $line) {
        $entry = trim(explode("#", $line, 2)[0]);

        if ("" !== $entry) {
            $pruned[] = $entry;
        }
    }

    $profile["pruned_paths"] = array_values(array_intersect($profile["pruned_paths"], $pruned));
    file_put_contents(
        $path,
        json_encode($profile, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
    );
' "$STAGE/profile.json" "$PRUNE_FILE"

pruned=0
unmatched=()
while IFS= read -r line || [ -n "$line" ]; do
    path="${line%%#*}"
    path="$(printf '%s' "$path" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')"
    [ -n "$path" ] || continue

    if [ -e "$TARGET/$path" ]; then
        rm -rf "$TARGET/$path"
        pruned=$((pruned + 1))
    else
        unmatched+=("$path")
    fi
done < "$PRUNE_FILE"

if [ "${#unmatched[@]}" -gt 0 ]; then
    echo "--- prune entries that matched nothing ---" >&2
    printf '    %s\n' "${unmatched[@]}" >&2
    fail "a prune entry matched nothing; the path moved and the rule would prune nothing" 1
fi

echo "    $pruned path(s) pruned"

if [ -n "$CONTENT_SEED" ]; then
    step "Replacing the source content with the profile's seed"
    rm -rf "$TARGET/storage/pages" "$TARGET/storage/blog" "$TARGET/storage/blog-images"
    mkdir -p "$TARGET/storage"
    cp -a "$STAGE/content/." "$TARGET/storage/"
fi

if [ -n "$DATABASE_SEED" ]; then
    step "Installing the profile's database seed"
    mkdir -p "$TARGET/config/seed"
    cp -a "$STAGE/database-seed/." "$TARGET/config/seed/"

    php -r '
        $directory = $argv[1];
        $manifest = json_decode((string) file_get_contents($directory . "/manifest.json"), true);

        if (!is_array($manifest) || 1 !== ($manifest["format"] ?? null) || !is_array($manifest["databases"] ?? null)) {
            fwrite(STDERR, "export-core: the database seed manifest is malformed\n");
            exit(1);
        }

        foreach ($manifest["databases"] as $database) {
            $file = $database["file"] ?? null;
            $hash = $database["sha256"] ?? null;

            if (!is_string($file) || basename($file) !== $file || !is_string($hash)) {
                fwrite(STDERR, "export-core: a database seed entry is incomplete\n");
                exit(1);
            }

            $path = $directory . "/" . $file;

            if (!is_file($path) || hash_file("sha256", $path) !== $hash) {
                fwrite(STDERR, "export-core: the database seed file does not match its hash: " . $file . "\n");
                exit(1);
            }
        }
    ' "$TARGET/config/seed"
fi

if [ "$INSTALL_MODULES" = true ]; then
    step "Pruning the catalogue to the profile's module set"
    php -r '
        $root = $argv[1];
        $profile = json_decode((string) file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($profile) || !isset($profile["modules"]) || !is_array($profile["modules"]) || [] === $profile["modules"]) {
            fwrite(STDERR, "export-core: install_modules is true but modules is empty\n");
            exit(1);
        }

        $allowed = array_fill_keys(array_map("strval", $profile["modules"]), true);
        $found = [];

        $remove = static function (string $dir): void {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($items as $item) {
                if ($item->isDir()) {
                    rmdir($item->getPathname());
                } else {
                    unlink($item->getPathname());
                }
            }

            rmdir($dir);
        };

        foreach (glob($root . "/modules/*", GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);

            if ("Themes" === $name) {
                foreach (glob($dir . "/*", GLOB_ONLYDIR) ?: [] as $themeDir) {
                    $theme = basename($themeDir);

                    if (isset($allowed[$theme])) {
                        $found[$theme] = true;
                    } else {
                        $remove($themeDir);
                    }
                }

                continue;
            }

            if (isset($allowed[$name])) {
                $found[$name] = true;
            } else {
                $remove($dir);
            }
        }

        $missing = array_values(array_diff(array_keys($allowed), array_keys($found)));

        if ([] !== $missing) {
            fwrite(STDERR, "export-core: module(s) named by the profile are not in the catalogue: " . implode(", ", $missing) . "\n");
            exit(1);
        }

        printf("    %d module(s) kept\n", count($found));
    ' "$TARGET" "$STAGE/profile.json"
fi

# The profile names the themes it ships; every other theme goes with its
# bundle and its Frontend package, so the three lists cannot drift apart. The
# index is rebuilt right after this, which is what drops the pruned themes
# from the catalogue the export carries.
if [ -n "$THEMES" ]; then
    step "Pruning the themes the profile does not ship"
    php "$ROOT/bin/ops/export-themes.php" \
        --root="$TARGET" \
        --themes="$THEMES" \
        --active="$DEPLOY_THEME" \
        || fail "the profile's theme selection was refused" 1
fi

# The source index names every module in the source catalogue; the export has a
# smaller one. Regenerate it AFTER the module prune and BEFORE the install, so
# the catalogue and its generated index describe the same tree.
step "Rebuilding the module catalogue index"
( cd "$TARGET" && php bin/build/module-catalogue.php --write )

if [ "$INSTALL_MODULES" = true ]; then
    step "Installing the profile's slices"
    ( cd "$TARGET" && bash bin/build/install-catalogue.sh )
fi

step "Installing the export profile"
mkdir -p "$TARGET/.github/workflows" "$TARGET/config"

GITIGNORE_FILE="$STAGE/.gitignore"

if [ "$INSTALL_MODULES" = true ] && [ -f "$STAGE/.gitignore.installed" ]; then
    GITIGNORE_FILE="$STAGE/.gitignore.installed"
fi

for file in Makefile README.md AGENTS.md; do
    cp "$STAGE/$file" "$TARGET/$file"
done
cp "$GITIGNORE_FILE" "$TARGET/.gitignore"
cp "$STAGE/.github/workflows/ci.yml" "$TARGET/.github/workflows/ci.yml"

step "Generating config/deploy.php from the profile"
php -r '
    $profile = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    $deploy = $profile["deploy"] ?? null;

    if (!is_array($deploy) || "" === (string) ($deploy["theme"] ?? "")) {
        fwrite(STDERR, "export-core: the profile has no deploy.theme\n");
        exit(1);
    }

    $keys = [
        "theme", "site_name", "site_description", "timezone",
        "admin_email", "mail_transport", "mail_from", "mail_sendmail_path", "mail_api_url",
        "locale",
    ];

    // mail_api_key is a credential, and a profile is committed to the exported
    // repository: the key is set in Mark Settings after the build, never shipped.
    if (array_key_exists("mail_api_key", $deploy)) {
        fwrite(STDERR, "export-core: mail_api_key is a credential and is not a deploy key; set it in Mark Settings after the build\n");
        exit(1);
    }

    $unknown = array_diff(array_keys($deploy), $keys);

    if ([] !== $unknown) {
        fwrite(STDERR, "export-core: unknown deploy key(s): " . implode(", ", $unknown) . "\n");
        exit(1);
    }

    $lines = [];

    foreach ($keys as $key) {
        if (array_key_exists($key, $deploy)) {
            $lines[] = "    " . var_export($key, true) . " => " . var_export((string) $deploy[$key], true) . ",";
        }
    }

    $body = "<?php\n\n"
        . "declare(strict_types = 1);\n\n"
        . "/**\n"
        . " * Deployment profile for the export, generated from " . $argv[3] . "/profile.json.\n"
        . " *\n"
        . " * The theme is the identity the artifact boots with. The other keys are\n"
        . " * written only when the profile names them, so a starter tree does not\n"
        . " * silently rebrand a site an operator has not configured.\n"
        . " *\n"
        . " * @return array<string, string>\n"
        . " */\n"
        . "return [\n"
        . implode("\n", $lines) . "\n"
        . "];\n";

    file_put_contents($argv[2], $body);
' "$STAGE/profile.json" "$TARGET/config/deploy.php" "$PROFILE"

step "Rewriting the composer identity and its lock hash"
php -r '
    $target = $argv[1];
    $stage = $argv[2];

    $composer = json_decode((string) file_get_contents($target . "/composer.json"), true);
    $source = json_decode((string) file_get_contents($stage . "/composer.source.json"), true);
    $identity = json_decode((string) file_get_contents($stage . "/composer.identity.json"), true);

    if (!is_array($composer) || !is_array($source) || !is_array($identity)) {
        fwrite(STDERR, "export-core: composer.json, its source copy or the identity is not an object\n");
        exit(1);
    }

    $composer["name"] = $identity["name"];
    $composer["description"] = $identity["description"];
    $composer["keywords"] = $identity["keywords"];

    if (($composer["require"] ?? null) !== ($source["require"] ?? null)) {
        fwrite(STDERR, "export-core: the exported composer.json changed the require block\n");
        exit(1);
    }

    // Composer::Locker::getContentHash(), reproduced so the export can rename
    // itself without a network round trip. `name` is part of the hash, so a
    // rename that skipped this would ship a lockfile composer calls stale.
    $keys = ["name", "version", "require", "require-dev", "conflict", "replace", "provide", "minimum-stability", "prefer-stable", "repositories", "extra"];
    $relevant = [];

    foreach ($keys as $key) {
        if (array_key_exists($key, $composer)) {
            $relevant[$key] = $composer[$key];
        }
    }

    if (isset($composer["config"]["platform"])) {
        $relevant["config"]["platform"] = $composer["config"]["platform"];
    }

    ksort($relevant);

    // Options 0, not the pretty flags: this is exactly
    // JsonFile::encode($relevantContent, 0), which is what Composer hashes.
    $hash = md5((string) json_encode($relevant, 0));

    file_put_contents(
        $target . "/composer.json",
        json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
    );

    $lock = json_decode((string) file_get_contents($target . "/composer.lock"), true);

    if (!is_array($lock)) {
        fwrite(STDERR, "export-core: composer.lock is not an object\n");
        exit(1);
    }

    $lock["content-hash"] = $hash;

    file_put_contents(
        $target . "/composer.lock",
        json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
    );
' "$TARGET" "$STAGE"

step "Removing the tests whose subject the export does not carry"
php -r '
    $target = $argv[1];
    $stage = $argv[2];

    $lines = file($stage . "/phpunit.exclude", FILE_IGNORE_NEW_LINES) ?: [];
    $dropped = 0;

    foreach ($lines as $line) {
        $path = trim(explode("#", $line, 2)[0]);

        if ("" === $path) {
            continue;
        }

        if (!is_file($target . "/" . $path)) {
            fwrite(STDERR, "export-core: exclusion names a missing file: " . $path . "\n");
            exit(1);
        }

        if (!str_ends_with($path, "Test.php")) {
            fwrite(STDERR, "export-core: exclusion is not a *Test.php file: " . $path . "\n");
            exit(1);
        }

        if (!unlink($target . "/" . $path)) {
            fwrite(STDERR, "export-core: could not remove the excluded test: " . $path . "\n");
            exit(1);
        }

        // A module test lives on both sides once the slice is installed. Remove
        // the installed copy too, or module:show reports the export as drifted
        // even though the test it names is no longer in the catalogue.
        if (str_starts_with($path, "modules/")) {
            $installed = "src/Modules/" . substr($path, strlen("modules/"));

            if (is_file($target . "/" . $installed) && !unlink($target . "/" . $installed)) {
                fwrite(STDERR, "export-core: could not remove the installed excluded test: " . $installed . "\n");
                exit(1);
            }
        }

        $dropped++;
    }

    if ($dropped < 10) {
        fwrite(STDERR, "export-core: fewer than ten exclusions, the file probably moved\n");
        exit(1);
    }
' "$TARGET" "$STAGE"

if [ "$INSTALL_MODULES" = true ]; then
    step "Checking that catalogue and installed slice are identical after the test removal"
    drift="$(cd "$TARGET" && php bin/nativa module:show)"
    printf '%s\n' "$drift"

    if printf '%s\n' "$drift" | grep -Eq ' (drifted|not-installed) '; then
        fail "a module is drifted or not installed; the export would ship a slice that is not its catalogue" 1
    fi
fi

step "Installing the exported PHPUnit configuration"
cp "$STAGE/phpunit.source.xml" "$TARGET/phpunit.xml"

step "Generating the exported toolchain registry"
php "$ROOT/bin/ops/export-core-registry.php" \
    --root="$TARGET" \
    --registry="$STAGE/toolchain.source.json" \
    --makefile="$TARGET/Makefile" \
    --out="$TARGET/toolchain.json"

step "Writing the export marker"
EXPORTED_AT="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
php -r '
    $marker = [
        "format" => 1,
        "source" => $argv[2],
        "commit" => $argv[3],
        "commit_date" => $argv[4],
        "exported_at" => $argv[5],
        "profile" => $argv[6],
    ];

    if ("1" === $argv[7]) {
        $marker["overlay"] = true;
    }

    file_put_contents(
        $argv[1],
        json_encode($marker, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
    );
' "$TARGET/$MARKER" "$SOURCE" "$COMMIT" "$COMMIT_DATE" "$EXPORTED_AT" "$SLUG" "$([ -n "$OVERLAY" ] && echo 1 || echo 0)"

step "Verifying the exported shape"
php "$ROOT/bin/ops/export-core-verify.php" \
    --root="$TARGET" \
    --source-makefile="$ROOT/Makefile" \
    --profile="$STAGE" \
    || fail "the exported shape is wrong (problems above)" 1

if [ "$CHECK" != true ]; then
    step "OK — $TARGET"
    echo "    profile: $SLUG"
    echo "    commit:  $SHORT"
    echo "    files:   $(find "$TARGET" -type f -not -path '*/.git/*' | wc -l | tr -d ' ')"
    echo "    mark:    $MARKER"
    exit 0
fi

# Counted here, before the suite: the run leaves a result cache, an error log and
# a session behind, and a summary that names the tree after the run would report
# three files the export does not carry.
exported_files="$(find "$TARGET" -type f -not -path '*/.git/*' | wc -l | tr -d ' ')"

step "Linting every exported PHP file"
find "$TARGET" -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -l >/dev/null

step "Validating the exported composer manifest"
( cd "$TARGET" && composer validate --no-check-publish --no-interaction ) || fail "composer validate refused the exported manifest" 1

[ -d "$ROOT/vendor" ] || fail "this tree has no vendor/; run composer install before --check" 1

step "Copying this tree's vendor/ into the export (dev tooling only)"
# A symlink would not work: PHP resolves __FILE__ through it, so Composer's
# $baseDir would point back at THIS tree and the exported suite would load the
# source classes. Copying keeps the autoloader inside the export.
cp -a "$ROOT/vendor/." "$TARGET/vendor/"

if [ "$MIGRATE_BEFORE_TESTS" = true ]; then
    step "Migrating the exported site"
    ( cd "$TARGET" && php bin/nativa migrate ) || fail "the exported site did not migrate" 1

    # `migrate` seeds the kernel defaults. The profile names the identity the
    # site starts as, and `settings:profile` is how the build applies it; the
    # check must use the same identity or its suite reads a different site.
    step "Applying the exported deploy profile"
    ( cd "$TARGET" && php bin/nativa settings:profile ) || fail "the exported deploy profile was refused" 1
fi

step "Running the exported PHPUnit suite"
tests_before="$(cd "$TARGET" && php vendor/bin/phpunit --list-tests 2>/dev/null | grep -c '^ - ' || true)"

# A floor, not a target. It catches an exclusion list that swallowed the tree;
# the minimal export is a kernel plus one theme and one module, so its honest
# count is far below the catalogue tree's ~1 500 and the floor moved with it.
if [ "${tests_before:-0}" -lt "$MINIMUM_TESTS" ]; then
    fail "the exported suite discovered only $tests_before tests; the exclusion list probably hides the tree" 1
fi

if ! ( cd "$TARGET" && php vendor/bin/phpunit --no-progress ); then
    fail "the exported suite is red; fix the export rather than the exclusion list" 1
fi

step "Checking that every excluded test is absent from the run"
listed_tests="$(cd "$TARGET" && php vendor/bin/phpunit --list-tests 2>/dev/null)"

while IFS= read -r line || [ -n "$line" ]; do
    path="$(printf '%s' "${line%%#*}" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')"
    [ -n "$path" ] || continue
    class="$(basename "$path" .php)"
    count="$(printf '%s' "$listed_tests" | grep -c "${class}::" || true)"

    if [ "${count:-0}" -ne 0 ]; then
        fail "$path is in phpunit.exclude but still runs ($count test(s))" 1
    fi
done < "$STAGE/phpunit.exclude"

step "OK — export is green ($tests_before tests discovered)"
echo "    profile: $SLUG"
echo "    commit:  $SHORT"
echo "    files:   $exported_files"
