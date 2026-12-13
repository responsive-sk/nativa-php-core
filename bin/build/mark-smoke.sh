#!/usr/bin/env bash
# mark-smoke.sh — the admin flows over real HTTP, as a GATE.
#
# Why it exists: every guard the security rounds added lives behind an admin
# session — the CSRF origin check, the throttles, the `/mark` access control, the
# bulk-refusal security events — and the suite proves them a class at a time, not
# through a booted server with a real session and a real token. Boot 27 measured
# these flows by hand; this is that measurement made enforceable, so a change
# that 500s the panel or drops a security event fails a job instead of a
# reviewer's memory.
#
# What it walks, in order: the guest surfaces (the root held to the home page
# that owns it, and the retired `/home` front door), the admin account
# surfaces (users, roles, bulk refusal), the panel-nav editor (a declared
# entry, the row that overrides it, and what hiding that row does), the
# content editors (an article and a page, with the FILE as the assertion),
# the presentation editor (a grid section moved between cells, read back from
# the stored row and the published deck, the same deck downloaded as a file
# and uploaded back, then an upload over each of the two limits that answer
# one), the public comment form (honeypot, moderation, publication) and the
# two queues (the outbox drain that delivers the events this run records, and
# the Queue module's worker over a job nobody can route).
#
# It is deliberately NOT a substitute for the suite: it asserts the statuses,
# the rows and the recorded events, and it seeds its own accounts through the
# modules' own repositories because the Users migrator seeds no roles.
#
# Every DB_* points at a temp directory and the server is started and stopped
# here, so the working tree's storage/data/ is never opened (Boot 27's rule).
#
# CONTENT is the one exception, and it is stated rather than hidden: articles
# and pages live under `storage/` with no root override the way the databases
# have one, so the content section writes there — and then fails the run if the
# tree does not come back exactly as it found it (tree_files, compared before
# and after). On a workstation that means a `smoke-*` post exists for the
# duration of the run; in CI the checkout is disposable anyway.
#
# Usage: bin/build/mark-smoke.sh          (needs the catalogue installed)
#        SMOKE_PORT=8399 bin/build/mark-smoke.sh
set -euo pipefail

cd "$(dirname "$0")/../.."

PORT="${SMOKE_PORT:-8399}"
BASE="http://127.0.0.1:${PORT}"
TMP="$(mktemp -d)"
FAILED=0

export APP_ENV=production
# Fixture credentials for accounts this script creates in temp databases and
# deletes again; `security-audit` would otherwise read them as leaks. No real
# account ever holds one — `make mark-smoke` never touches a real database.
export SMOKE_ADMIN_EMAIL='smoke-admin@example.test'
export SMOKE_ADMIN_PASSWORD='Smoke-Admin-2026!' # audit-ok: smoke fixture
export SMOKE_AUTHOR_EMAIL='smoke-author@example.test'
export SMOKE_AUTHOR_PASSWORD='Smoke-Author-2026!' # audit-ok: smoke fixture
export SMOKE_USER_EMAIL='smoke-user@example.test'
export SMOKE_USER_PASSWORD='Smoke-User-2026!' # audit-ok: smoke fixture

for db in users outbox config audit blog comments forms locales media questions queue presentations; do
    export "DB_$(printf '%s' "$db" | tr '[:lower:]' '[:upper:]')=$TMP/$db.db"
done

ok() { printf 'ok    %s\n' "$1"; }
bad() { printf '::error::%s\n' "$1"; FAILED=1; }
# A check the tree cannot make is printed as `skip`, never as a pass: the
# exported tree prunes its catalogue to the set it installs, so a section that
# needs an absent entry has nothing to press there and says so.
skip() { printf 'skip  %s\n' "$1"; }

status() { curl -s -o "$TMP/last.out" -w '%{http_code}' --max-time 15 "$@"; }
# The `Location` a redirect names. `check` compares statuses only, and `/home`
# is a redirect source whose claim is its target: a 301 to `/home/` or to
# `/mark` would pass a status check while the canonical moved.
location_of() { curl -s -o /dev/null -D - --max-time 15 "$@" | awk -F': *' 'tolower($1) == "location" { print $2 }' | tr -d '\r' | tail -1; }
# One pass, and it quits on its own: `sed ... | head -1` dies with SIGPIPE (141)
# once the page carries more than a pipe buffer of tokens — the settings screen
# renders one per row, so the nav table growing broke the gate instead of the
# page. `q` after the print cannot race a reader that is not there.
# shellcheck disable=SC2016 # awk, not shell: the program is awk's own
token() { awk 'match($0, /name="_token" value="[^"]*"/) { sub(/.*name="_token" value="/, ""); sub(/".*$/, ""); print; exit }' "$TMP/last.out"; }
# Read one value back out of a module database (the temp ones above).
# shellcheck disable=SC2016 # PHP, not shell: the single quotes are php -r's own, $argv is PHP's
#
# The shellcheck directive is not a gate being silenced — one quoted PHP program
# is exactly what is wanted here, and the alternative (a variable holding the
# code) is a shell-injection shape for no gain.
dbq() { php -r 'echo (new PDO("sqlite:" . getenv($argv[1])))->query($argv[2])->fetchColumn();' "$1" "$2"; }

# The ONE exception to this script writing nothing to a database directly:
# everything else here is created through the product, because the point of the
# gate is that the product creates it. Retention cannot be reached that way —
# ageing a row by 400 days through the product would take 400 days — so the
# retention section backdates `failed_at` itself. It is the only INSERT in the
# file and it says so, because an unexplained one would be the first thing
# somebody deletes.
# shellcheck disable=SC2016 # the same reason as dbq above: php -r's own quoting
# The PDO call is the whole program: its return value (the affected row count) is
# not fed to PHP's exec(), which would run that integer as a shell command and
# print `sh: line 1: 1: command not found` into the gate's output.
db_exec() { php -r '(new PDO("sqlite:" . getenv($argv[1])))->exec($argv[2]);' "$1" "$2"; }

# One assertion, one report line: `want <label> <expected> <actual>`.
want() {
    if [ "$3" = "$2" ]; then
        ok "$1 → $3"
    else
        bad "$1 expected $2, got $3"
    fi
}

# The same, for a count that must be at least <expected>.
want_at_least() {
    if [ "$3" -ge "$2" ]; then
        ok "$1 → $3"
    else
        bad "$1 expected ≥ $2, got $3"
    fi
}

# Every content file the checkout carries, minus the volatile trees. Content has
# no root override the way the databases do (AppPaths::storage() is the checkout),
# so the content section below WRITES into storage/ and this is how it proves it
# left the tree exactly as it found it — a leftover fails the run instead of
# quietly surviving it.
tree_files() {
    find storage -type f \
        -not -path 'storage/data/*' \
        -not -path 'storage/logs/*' \
        -not -path 'storage/cache/*' \
        -not -path 'storage/sessions/*' \
        | sort
}

# One assertion on the BODY `status` just wrote, for the pages where a 200 is
# not the claim. `APP_ENV=production` sets display_errors=0, so a template
# reading a key the row does not have renders an EMPTY table and still answers
# 200 — the failure mode a status check cannot see, and the reason the module
# list is asserted on a module name rather than on its status alone.
body_has() {
    local label="$1" needle="$2"
    if grep -qF -- "$needle" "$TMP/last.out"; then
        ok "$label"
    else
        bad "$label — '$needle' is not in the page"
    fi
}

# The sidebar BLOCK of the page `status` just wrote, and one assertion on it.
#
# A nav claim has to be about the nav: `/mark/articles` also appears in a
# dashboard widget, so a page-wide grep reports a link the sidebar never
# carried — measured when the hidden-group check "found" Articles in a sidebar
# that no longer had it.
sidebar() { sed -n '/<nav class="layout-sidebar__nav"/,/<\/nav>/p' "$TMP/last.out" > "$TMP/sidebar.html"; }

sidebar_has() {
    local label="$1" needle="$2"
    if grep -qF -- "$needle" "$TMP/sidebar.html"; then
        ok "$label"
    else
        bad "$label — '$needle' is not in the sidebar"
    fi
}

# How many groups the sidebar block is currently drawing.
sidebar_groups() { grep -o 'data-toggle-group=' "$TMP/sidebar.html" | wc -l | tr -d ' '; }

check() {
    local label="$1" path="$2" want="$3"
    shift 3
    local got
    got="$(status "$@" "$BASE$path")"
    if [ "$got" = "$want" ]; then
        ok "$label → $got"
    else
        bad "$label expected $want, got $got"
    fi
}

# Invoked by the trap below; shellcheck cannot see through `trap`.
# shellcheck disable=SC2329
cleanup() {
    if [ -n "${SERVER_PID:-}" ]; then
        kill "$SERVER_PID" 2>/dev/null || true
    fi
    rm -rf "$TMP"
}
trap cleanup EXIT

# ---------------------------------------------------------------------------
# Preconditions — this gate runs against a tree with the catalogue installed
# ---------------------------------------------------------------------------
# The modules every section below needs. Deliberately not "whatever is
# installed": a tree missing one of these would silently skip checks instead of
# failing, and a gate that skips is the thing this job replaced.
# Membership comes from the CLI, not from `src/Modules/$module`: a module may be
# filed under a group (`src/Modules/Themes/<Name>`), and a path check would
# report it missing while the tree is complete.
installed_names=" $(php bin/nativa module:list | sed -n 's/^Installed ([0-9]*): //p' | tr ',' ' ') "
for module in Audit Cardboard Comments ContentLocale Forms Outbox Pages Presentations Queue Scheduler Security Users; do
    case "$installed_names" in
        *" $module "*) ;;
        *)
            echo "::error::$module is not installed — run bin/build/install-catalogue.sh first"
            exit 1
            ;;
    esac
done

# The one module the panel-install section presses: catalogued, not installed.
# `install-catalogue.sh` leaves `Scratch` out for exactly this, so a slice that
# exists after the request was copied by it. The name is discovered rather than
# hard-coded, and an exported tree has none — its catalogue IS the installed
# set — which is a fact about that tree and not a defect of the panel.
catalogued_names=" $(php bin/nativa module:list | sed -n 's/^Catalogued ([0-9]*): //p' | tr ',' ' ') "
ABSENT_MODULE=""
for module in $catalogued_names; do
    case "$installed_names" in
        *" $module "*) ;;
        *) [ -n "$ABSENT_MODULE" ] || ABSENT_MODULE="$module" ;;
    esac
done

# ---------------------------------------------------------------------------
# A temp tree: migrate, then the accounts (the migrator seeds no roles, so the
# operator role and the five permissions are built through the module's own
# repositories — Permissions::all() stays the one owner of that vocabulary)
# ---------------------------------------------------------------------------
php bin/nativa migrate > "$TMP/migrate.log" 2>&1 || { cat "$TMP/migrate.log"; bad "bin/nativa migrate failed"; exit 1; }
grep -q 'Migrated:' "$TMP/migrate.log" || { cat "$TMP/migrate.log"; bad "no migrators ran"; exit 1; }

php <<'PHP'
<?php
require 'src/init.php';

use Modules\Core\Domain\Permissions;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Security\Application\Services\PasswordHasher;
use Modules\Users\Infrastructure\Persistence\Repositories\RoleRepository;
use Modules\Users\Infrastructure\Persistence\Repositories\UserRepository;

$db = DatabaseConnectionManager::instance()->connect('users');
$roles = new RoleRepository($db);
$users = new UserRepository($db);
$hasher = new PasswordHasher();

$roles->createRole('smoke00000000000000000000000001', 'operator', 'Smoke operator');
$roles->createRole('smoke00000000000000000000000002', 'author', 'Smoke author');

// One owner for the vocabulary: the permission names come from the class the
// migrator and the admin UI both read.
foreach (Permissions::all() as $i => $name) {
    $id = sprintf('smokeperm%022d', $i);

    $db->execute(
        'INSERT OR IGNORE INTO permissions (id, name, description, group_name) VALUES (?, ?, ?, ?)',
        [$id, $name, 'Smoke: ' . $name, 'general'],
    );

    // admin: every permission. author: exactly what a content editor holds.
    $db->execute(
        'INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
        ['smoke00000000000000000000000001', $id],
    );

    if (in_array($name, [Permissions::MARK_ACCESS, Permissions::CONTENT], true)) {
        $db->execute(
            'INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
            ['smoke00000000000000000000000002', $id],
        );
    }
}

$admin = $users->insert([
    'id'       => 'smoke00000000000000000000000003',
    'name'     => 'Smoke Admin',
    'email'    => (string) getenv('SMOKE_ADMIN_EMAIL'),
    'password' => $hasher->hash((string) getenv('SMOKE_ADMIN_PASSWORD')),
]);
$users->assignRole($admin->id(), 'smoke00000000000000000000000001');

$author = $users->insert([
    'id'       => 'smoke00000000000000000000000004',
    'name'     => 'Smoke Author',
    'email'    => (string) getenv('SMOKE_AUTHOR_EMAIL'),
    'password' => $hasher->hash((string) getenv('SMOKE_AUTHOR_PASSWORD')),
]);
$users->assignRole($author->id(), 'smoke00000000000000000000000002');

echo "seeded admin + author\n";
PHP

# ---------------------------------------------------------------------------
# The server. opcache off: a long-lived `php -S` serving code that no longer
# exists is measured in Boot 18, and this script must observe what it just
# migrated.
#
# The two body limits are PINNED rather than inherited, because the deck section
# below stands on both of them: an upload one byte over the import's own cap, and
# a body over `post_max_size`. A workstation whose php.ini moved either bound
# would move the assertion with it, and the check would then assert the wrong
# sentence (PHP answers first when `upload_max_filesize` is the smaller one).
# Both pinned values are what a stock PHP ships, and `upload_max_filesize` only
# has to stay above the import cap, which the deck section reads from the action.
# ---------------------------------------------------------------------------
SMOKE_POST_MAX_MB=8
php -d opcache.enable_cli=0 \
    -d "post_max_size=${SMOKE_POST_MAX_MB}M" -d upload_max_filesize=2M \
    -S "127.0.0.1:$PORT" -t public/ > "$TMP/server.log" 2>&1 &
SERVER_PID=$!

ready=0
for _ in $(seq 1 30); do
    if curl -fsS -o /dev/null --max-time 5 "$BASE/" 2>/dev/null; then
        ready=1
        break
    fi
    sleep 1
done

if [ "$ready" -ne 1 ]; then
    cat "$TMP/server.log"
    bad "the server never came up on $BASE"
    exit 1
fi
ok "server up on $BASE (temp DBs in $(basename "$TMP"))"

# ---------------------------------------------------------------------------
# A guest: the public surfaces answer, the admin does not (302 to the login)
# ---------------------------------------------------------------------------
check 'guest GET /' '/' 200

# The root has an OWNER, and a 200 cannot tell which one answered: a tree with
# no homepage surface answers 200 from the theme's fallback too. The Site
# module used to claim `/` and was retired, so Pages owns it now, and this is
# the live half of that handover: a booted server, a real request, and the
# home page's own head as the assertion. The head is read from the file the
# surface reads and escaped by the function that renders it, so the content
# keeps its owner and renaming the page needs nothing here.
# shellcheck disable=SC2016 # PHP, not shell: the single quotes are php -r's own
HOME_HEADLINE="$(php -r '
require "src/init.php";
$mapper = Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices::mapper();
$page = (new Modules\Pages\Application\Services\PageCrudService())->find(
    Modules\Pages\Domain\HomePageSlug::slug(),
    $mapper->defaultLocale(),
);
$meta = $page["meta"] ?? [];
$headline = trim((string) ($meta["seo_title"] ?? "")) ?: trim((string) ($meta["title"] ?? ""));
echo "" === $headline ? "" : Modules\Core\Interfaces\HTTP\FrontendLayout::e($headline);' 2>/dev/null)"

if [ -z "$HOME_HEADLINE" ]; then
    bad 'the home page has no headline to hold the root against'
else
    body_has 'guest GET / renders the Pages home page' "$HOME_HEADLINE"
fi

# `/home` is a redirect source, not a second front door: the status says it
# moved and the target says where, and the root is the only acceptable answer.
check 'guest GET /home' '/home' 301
want 'guest GET /home Location' '/' "$(location_of "$BASE/home")"

# The sitemap has one root, and `/home` is the redirect source above. An entry
# for it would advertise a 301 and split the canonical root in two, so the
# listing is read live: the page catalogue decides what is published, and a
# template-only check would agree with any bug that catalogue has.
check 'guest GET /sitemap.xml' '/sitemap.xml' 200
body_has 'the sitemap lists the site root' "<loc>$BASE/</loc>"

if grep -qE '<loc>[^<]*/home</loc>' "$TMP/last.out"; then
    bad 'the sitemap lists /home, which is a redirect source'
else
    ok 'the sitemap omits /home'
fi
check 'guest GET /docs' '/docs' 200
check 'guest GET /nope' '/nope' 404
check 'guest GET /mark' '/mark' 302
check 'guest GET /mark/users' '/mark/users' 302

# ---------------------------------------------------------------------------
# The admin
# ---------------------------------------------------------------------------
# The token is scraped from the FORM the browser would fill in — status() writes
# the body to last.out, which is what token() reads.
ADMIN_JAR="$TMP/admin.jar"
status -c "$ADMIN_JAR" "$BASE/login" > /dev/null
ADMIN_TOKEN="$(token)"

got="$(status -c "$ADMIN_JAR" -b "$ADMIN_JAR" -X POST "$BASE/login" \
    --data-urlencode "email=$SMOKE_ADMIN_EMAIL" \
    --data-urlencode "password=$SMOKE_ADMIN_PASSWORD" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /login' 302 "$got"

check 'admin GET /mark' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"

# The nav item the RestApi module DECLARES, seen where an operator sees it.
# `/mark/rest` is asserted as a route below (every GET `/mark` page is opened by
# the scan); this is the other half — a route nothing links to is a page only
# its author knows about. The href and not the label: `REST` is also a word a
# page body may carry, and the link is what a browser follows.
if grep -qF 'href="/mark/rest"' "$TMP/last.out"; then
    ok 'the sidebar offers /mark/rest to the operator'
else
    bad 'the sidebar has no /mark/rest link for the operator'
fi

check 'admin GET /mark/users' '/mark/users' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
check 'admin GET /mark/roles' '/mark/roles' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"

# EVERY admin page that renders without a parameter, opened the way a session
# opens it. The list is DERIVED from the route attributes, not spelled here: a
# second copy of a path is the duplication this tree refuses, and the scan is
# the router's own, so a page added tomorrow is opened tomorrow.
#
# The reason is one defect and it is not hypothetical. `/mark/questions`
# rendered a `static fn` that reached for `$this->url()`, which PHP only
# refuses when the line runs: the panel answered 500 to the first browser while
# every static gate and the whole suite were green, because a closure body is
# not a type and a page that renders is not a page a gate opened (Boot 47).
ADMIN_PAGES="$(php -r '
require "src/init.php";
$pages = [];
foreach ((new Modules\Core\Interfaces\HTTP\Router([APP_BASE_PATH . "/src/Modules"]))->toEntries() as $entry) {
    if ("GET" === $entry["method"] && str_starts_with($entry["path"], "/mark") && !str_contains($entry["path"], "{")) {
        $pages[] = $entry["path"];
    }
}
sort($pages);
echo implode(" ", $pages);' 2>/dev/null)"

if [ -z "$ADMIN_PAGES" ]; then
    bad 'the route scan found no admin page to open — the router refused to load'
fi

for page in $ADMIN_PAGES; do
    check "admin GET $page" "$page" 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
done

# ---------------------------------------------------------------------------
# The operator's sidebar, held to the router in BOTH directions
# ---------------------------------------------------------------------------
# One direction: every href the sidebar renders opens for the operator. The
# other: no page the panel serves is missing from it. `$ADMIN_PAGES` above is
# the authority for "serves" — the same scan that just opened each one — so a
# module that ships a page and forgets its `#[AsCardboardNavItem]` fails here
# instead of shipping a page only its author knows about. Measured before this
# check: seven top-level pages had no link at all.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark" > /dev/null
operator_nav="$(sed -n '/<nav class="layout-sidebar__nav"/,/<\/nav>/p' "$TMP/last.out" \
    | grep -o 'href="/mark[^"]*"' | sed 's/^href="//; s/"$//' | sort -u)"
if [ -z "$operator_nav" ]; then
    bad 'the operator sidebar rendered no /mark links to check'
fi
asked=0
while IFS= read -r href; do
    [ -n "$href" ] || continue
    asked=$((asked + 1))
    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE$href")"
    want "operator sidebar link $href" 200 "$got"
done <<< "$operator_nav"
ok "operator sidebar links held to the router → $asked"

# Top-level pages only: a sub-page such as `/mark/settings/modules` is reached
# from its parent's screen, not from the menu, and demanding an entry for it
# would push a link into the sidebar that no operator asked for.
orphans=""
for page in $ADMIN_PAGES; do
    case "$page" in
        /mark/*/*) continue ;;
    esac
    case " $(printf '%s' "$operator_nav" | tr '\n' ' ') " in
        *" $page "*) ;;
        *) orphans="$orphans $page" ;;
    esac
done
if [ -n "$orphans" ]; then
    bad "the panel serves pages the sidebar does not link:$orphans"
else
    ok 'every top-level page the panel serves is in the operator sidebar'
fi

# The module list answers 200 through a BOOTED server, and that is the whole
# reason this line exists. The page was written with its #[Route] attributes on
# `handle()` instead of on the class: `Router::discover()` reads
# `$reflection->getAttributes(Route::class)` — the class's own, one level up —
# and a method's attributes are never looked at. Every static gate passed: it
# compiles, the `use` resolves, phpstan infers the attribute, cs-fixer has
# nothing to say, and the suite never dispatches a route. `/mark/settings/modules`
# answered 404 with eight CI jobs green (Boot 44).
#
# `check` is the only assertion in this file that can catch that class of
# defect, so a new admin page that does not answer 200 fails here rather than in
# a browser. The status is the assertion — the page rendering at all is the
# thing being proven, and `last.out` is the body if it does not.
check 'admin GET /mark/settings/modules' '/mark/settings/modules' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the module list names an installed module' 'Cardboard'
body_has 'the module list has a drifted-files column' 'Drifted files'
body_has 'an installed row offers uninstall' 'Uninstall'

ADMIN_TOKEN="$(token)"

if [ -z "$ABSENT_MODULE" ]; then
    skip 'the panel-install section: this tree catalogues every module it installs'
else
    body_has 'an absent row offers install' "/mark/settings/modules/$ABSENT_MODULE/install"

    # Install and uninstall through the panel, on the one catalogued module the
    # tree does not install, so a slice that exists afterwards was copied by
    # THIS request. The directory is the assertion, not the status: 302 is also
    # the answer for a refused step.
    if [ -d "src/Modules/$ABSENT_MODULE" ]; then
        bad "$ABSENT_MODULE was already installed before the panel install (a leaked slice)"
    fi

    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/modules/$ABSENT_MODULE/install" \
        --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
    want 'admin POST /mark/settings/modules/{name}/install' 302 "$got"
    if [ -d "src/Modules/$ABSENT_MODULE" ]; then
        ok 'the panel install copied the slice'
    else
        bad 'the panel install left no slice behind'
    fi

    # The same step as an htmx request: no redirect, the panel fragment back —
    # the button swaps `#modules-panel` in place, and the fragment must therefore
    # be the panel and not a whole document.
    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/modules/$ABSENT_MODULE/uninstall" \
        --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE" -H 'HX-Request: true')"
    want 'htmx POST /mark/settings/modules/{name}/uninstall' 200 "$got"
    if grep -q 'id="modules-panel"' "$TMP/last.out" && ! grep -q '<html' "$TMP/last.out"; then
        ok 'the htmx response is the panel fragment, not a page'
    else
        bad 'the htmx response is not the panel fragment'
    fi
    if [ -d "src/Modules/$ABSENT_MODULE" ]; then
        bad 'the panel uninstall left the slice behind'
    else
        ok 'the panel uninstall removed the slice'
    fi

    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/modules/$ABSENT_MODULE/install" \
        --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
    want 'admin POST /mark/settings/modules/{name}/install (rerun)' 302 "$got"
    if [ -d "src/Modules/$ABSENT_MODULE" ]; then
        ok 'the non-htmx install still copies the slice'
    else
        bad 'the non-htmx install left no slice behind'
    fi

    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/modules/$ABSENT_MODULE/uninstall" \
        --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
    want 'admin POST /mark/settings/modules/{name}/uninstall' 302 "$got"
    if [ -d "src/Modules/$ABSENT_MODULE" ]; then
        bad 'the panel uninstall left the slice behind'
    else
        ok 'the panel uninstall removed the slice'
    fi
fi

# An unknown name is refused before any path is built from it.
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/modules/__nope__/install" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/modules/{name}/install for an unknown name' 302 "$got"
if [ -d src/Modules/__nope__ ]; then
    bad 'an unknown module name created a directory'
else
    ok 'an unknown module name created nothing'
fi

# A user is created and deleted through the panel: the row is the assertion, not
# the status — 302 is also the answer for an id that does not exist (Boot 27).
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/users/create" \
    --data-urlencode 'name=Smoke User' \
    --data-urlencode "email=$SMOKE_USER_EMAIL" \
    --data-urlencode "password=$SMOKE_USER_PASSWORD" \
    --data-urlencode 'role_id=smoke00000000000000000000000002' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/users/create' 302 "$got"

created="$(dbq DB_USERS "SELECT COUNT(*) FROM users WHERE email = '$SMOKE_USER_EMAIL'")"
want 'the created user row exists' 1 "$created"

USER_ID="$(dbq DB_USERS "SELECT id FROM users WHERE email = '$SMOKE_USER_EMAIL'")"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/users/$USER_ID/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/users/{id}/delete' 302 "$got"

left="$(dbq DB_USERS "SELECT COUNT(*) FROM users WHERE email = '$SMOKE_USER_EMAIL'")"
want 'the deleted user row is gone' 0 "$left"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/roles/create" \
    --data-urlencode 'name=smoke-role' --data-urlencode 'description=Smoke' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/roles/create' 302 "$got"

ROLE_ID="$(dbq DB_USERS "SELECT id FROM roles WHERE name = 'smoke-role'")"
if [ -n "$ROLE_ID" ]; then ok 'the created role row exists'; else bad 'the created role row is missing'; fi

# An id the form never offered. `role_permissions.permission_id` is a foreign
# key into `permissions`, and the ids arrive from the page, so a stale tab or a
# hand-made POST used to be a constraint violation inside the transaction and a
# 500 for the operator. The row is written only when the permission exists.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/roles" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/roles/$ROLE_ID/permissions" \
    --data-urlencode 'permissions[]=no-such-permission' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/roles/{id}/permissions with an unknown id' 302 "$got"

tampered="$(dbq DB_USERS "SELECT COUNT(*) FROM role_permissions WHERE role_id = '$ROLE_ID'")"
want 'the unknown permission id wrote no row' 0 "$tampered"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/roles/$ROLE_ID/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/roles/{id}/delete' 302 "$got"

gone="$(dbq DB_USERS "SELECT COUNT(*) FROM roles WHERE name = 'smoke-role'")"
want 'the deleted role row is gone' 0 "$gone"

# The mutations above are the guarded call sites: with the Outbox installed the
# events must land (Boot 26 made them optional, not absent).
events="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE event_type = 'security.user.changed'")"
want_at_least 'security.user.changed events' 2 "$events"

events="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE event_type = 'security.role.changed'")"
want_at_least 'security.role.changed events' 2 "$events"

# ---------------------------------------------------------------------------
# CSRF: no token and a cross-site Origin are both refused
# ---------------------------------------------------------------------------
check 'POST /mark/users/create with no token' '/mark/users/create' 403 \
    -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST \
    --data-urlencode 'name=X' --data-urlencode 'email=no-token@example.test' \
    --data-urlencode 'password=Smoke-User-2026!'

check 'POST with a valid token and a cross-site Origin' '/mark/users/create' 403 \
    -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST \
    --data-urlencode "name=X" --data-urlencode "email=$SMOKE_USER_EMAIL" \
    --data-urlencode "password=$SMOKE_USER_PASSWORD" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H 'Origin: http://evil.example'

# ---------------------------------------------------------------------------
# The refusal branch: an author may not post a bulk operation for `users`, and
# the refusal rides the Outbox (the call site Boot 26 re-pointed).
# ---------------------------------------------------------------------------
AUTHOR_JAR="$TMP/author.jar"
status -c "$AUTHOR_JAR" "$BASE/login" > /dev/null
AUTHOR_TOKEN="$(token)"

got="$(status -c "$AUTHOR_JAR" -b "$AUTHOR_JAR" -X POST "$BASE/login" \
    --data-urlencode "email=$SMOKE_AUTHOR_EMAIL" \
    --data-urlencode "password=$SMOKE_AUTHOR_PASSWORD" \
    --data-urlencode "_token=$AUTHOR_TOKEN" -H "Origin: $BASE")"
want 'author POST /login' 302 "$got"

check 'author GET /mark' '/mark' 200 -b "$AUTHOR_JAR" -c "$AUTHOR_JAR"

# The same page, one permission down: `/mark/rest` is gated under
# `settings.manage` (MarkRoutePolicy), so the author's sidebar must not carry
# the link. A nav that leads to a refusal is worse than no nav — the author
# learns the panel is broken — and the filter is `CardboardNavService::
# permittedItems()` asking the same policy the middleware enforces, so this is
# the check that the two answers agree through a booted server.
if grep -qF '/mark/rest' "$TMP/last.out"; then
    bad 'the sidebar offers /mark/rest to an author without settings.manage'
else
    ok 'the sidebar hides /mark/rest from an author without settings.manage'
fi

AUTHOR_TOKEN="$(token)"

got="$(status -b "$AUTHOR_JAR" -c "$AUTHOR_JAR" -X POST "$BASE/mark/bulk-publish" \
    --data-urlencode 'entity=users' --data-urlencode 'ids[]=1' --data-urlencode 'published=1' \
    --data-urlencode "_token=$AUTHOR_TOKEN" -H "Origin: $BASE")"
want 'author bulk-publish entity=users' 403 "$got"

if grep -q 'not permitted' "$TMP/last.out"; then ok 'the refusal names the reason'; else bad 'the refusal body carries no reason'; fi

denied="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE event_type = 'security.authz.denied'")"
want_at_least 'security.authz.denied events' 1 "$denied"

# The MIDDLEWARE refusal branch — a different call site from the bulk gate, and
# the one that used to be lost. Measured 2026-10-16: the middleware wrote the bare
# `authz.denied`, a type no handler in `SecurityEvents::all()` claims, so every
# refused admin path became a message the drain failed with "No handler registered
# for event type" and NO audit row was ever written. The author holds `mark.access`
# and `content.manage` and nothing else, so `/mark/users` is that 403 through a
# booted server; its delivery is asserted in the worker section below, where the
# drain has provably run.
check 'author GET /mark/users' '/mark/users' 403 -b "$AUTHOR_JAR" -c "$AUTHOR_JAR"

# And the link the sidebar hid would have been a refusal. Both halves matter:
# hiding the link alone is decoration if the path answers 200 to the same
# session, and a 403 alone leaves the author clicking a dead link.
check 'author GET /mark/rest' '/mark/rest' 403 -b "$AUTHOR_JAR" -c "$AUTHOR_JAR"

# And the whole sidebar, not one link: every href it puts in front of the author
# has to open for that author. The filter is class-level (`permittedItems()`
# raising each declaration's permission to the route's own policy), but the claim
# that matters is about the RENDERED page — a nav item declared with too weak a
# permission, or an href the policy table does not classify, shows up here as a
# link the panel offers and the router refuses. One assertion per href, because
# the name of the offending link is the whole value of the failure.
status -b "$AUTHOR_JAR" -c "$AUTHOR_JAR" "$BASE/mark" > /dev/null
author_nav="$(sed -n '/<nav class="layout-sidebar__nav"/,/<\/nav>/p' "$TMP/last.out" \
    | grep -o 'href="/mark[^"]*"' | sed 's/^href="//; s/"$//' | sort -u)"
if [ -z "$author_nav" ]; then
    bad 'the author sidebar rendered no /mark links to check'
fi
asked=0
while IFS= read -r href; do
    [ -n "$href" ] || continue
    asked=$((asked + 1))
    got="$(status -b "$AUTHOR_JAR" -c "$AUTHOR_JAR" "$BASE$href")"
    want "author sidebar link $href" 200 "$got"
done <<< "$author_nav"
ok "author sidebar links held to the router → $asked"

# `json_extract`, not a LIKE: the payload is `json_encode`d, which escapes the
# slashes — the stored path is `\/mark\/users`, so a LIKE '%/mark/users%' matches
# nothing and the check reports a refusal that is right there. (Measured: that
# version of this line failed the run while the audit row below it passed.)
refused="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE event_type = 'security.authz.denied' AND json_extract(event_payload, '\$.path') = '/mark/users'")"
want_at_least 'the middleware refusal recorded' 1 "$refused"

# ---------------------------------------------------------------------------
# The header-nav EDITOR's key field — set on add, changed and cleared in place
# ---------------------------------------------------------------------------
# A stored row's translation key is what lets ONE label render in every
# language, and the add form could take one while nothing could change it: a
# typo meant delete and re-add, losing the row's order and its audit trail. The
# field now sits in the row that holds it. The database is the assertion, not
# the 302 — that status is also the answer for a value the form dropped — and
# the rendered page is checked too, because a field that saves but never comes
# back is still a broken editor.
check 'admin GET /mark/settings (nav key)' '/mark/settings?tab=nav' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/nav" \
    --data-urlencode 'label=Smoke Contact' --data-urlencode 'href=/smoke-contact' \
    --data-urlencode 'label_key=nav.smoke-contact' --data-urlencode 'sort_order=91' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/nav with a key' 302 "$got"

KEY_ROW="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'header' AND href = '/smoke-contact'")"
if [ -n "$KEY_ROW" ]; then ok 'the header row was written'; else bad 'the header row was not written'; fi
want 'the add form stored the key' 'nav.smoke-contact' \
    "$(dbq DB_CONFIG "SELECT label_key FROM menu_items WHERE id = '$KEY_ROW'")"

check 'admin GET /mark/settings (key rendered)' '/mark/settings?tab=nav' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the table renders the stored key' 'value="nav.smoke-contact"'

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings?tab=nav" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/nav/$KEY_ROW/key" \
    --data-urlencode 'label_key=nav.smoke-contact-edited' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/nav/{id}/key' 302 "$got"

want 'the row holds the edited key' 'nav.smoke-contact-edited' \
    "$(dbq DB_CONFIG "SELECT label_key FROM menu_items WHERE id = '$KEY_ROW'")"

check 'admin GET /mark/settings (edited key)' '/mark/settings?tab=nav' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the table renders the edited key' 'value="nav.smoke-contact-edited"'
if grep -qF 'value="nav.smoke-contact"' "$TMP/last.out"; then
    bad 'the table still renders the superseded key'
else
    ok 'the superseded key is gone from the table'
fi

# A blank field is how an operator takes a row back to the label they typed.
# The absence is asserted in both places it has to hold: the stored column is
# empty and no field carries the old value any more.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings?tab=nav" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/nav/$KEY_ROW/key" \
    --data-urlencode 'label_key=' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/nav/{id}/key with a blank field' 302 "$got"

want 'the cleared key is empty' '' \
    "$(dbq DB_CONFIG "SELECT label_key FROM menu_items WHERE id = '$KEY_ROW'")"

check 'admin GET /mark/settings (cleared key)' '/mark/settings?tab=nav' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
if grep -qF 'value="nav.smoke-contact-edited"' "$TMP/last.out"; then
    bad 'a cleared key still renders in the table'
else
    ok 'a cleared key is gone from the table'
fi

# The row is deleted again: later sections render this table, and a fixture
# nobody declared would be a leftover this script itself must not leave.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings?tab=nav" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/nav/$KEY_ROW/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/nav/{id}/delete (key fixture)' 302 "$got"
left="$(dbq DB_CONFIG "SELECT COUNT(*) FROM menu_items WHERE href = '/smoke-contact'")"
want 'the key fixture row is gone' 0 "$left"

# ---------------------------------------------------------------------------
# The panel-nav EDITOR — where a declaration becomes an operator's override
# ---------------------------------------------------------------------------
# A sidebar entry is declared in code (`#[AsCardboardNavItem]`) and overridden by
# a `menu_items` row with the same href. The suite pins the merge a class at a
# time; this walks it through a booted server and real POSTs, because what it
# guards is the two halves staying paired: an item the editor cannot see, a row
# that does not win in the sidebar, or a hidden row whose link stays behind.
check 'admin GET /mark/settings' '/mark/settings' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the editor lists the /mark/rest declaration' '<code>/mark/rest</code>'
body_has 'the declaration is shown as code-only' 'Code only'

ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke REST' --data-urlencode 'href=/mark/rest' \
    --data-urlencode 'sort_order=5' --data-urlencode 'icon=link' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav' 302 "$got"

REST_ROW="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND href = '/mark/rest'")"
if [ -n "$REST_ROW" ]; then ok 'the override row was written to menu_items'; else bad 'the panel-nav POST wrote no menu_items row'; fi

# The override has to WIN in the sidebar, not merely exist: a row that loses to
# the declaration is an editor whose saves do nothing.
check 'admin GET /mark (overridden)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the sidebar shows the overriding label' 'Smoke REST'
body_has 'the overriding row keeps the href it overrides' 'href="/mark/rest"'

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$REST_ROW/toggle" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/toggle' 302 "$got"

# Hidden means gone, for the row AND for the declaration it shadows: a hidden
# row that lets its declaration render again makes the Vis column a lie, and the
# operator's only working control a delete.
check 'admin GET /mark (hidden override)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
if grep -qF 'href="/mark/rest"' "$TMP/last.out"; then
    bad 'a hidden override left /mark/rest in the sidebar'
else
    ok 'a hidden override removed /mark/rest from the sidebar'
fi

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$REST_ROW/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/delete' 302 "$got"

left="$(dbq DB_CONFIG "SELECT COUNT(*) FROM menu_items WHERE location = 'mark' AND href = '/mark/rest'")"
want 'the deleted override row is gone' 0 "$left"

# Deleting the row gives the declaration back — the other half of the pairing,
# and the reason the editor is safe to try: nothing it does is final.
check 'admin GET /mark (override deleted)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the declaration is back in the sidebar' 'href="/mark/rest"'

# ---------------------------------------------------------------------------
# A group, and what hiding its parent does to its children
# ---------------------------------------------------------------------------
# Blog declares a parent and three children, so the editor's nesting is already
# on screen. The group renders as a BUTTON (`data-toggle-group=`) with its
# children in `.layout-sidebar__children`; hiding the parent has to take the
# three links with it. Before the service learned the rule, the children stayed
# active, `buildTree()` found no parent and promoted them to the top level — the
# operator turned one row off and the sidebar grew three loose links.
check 'admin GET /mark (group)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
if grep -qF 'data-toggle-group=' "$TMP/sidebar.html" && grep -qF 'layout-sidebar__children' "$TMP/sidebar.html"; then
    ok 'the sidebar renders the declared parent as a group'
else
    bad 'the sidebar renders no group for the declared children'
fi
sidebar_has 'the group carries its Articles child' 'href="/mark/articles"'
sidebar_has 'the group carries its Categories child' 'href="/mark/categories"'
sidebar_has 'the group carries its Tags child' 'href="/mark/tags"'

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Blog' --data-urlencode 'href=/mark/articles' \
    --data-urlencode 'sort_order=70' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (group row)' 302 "$got"

GROUP_ROW="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND href = '/mark/articles'")"
if [ -n "$GROUP_ROW" ]; then ok 'the group override row was written'; else bad 'no row was written for the group'; fi

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$GROUP_ROW/toggle" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/toggle (group)' 302 "$got"

check 'admin GET /mark (group hidden)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
if grep -qF "data-group=\"$GROUP_ROW\"" "$TMP/sidebar.html"; then
    bad 'the hidden group still renders as a group'
else
    ok 'the hidden group left the sidebar'
fi
for child in /mark/articles /mark/categories /mark/tags; do
    if grep -qF "href=\"$child\"" "$TMP/sidebar.html"; then
        bad "hiding the group promoted $child to the top level"
    else
        ok "hiding the group removed $child"
    fi
done

# Deleting the row brings the group back, children included.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$GROUP_ROW/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/delete (group)' 302 "$got"
check 'admin GET /mark (group restored)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
sidebar_has 'the group is back in the sidebar' 'layout-sidebar__children'
sidebar_has 'the restored group carries its Tags child' 'href="/mark/tags"'

# ---------------------------------------------------------------------------
# Moving a row under a parent, and moving a child away again
# ---------------------------------------------------------------------------
# The add form can create a child; nothing could MOVE one, so fixing a wrong
# parent meant delete and re-add — losing the icon, the order and the audit
# trail. The control is one per row (`title="Move under"`) and it offers STORED
# rows only, which is a measured rule rather than a preference:
# `menu_items.parent_item_id` is a foreign key into `menu_items`, so a select
# that offered a declaration (`_blog`) made the panel answer 500 to a value its
# own form had offered. The depth is one level for the same kind of reason —
# the renderer emits a group's children as links, so a group inside a group
# would silently drop its own children.
check 'admin GET /mark/settings (move controls)' '/mark/settings' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the editor offers a move control per row' 'title="Move under"'
body_has 'the declared table writes a row for a declaration' 'Add row'

# A name two rows share is a name the sidebar cannot resolve: the label map
# drops it, so the page keeps its URL and loses its active highlight, and
# nothing on the panel says why. The add form accepted the second row, so the
# editor is where the mistake has to be named — and the warning has to go away
# when one of the two rows does, or it is wallpaper.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Shared Name' --data-urlencode 'href=https://example.test/shared-a' \
    --data-urlencode 'sort_order=93' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (first shared name)' 302 "$got"

SMOKE_SHARED_A="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND href = 'https://example.test/shared-a'")"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Shared Name' --data-urlencode 'href=https://example.test/shared-b' \
    --data-urlencode 'sort_order=94' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (second shared name)' 302 "$got"

SMOKE_SHARED_B="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND href = 'https://example.test/shared-b'")"

check 'admin GET /mark/settings (shared name)' '/mark/settings' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the editor names the label two rows share' 'share a name: "Smoke Shared Name"'

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_SHARED_B/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/delete (one of two shared names)' 302 "$got"

check 'admin GET /mark/settings (one shared name left)' '/mark/settings' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
if grep -qF 'share a name:' "$TMP/last.out"; then
    bad 'the shared-name warning outlived the row that made the name shared'
else
    ok 'the warning goes when one of the two rows is deleted'
fi

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_SHARED_A/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/delete (last shared name)' 302 "$got"

# A row pointing at a page this tree does not serve is dropped from the sidebar
# at render. Losing a saved link without a word is the same class of silence as
# the shared name above, so the editor says it where the row was added — and
# says nothing about an external link, which the router does not own.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Ghost' --data-urlencode 'href=/mark/ghost' \
    --data-urlencode 'sort_order=92' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (link no route serves)' 302 "$got"

SMOKE_GHOST="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND href = '/mark/ghost'")"

check 'admin GET /mark/settings (unserved link)' '/mark/settings' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
body_has 'the editor names a link no route serves' 'No route serves this nav link, so the sidebar hides it: <code>/mark/ghost</code>'
if grep -qF 'so the sidebar hides it: <code>https://' "$TMP/last.out"; then
    bad 'the warning named an external link, which the router does not own'
else
    ok 'the warning stays quiet about external links'
fi

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_GHOST/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/delete (unserved link)' 302 "$got"

# Back to a page, not the redirect body: the next section reads its CSRF token
# out of this GET, and a POST response carries none.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Group One' --data-urlencode 'href=https://example.test/one' \
    --data-urlencode 'sort_order=95' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (group one)' 302 "$got"

SMOKE_ONE="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND label = 'Smoke Group One'")"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Group Two' --data-urlencode 'href=https://example.test/two' \
    --data-urlencode 'sort_order=96' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (group two)' 302 "$got"

SMOKE_TWO="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND label = 'Smoke Group Two'")"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Child' --data-urlencode 'href=/mark/rest' \
    --data-urlencode 'sort_order=97' --data-urlencode "parent_item_id=$SMOKE_ONE" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (child under group one)' 302 "$got"

SMOKE_CHILD="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND label = 'Smoke Child'")"

check 'admin GET /mark (child under group one)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
sidebar_has 'group one renders as a group' "data-toggle-group=\"$SMOKE_ONE\""
sidebar_has 'the child renders as a child, not a top-level link' 'layout-sidebar__link--child" href="/mark/rest"'

# A declaration cannot be the parent. The foreign key would refuse the write,
# so the handler has to refuse it in words instead of answering 500.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_CHILD/parent" \
    --data-urlencode 'parent_item_id=_blog' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent on a declaration refused' 200 "$got"
body_has 'the refusal explains the row requirement' 'declaration, not a stored row'
want 'the refused declaration left the child where it was' "$SMOKE_ONE" \
    "$(dbq DB_CONFIG "SELECT parent_item_id FROM menu_items WHERE id = '$SMOKE_CHILD'")"

# The move that is allowed: the row keeps its id, its icon and its order, which
# is the reason this is a control and not delete-and-re-add.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_CHILD/parent" \
    --data-urlencode "parent_item_id=$SMOKE_TWO" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent' 302 "$got"
want 'the child row now names group two' "$SMOKE_TWO" "$(dbq DB_CONFIG "SELECT parent_item_id FROM menu_items WHERE id = '$SMOKE_CHILD'")"

check 'admin GET /mark (child re-parented)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
sidebar_has 'group two now renders as a group' "data-toggle-group=\"$SMOKE_TWO\""
sidebar_has 'the moved child renders inside it' 'layout-sidebar__link--child" href="/mark/rest"'
if grep -qF "data-toggle-group=\"$SMOKE_ONE\"" "$TMP/sidebar.html"; then
    bad 'group one still renders as a group after its child moved'
else
    ok 'group one collapsed to a link once its child moved'
fi

# Nesting a group that has a child is now a legal move: the renderer draws a
# group inside a group, and the child keeps the parent it already had.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_TWO/parent" \
    --data-urlencode "parent_item_id=$SMOKE_ONE" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent (group with a child)' 302 "$got"

group_order() { grep -o 'data-toggle-group="[^"]*"' "$TMP/sidebar.html" | sed 's/.*="//; s/"//' | tr '\n' ' '; }

check 'admin GET /mark (nested groups)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
sidebar_has 'the outer group still renders' "data-toggle-group=\"$SMOKE_ONE\""
sidebar_has 'the nested group renders inside it' "data-toggle-group=\"$SMOKE_TWO\""
case " $(group_order) " in
    *"$SMOKE_ONE $SMOKE_TWO"*) ok 'the nested group is inside the outer one, in one children block' ;;
    *) bad "the nested group is not under the outer one (order: $(group_order))" ;;
esac
sidebar_has 'the child of the nested group is still a child link' 'layout-sidebar__link--child" href="/mark/rest"'

# A THIRD level, which the two-level case cannot fail on: a renderer that drops
# one level of children looks identical with two groups, because the child at
# the bottom becomes a link inside the middle one either way. Group three goes
# inside group two and the child inside group three, so the panel has to draw
# three toggles, in order, with the child still a child link at the bottom.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav" \
    --data-urlencode 'label=Smoke Group Three' --data-urlencode 'href=https://example.test/three' \
    --data-urlencode 'sort_order=98' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav (group three)' 302 "$got"

SMOKE_DEEP="$(dbq DB_CONFIG "SELECT id FROM menu_items WHERE location = 'mark' AND label = 'Smoke Group Three'")"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_DEEP/parent" \
    --data-urlencode "parent_item_id=$SMOKE_TWO" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent (group three under group two)' 302 "$got"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_CHILD/parent" \
    --data-urlencode "parent_item_id=$SMOKE_DEEP" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent (child under group three)' 302 "$got"
want 'the child now names group three' "$SMOKE_DEEP" \
    "$(dbq DB_CONFIG "SELECT parent_item_id FROM menu_items WHERE id = '$SMOKE_CHILD'")"

check 'admin GET /mark (three levels)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
sidebar_has 'the first-level group renders' "data-toggle-group=\"$SMOKE_ONE\""
sidebar_has 'the second-level group renders' "data-toggle-group=\"$SMOKE_TWO\""
sidebar_has 'the third-level group renders as a group, not a link' "data-toggle-group=\"$SMOKE_DEEP\""
case " $(group_order) " in
    *"$SMOKE_ONE $SMOKE_TWO $SMOKE_DEEP"*) ok 'three groups render outermost first, each inside the previous one' ;;
    *) bad "the three levels are not nested in order (order: $(group_order))" ;;
esac
sidebar_has 'the child at the bottom is still a child link' 'layout-sidebar__link--child" href="/mark/rest"'

# The cycle: the outer group cannot be moved under the group now inside it.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_ONE/parent" \
    --data-urlencode "parent_item_id=$SMOKE_TWO" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent refused (cycle)' 200 "$got"
body_has 'the cycle refusal names the child' 'moved under its own child'

# Unwind: group two goes back to the top level, one row id and all.
status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$SMOKE_TWO/parent" \
    --data-urlencode 'parent_item_id=' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/settings/panel-nav/{id}/parent back to the top' 302 "$got"
want 'group two is top-level again' '' "$(dbq DB_CONFIG "SELECT parent_item_id FROM menu_items WHERE id = '$SMOKE_TWO'")"

# Clean up through the panel so the next section sees the tree it expects.
for row in "$SMOKE_CHILD" "$SMOKE_DEEP" "$SMOKE_ONE" "$SMOKE_TWO"; do
    status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/settings" > /dev/null
    ADMIN_TOKEN="$(token)"
    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/settings/panel-nav/$row/delete" \
        --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
    want "admin POST /mark/settings/panel-nav/{id}/delete ($row)" 302 "$got"
done
check 'admin GET /mark (custom rows deleted)' '/mark' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
sidebar
# Two declared groups are installed: Blog and Media. The custom rows are
# gone, so the count returns to the declared two, not to one.
want 'the sidebar is back to its declared groups' 2 "$(sidebar_groups)"
if grep -qF 'Smoke Group' "$TMP/sidebar.html"; then
    bad 'a custom group survived its delete'
else
    ok 'the custom groups are gone'
fi

# ---------------------------------------------------------------------------
# Content: an ARTICLE is written, served and deleted through the panel
# ---------------------------------------------------------------------------
tree_files > "$TMP/tree-before.txt"
RAND="$RANDOM$RANDOM"
ARTICLE="smoke-article-$RAND"

check 'admin GET /mark/articles' '/mark/articles' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

# `date` is required alongside title and body (ArticlesCreateAction::validate),
# and its absence is a 400 with the form re-rendered — measured.
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/articles/create?locale=sk" \
    --data-urlencode "title=Smoke article $RAND" \
    --data-urlencode "slug=$ARTICLE" \
    --data-urlencode "date=$(date +%Y-%m-%d)" \
    --data-urlencode 'body=Written by the admin smoke gate.' \
    --data-urlencode 'published=1' --data-urlencode 'locale=sk_SK' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/articles/create' 302 "$got"

if find storage -name "$ARTICLE.md" | grep -q .; then ok 'the article file exists'; else bad 'no article file was written'; fi
check 'the published article is served' "/blog/$ARTICLE" 200
check 'the article list is served' '/blog' 200

# ---------------------------------------------------------------------------
# THE QUEUED COVER — the tree's first real queue producer, end to end.
#
# Writing the article above queued a `blog.cover` job carrying only its slug and
# locale. This is the last point in the script where the article exists: the
# handler renders from the markdown file, so a cover job worked after the delete
# below would be asserting on a slug that is gone and would fail for a reason
# that has nothing to do with the producer.
#
# The FILE is the assertion, for the reason the article's own check above is the
# file and not the 302: a status cannot tell a rendered cover from a failed
# render that still redirected.
# ---------------------------------------------------------------------------
want 'writing the article queued exactly one cover job' 1 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM jobs WHERE handler = 'blog.cover'")"

if php bin/nativa queue:work > "$TMP/cover-work.log" 2>&1; then
    ok 'bin/nativa queue:work exits 0 having rendered the cover'
else
    cat "$TMP/cover-work.log"
    bad 'bin/nativa queue:work failed on the queued cover'
fi

if [ -s "storage/blog-images/$ARTICLE.svg" ]; then
    ok 'the worker rendered the cover the article queued'
else
    bad "no cover at storage/blog-images/$ARTICLE.svg"
fi

want 'the queue is empty again — the job is deleted on success' 0 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM jobs WHERE handler = 'blog.cover'")"

# The gate does NOT tidy the cover up here any more, and that is the change.
# It used to: `rm -f "storage/blog-images/$ARTICLE.svg"`, with a KNOWN GAP
# comment explaining that `BlogCrudService::delete()` was a single `unlink()`
# and therefore orphaned every cover it should have removed. The product now
# removes the cover itself, so the assertion belongs BELOW, next to the delete
# that causes it — and a gate that cleans up after the code it is gating can
# only ever prove that the SCRIPT is tidy.
#
# The gate assertion for it is at the article delete, further down. Leaving the
# `rm` in place would have hidden the fix as well as the regression.

# ---------------------------------------------------------------------------
# The PUBLIC COMMENT FORM — the one mutation a stranger can make, and the
# moderation gate in front of it. The article from the section above is the
# host, so this runs before it is deleted.
# ---------------------------------------------------------------------------
GUEST_JAR="$TMP/guest.jar"
status -c "$GUEST_JAR" -b "$GUEST_JAR" "$BASE/blog/$ARTICLE" > /dev/null
GUEST_TOKEN="$(token)"
COMMENT_BODY="Smoke gate comment $RAND"

# The honeypot first: the field a bot fills in because it completes every field
# it finds. The answer is the very redirect a real submission gets — the
# assertion is the row that never appears, because the status cannot tell the
# two apart by design.
got="$(status -b "$GUEST_JAR" -c "$GUEST_JAR" -X POST "$BASE/blog/$ARTICLE/comments" \
    --data-urlencode 'guest_name=Spam Bot' \
    --data-urlencode 'guest_email=bot@example.test' \
    --data-urlencode "body=$COMMENT_BODY, honeypot" \
    --data-urlencode 'comment_website=https://spam.example' \
    --data-urlencode "_token=$GUEST_TOKEN" -H "Origin: $BASE")"
want 'honeypot POST /blog/{slug}/comments' 302 "$got"

trapped="$(dbq DB_COMMENTS "SELECT COUNT(*) FROM comments WHERE article_slug = '$ARTICLE'")"
want 'a honeypot submission stores no row' 0 "$trapped"

# A real guest comment: 302 back to the article, one row — and 'pending', which
# is what makes the next two checks mean something.
got="$(status -b "$GUEST_JAR" -c "$GUEST_JAR" -X POST "$BASE/blog/$ARTICLE/comments" \
    --data-urlencode 'guest_name=Smoke Guest' \
    --data-urlencode 'guest_email=guest@example.test' \
    --data-urlencode "body=$COMMENT_BODY" \
    --data-urlencode "_token=$GUEST_TOKEN" -H "Origin: $BASE")"
want 'guest POST /blog/{slug}/comments' 302 "$got"

state="$(dbq DB_COMMENTS "SELECT status FROM comments WHERE article_slug = '$ARTICLE'")"
want 'the submitted comment starts pending' 'pending' "$state"
COMMENT_ID="$(dbq DB_COMMENTS "SELECT id FROM comments WHERE article_slug = '$ARTICLE'")"

# The article page is the assertion: the row exists and the reader cannot see
# it. Nothing in the status distinguishes this from a comment that was never
# submitted at all, which is exactly the point.
status "$BASE/blog/$ARTICLE" > /dev/null
if grep -q "$COMMENT_BODY" "$TMP/last.out"; then
    bad 'a pending comment is visible on the article'
else
    ok 'a pending comment stays out of the article'
fi

# The moderation queue lists it; approving it publishes it.
check 'admin GET /mark/comments' '/mark/comments' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

if grep -q "$COMMENT_BODY" "$TMP/last.out"; then
    ok 'the moderation queue lists the submitted comment'
else
    bad 'the moderation queue does not list the submitted comment'
fi

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/comments/$COMMENT_ID/approve" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/comments/{id}/approve' 302 "$got"

state="$(dbq DB_COMMENTS "SELECT status FROM comments WHERE id = '$COMMENT_ID'")"
want 'the moderated comment is approved' 'approved' "$state"

status "$BASE/blog/$ARTICLE" > /dev/null
if grep -q "$COMMENT_BODY" "$TMP/last.out"; then
    ok 'the approved comment is served on the article'
else
    bad 'the approved comment is not served on the article'
fi

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/comments/$COMMENT_ID/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/comments/{id}/delete' 302 "$got"

gone="$(dbq DB_COMMENTS "SELECT COUNT(*) FROM comments WHERE id = '$COMMENT_ID'")"
want 'the deleted comment row is gone' 0 "$gone"

status "$BASE/blog/$ARTICLE" > /dev/null
if grep -q "$COMMENT_BODY" "$TMP/last.out"; then
    bad 'the deleted comment is still served'
else
    ok 'the deleted comment is no longer served'
fi
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/articles/$ARTICLE/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/articles/{slug}/delete' 302 "$got"
if find storage -name "$ARTICLE.md" | grep -q .; then bad 'the article file survived the delete'; else ok 'the article file is gone'; fi

# The cover the queue worker rendered for this article goes WITH it. This is
# the check that used to be an `rm -f` two hundred lines up, because
# `BlogCrudService::delete()` was a single `unlink()` of the markdown and left
# the SVG behind — still on disk, still served by `ServeBlogImageAction` under
# `max-age=31536000`, at a URL nothing links to any more.
#
# The file is the assertion for the same reason the article's own is: the 302
# cannot tell a cover that was removed from a cover that was never there.
if [ -s "storage/blog-images/$ARTICLE.svg" ]; then
    bad 'the cover outlived the article it belongs to'
else
    ok 'the generated cover is removed with the article'
fi

check 'the deleted article is 404' "/blog/$ARTICLE" 404

# ---------------------------------------------------------------------------
# Presentations: a grid section moves between cells through the real form
# ---------------------------------------------------------------------------
# The move is a placement in the same POST that already carries the cells, so
# the only honest test is the panel's own form: log in, create a deck and a
# slide, save a 2 x 2 grid, then post the heading with a new cell and read the
# stored row and the published deck. A unit test can call the parser; this
# proves the route, the CSRF token, the form fields and the renderer agree.
check 'admin GET /mark/presentations' '/mark/presentations' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
check 'admin GET /mark/presentations/create' '/mark/presentations/create' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/create" \
    --data-urlencode 'locale=sk' \
    --data-urlencode 'title=Smoke move deck' \
    --data-urlencode 'slug=smoke-move' \
    --data-urlencode 'status=published' \
    --data-urlencode 'transition=none' \
    --data-urlencode 'autoplay=0' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/presentations/create' 302 "$got"

SMOKE_DECK="$(dbq DB_PRESENTATIONS "SELECT id FROM presentations WHERE slug = 'smoke-move'")"
if [ -n "$SMOKE_DECK" ]; then ok "the deck row exists ($SMOKE_DECK)"; else bad 'no deck row was written'; fi

check 'admin GET the deck slides' "/mark/presentations/$SMOKE_DECK/slides" 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
check 'admin GET the slide create form' "/mark/presentations/$SMOKE_DECK/slides/create" 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/$SMOKE_DECK/slides/create" \
    --data-urlencode 'title=Smoke move slide' \
    --data-urlencode 'eyebrow=Move' \
    --data-urlencode 'body=The slide body' \
    --data-urlencode 'tone=dark' \
    --data-urlencode 'layout=2x2' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST the slide create form' 302 "$got"

# The create form offers the layout, and a slide created as a grid is what
# makes the next save carry its cells: the edit action replaces sections only
# when the STORED layout and the posted layout are both grids, so a slide
# created as auto stores its first 2 x 2 save without the cell set.

SMOKE_SLIDE="$(dbq DB_PRESENTATIONS "SELECT id FROM presentation_slides WHERE presentation_id = $SMOKE_DECK ORDER BY position DESC LIMIT 1")"
if [ -n "$SMOKE_SLIDE" ]; then ok "the slide row exists ($SMOKE_SLIDE)"; else bad 'no slide row was written'; fi

check 'admin GET the slide edit form' "/mark/presentations/$SMOKE_DECK/slides/$SMOKE_SLIDE" 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/$SMOKE_DECK/slides/$SMOKE_SLIDE" \
    --data-urlencode 'eyebrow=Move' \
    --data-urlencode 'title=Smoke move slide' \
    --data-urlencode 'tone=dark' \
    --data-urlencode 'media=' \
    --data-urlencode 'media_alt=' \
    --data-urlencode 'body=The slide body' \
    --data-urlencode 'notes=' \
    --data-urlencode 'layout=2x2' \
    --data-urlencode 'cells[1][1][kind]=heading' \
    --data-urlencode 'cells[1][1][body]=Moved by the panel' \
    --data-urlencode 'cells[1][1][media]=' \
    --data-urlencode 'cells[1][1][media_alt]=' \
    --data-urlencode 'cells[1][1][row_span]=1' \
    --data-urlencode 'cells[1][1][column_span]=1' \
    --data-urlencode 'cells[1][1][move]=' \
    --data-urlencode 'cells[2][1][kind]=text' \
    --data-urlencode 'cells[2][1][body]=Second cell' \
    --data-urlencode 'cells[2][1][media]=' \
    --data-urlencode 'cells[2][1][media_alt]=' \
    --data-urlencode 'cells[2][1][row_span]=1' \
    --data-urlencode 'cells[2][1][column_span]=1' \
    --data-urlencode 'cells[2][1][move]=' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST the 2 x 2 slide form' 302 "$got"

want 'the grid stored the heading at 1,1' '1:1:heading:Moved by the panel' \
    "$(dbq DB_PRESENTATIONS "SELECT grid_row || ':' || grid_column || ':' || kind || ':' || body FROM presentation_slide_sections WHERE slide_id = $SMOKE_SLIDE AND kind = 'heading'")"
want 'the grid stored the second section at 2,1' '2:1:text:Second cell' \
    "$(dbq DB_PRESENTATIONS "SELECT grid_row || ':' || grid_column || ':' || kind || ':' || body FROM presentation_slide_sections WHERE slide_id = $SMOKE_SLIDE AND kind = 'text'")"

check 'admin GET the slide edit form again' "/mark/presentations/$SMOKE_DECK/slides/$SMOKE_SLIDE" 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/$SMOKE_DECK/slides/$SMOKE_SLIDE" \
    --data-urlencode 'eyebrow=Move' \
    --data-urlencode 'title=Smoke move slide' \
    --data-urlencode 'tone=dark' \
    --data-urlencode 'media=' \
    --data-urlencode 'media_alt=' \
    --data-urlencode 'body=The slide body' \
    --data-urlencode 'notes=' \
    --data-urlencode 'layout=2x2' \
    --data-urlencode 'cells[1][1][kind]=heading' \
    --data-urlencode 'cells[1][1][body]=Moved by the panel' \
    --data-urlencode 'cells[1][1][media]=' \
    --data-urlencode 'cells[1][1][media_alt]=' \
    --data-urlencode 'cells[1][1][row_span]=1' \
    --data-urlencode 'cells[1][1][column_span]=1' \
    --data-urlencode 'cells[1][1][move]=1:2' \
    --data-urlencode 'cells[2][1][kind]=text' \
    --data-urlencode 'cells[2][1][body]=Second cell' \
    --data-urlencode 'cells[2][1][media]=' \
    --data-urlencode 'cells[2][1][media_alt]=' \
    --data-urlencode 'cells[2][1][row_span]=1' \
    --data-urlencode 'cells[2][1][column_span]=1' \
    --data-urlencode 'cells[2][1][move]=' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST the slide form with a move' 302 "$got"

want 'the move rewrote the heading anchor and kept its body' '1:2:heading:Moved by the panel' \
    "$(dbq DB_PRESENTATIONS "SELECT grid_row || ':' || grid_column || ':' || kind || ':' || body FROM presentation_slide_sections WHERE slide_id = $SMOKE_SLIDE AND kind = 'heading'")"
want 'the move kept the heading a one-cell rectangle' '1x1' \
    "$(dbq DB_PRESENTATIONS "SELECT row_span || 'x' || column_span FROM presentation_slide_sections WHERE slide_id = $SMOKE_SLIDE AND kind = 'heading'")"
want 'the other section stayed at 2,1' '2:1:text:Second cell' \
    "$(dbq DB_PRESENTATIONS "SELECT grid_row || ':' || grid_column || ':' || kind || ':' || body FROM presentation_slide_sections WHERE slide_id = $SMOKE_SLIDE AND kind = 'text'")"

check 'the published deck is served' '/prezentacie/smoke-move' 200
body_has 'the deck renders the moved heading at 1,2' 'pr-cell-r1 pr-cell-c2'
body_has 'the deck renders the moved heading words' 'Moved by the panel'
if grep -qF 'pr-cell-r1 pr-cell-c1' "$TMP/last.out"; then
    bad 'the heading still renders at 1,1'
else
    ok 'the heading left 1,1'
fi

# ---------------------------------------------------------------------------
# The panel hands a deck out as a file and takes the same file back
# ---------------------------------------------------------------------------
# The download's filename is the one the reader accepts, so the bytes are
# asserted and not only the status: a 200 carrying the wrong name is a file the
# import then refuses. The upload is walked twice because the collision rule is
# the interesting half: a stored deck is left alone without replace, and
# replaced with it.
DECK_FILE="$TMP/smoke-move.md"
DECK_HEADERS="$TMP/deck.headers"
got="$(curl -s -D "$DECK_HEADERS" -o "$DECK_FILE" -w '%{http_code}' --max-time 15 \
    -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/presentations/$SMOKE_DECK/download")"
want 'admin GET the deck download' 200 "$got"

if grep -qi '^content-disposition: attachment; filename="smoke-move.md"' "$DECK_HEADERS"; then
    ok 'the download names the file <slug>.md'
else
    bad 'the download does not name the file <slug>.md'
fi

if [ -s "$DECK_FILE" ] && [ "$(head -1 "$DECK_FILE")" = '---' ]; then
    ok 'the download opens with the codec front matter'
else
    bad 'the download is not a codec file'
fi

if grep -qF 'slug: "smoke-move"' "$DECK_FILE"; then
    ok 'the download carries the deck it belongs to'
else
    bad 'the download carries no slug'
fi

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/presentations?locale=sk" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/import" \
    -F "deck=@$DECK_FILE;filename=smoke-move.md" \
    -F "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/presentations/import without replace' 400 "$got"
body_has 'the collision names the deck it would overwrite' 'already exists'
want 'the refusal left one deck with that slug' 1 \
    "$(dbq DB_PRESENTATIONS "SELECT COUNT(*) FROM presentations WHERE slug = 'smoke-move'")"

status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/presentations?locale=sk" > /dev/null
ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/import" \
    -F "deck=@$DECK_FILE;filename=smoke-move.md" \
    -F 'replace=1' \
    -F "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/presentations/import with replace' 302 "$got"
want 'the replacement kept the deck it replaced' "$SMOKE_DECK" \
    "$(dbq DB_PRESENTATIONS "SELECT id FROM presentations WHERE slug = 'smoke-move'")"
check 'the imported deck is served' '/prezentacie/smoke-move' 200
want 'the imported deck kept its slide' 1 \
    "$(dbq DB_PRESENTATIONS "SELECT COUNT(*) FROM presentation_slides WHERE presentation_id = $SMOKE_DECK")"

# ---------------------------------------------------------------------------
# Why an upload was refused: the cap, the body PHP never saw, the token
# ---------------------------------------------------------------------------
# The cap is READ from the action that owns it. A number spelled here would be a
# second copy of a fact the code could change without this gate noticing.
SMOKE_DECK_CAP="$(php -r 'require "src/init.php";
    echo Modules\Presentations\Interfaces\HTTP\Actions\MarkPresentationImportAction::MAX_BYTES;' 2>/dev/null)"

if [ -z "$SMOKE_DECK_CAP" ]; then
    bad 'the import action did not report the cap it applies'
else
    DECKS_BEFORE="$(dbq DB_PRESENTATIONS 'SELECT COUNT(*) FROM presentations')"

    # One byte over, so the refusal is the cap and not PHP's staging: the file
    # is under `upload_max_filesize` pinned above and the request is far under
    # `post_max_size`, which is what makes this the app's own answer.
    head -c $((SMOKE_DECK_CAP + 1)) /dev/zero | tr '\0' 'a' > "$TMP/over-cap.md"
    status -b "$ADMIN_JAR" -c "$ADMIN_JAR" "$BASE/mark/presentations?locale=sk" > /dev/null
    ADMIN_TOKEN="$(token)"
    got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/import" \
        -F "deck=@$TMP/over-cap.md;filename=over-cap.md" \
        -F "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
    want 'admin POST an upload over the reader cap' 400 "$got"
    body_has 'the refusal names the cap it applied' "larger than $SMOKE_DECK_CAP B"
    want 'the refused upload wrote no deck' "$DECKS_BEFORE" \
        "$(dbq DB_PRESENTATIONS 'SELECT COUNT(*) FROM presentations')"

    # A body over `post_max_size` arrives with no `$_POST` and no `$_FILES`, so
    # the token is missing for a reason the session has nothing to do with. The
    # operator is owed the limit, which is the only evidence left: the length.
    # Measured on this tree 2026-12-07, an 8 MiB + 4 KiB body against an 8 MiB
    # limit, received with an empty superglobal and a Content-Length.
    head -c $((SMOKE_POST_MAX_MB * 1024 * 1024 + 4096)) /dev/zero | tr '\0' 'a' \
        > "$TMP/over-post-max.bin"
    got="$(status -X POST "$BASE/mark/presentations/import" \
        --data-binary "@$TMP/over-post-max.bin" -H 'Content-Type: application/octet-stream')"
    want 'a POST over post_max_size is refused' 403 "$got"
    body_has 'the refusal names post_max_size, not the token' 'post_max_size'
fi

# The same middleware's other answer, and the one every existing integration
# reads: a token that arrived and is wrong. The WHOLE body is the assertion, not
# a substring, because the limit branch above keys on `Content-Length` alone and
# a request this small is the case where that branch must not fire. A wrong
# token that went unexplained, or that borrowed the limit's explanation, would
# change the meaning of a refusal the tree already treats as settled.
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/presentations/import" \
    --data-urlencode 'deck=nothing' \
    --data-urlencode '_token=not-the-session-token' -H "Origin: $BASE")"
want 'admin POST /mark/presentations/import with a wrong token' 403 "$got"
want 'the wrong token gets the sentence it always got' \
    'CSRF token validation failed' "$(cat "$TMP/last.out")"
if grep -qF 'post_max_size' "$TMP/last.out"; then
    bad 'a wrong token was explained as a body limit'
else
    ok 'a wrong token is not explained as a body limit'
fi

# ---------------------------------------------------------------------------
# Content: a PAGE, the same way — and then the tree is put back
# ---------------------------------------------------------------------------
PAGE="smoke-page-$RAND"
check 'admin GET /mark/pages' '/mark/pages' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/pages/create?locale=sk" \
    --data-urlencode "title=Smoke page $RAND" \
    --data-urlencode "slug=$PAGE" \
    --data-urlencode 'body=A page written by the admin smoke gate.' \
    --data-urlencode 'published=1' --data-urlencode 'locale=sk_SK' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/pages/create' 302 "$got"

if find storage -name "$PAGE.md" | grep -q .; then ok 'the page file exists'; else bad 'no page file was written'; fi
check 'the published page is served' "/$PAGE" 200
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/pages/$PAGE/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/pages/{slug}/delete' 302 "$got"
if find storage -name "$PAGE.md" | grep -q .; then bad 'the page file survived the delete'; else ok 'the page file is gone'; fi
check 'the deleted page is 404' "/$PAGE" 404

# ---------------------------------------------------------------------------
# Forms: a definition created in the panel, embedded in a page, submitted
# through the public endpoint, read back in the inbox, then removed again.
# ---------------------------------------------------------------------------
FORM="smoke-form-$RAND"
FPAGE="smoke-form-page-$RAND"

check 'admin GET /mark/forms' '/mark/forms' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/forms/create?locale=sk" \
    --data-urlencode "title=Smoke form $RAND" \
    --data-urlencode "slug=$FORM" \
    --data-urlencode 'intro=Written by the admin smoke gate.' \
    --data-urlencode 'published=1' \
    --data-urlencode 'locale=sk_SK' \
    --data-urlencode 'fields[0][key]=name' \
    --data-urlencode 'fields[0][label]=Your name' \
    --data-urlencode 'fields[0][type]=text' \
    --data-urlencode 'fields[0][required]=1' \
    --data-urlencode 'fields[0][max]=120' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/forms/create' 302 "$got"

row="$(dbq DB_FORMS "SELECT COUNT(*) FROM forms WHERE slug = '$FORM'")"
want 'the form definition row exists' 1 "$row"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/pages/create?locale=sk" \
    --data-urlencode "title=Form page $RAND" \
    --data-urlencode "slug=$FPAGE" \
    --data-urlencode 'body=Contact us below.' \
    --data-urlencode "form=$FORM" \
    --data-urlencode 'published=1' --data-urlencode 'locale=sk_SK' \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/pages/create with a form slug' 302 "$got"

# The reader's browser: its own jar, and the token the page itself rendered.
# The jar is on the RENDER too, so the token the reader posts belongs to the
# session that received it — a page fetched without its jar carries a token
# whose session cookie is gone, and CsrfMiddleware answers 403.
check 'the page with the embedded form is served' "/$FPAGE" 200 \
    -b "$TMP/public.jar" -c "$TMP/public.jar"
PUBLIC_TOKEN="$(token)"

if grep -q -- '-form__form' "$TMP/last.out"; then
    ok 'the page carries the theme-prefixed form markup'
else
    bad 'the form markup is missing from the page'
fi

if grep -q "Smoke form $RAND" "$TMP/last.out"; then
    ok 'the page carries the definition title'
else
    bad 'the definition title is missing from the page'
fi

got="$(status -c "$TMP/public.jar" -b "$TMP/public.jar" -X POST "$BASE/forms/$FORM" \
    --data-urlencode 'name=Smoke reader' \
    --data-urlencode "form_return=/$FPAGE" \
    --data-urlencode "_token=$PUBLIC_TOKEN" -H "Origin: $BASE")"
want 'public POST /forms/{slug}' 302 "$got"

stored="$(dbq DB_FORMS "SELECT COUNT(*) FROM form_submissions WHERE form_slug = '$FORM'")"
want 'the submission row is stored' 1 "$stored"

check 'the page with the confirmation is served' "/$FPAGE?form-sent=1" 200
# The block, not its words: the public chrome follows the page's locale, so
# the sentence here is Slovak and an English probe would fail a working page.
if grep -q 'form__thanks' "$TMP/last.out"; then
    ok 'the confirmation is painted after the redirect'
else
    bad 'the confirmation is missing after the redirect'
fi

check 'admin GET /mark/forms/{slug}/submissions' "/mark/forms/$FORM/submissions?locale=sk" 200 \
    -b "$ADMIN_JAR" -c "$ADMIN_JAR"
if grep -q 'Smoke reader' "$TMP/last.out"; then
    ok 'the inbox lists the submission'
else
    bad 'the submission is missing from the inbox'
fi

ADMIN_TOKEN="$(token)"
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/forms/$FORM/delete?locale=sk" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/forms/{slug}/delete' 302 "$got"

gone="$(dbq DB_FORMS "SELECT COUNT(*) FROM forms WHERE slug = '$FORM'")"
want 'the deleted definition row is gone' 0 "$gone"
left="$(dbq DB_FORMS "SELECT COUNT(*) FROM form_submissions WHERE form_slug = '$FORM'")"
want 'the deleted definition took its submissions' 0 "$left"

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/pages/$FPAGE/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/pages/{slug}/delete (form page)' 302 "$got"
if find storage -name "$FPAGE.md" | grep -q .; then bad 'the form page file survived the delete'; else ok 'the form page file is gone'; fi

tree_files > "$TMP/tree-after.txt"
if diff -q "$TMP/tree-before.txt" "$TMP/tree-after.txt" > /dev/null; then
    ok 'the checkout storage came back exactly as it was'
else
    diff "$TMP/tree-before.txt" "$TMP/tree-after.txt" | head -10
    bad 'the content flows left files behind in the checkout storage'
fi

# ---------------------------------------------------------------------------
# The WORKER side. Two queues are exercised here: the outbox, whose drain runs
# at the end of every request above, and the Queue module's own worker over a
# job nobody can route.
# ---------------------------------------------------------------------------
# Delivery is the assertion, not the row count. Every security event recorded
# above has to have been consumed by the end-of-request drain, and the audit row
# is the proof: the handler that consumes exactly those events IS the audit
# writer (registered in the HTTP composition root, `src/http.php`).
pending="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE status = 'pending'")"
want 'outbox messages left pending' 0 "$pending"

queued_failed="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE status = 'failed'")"
want 'outbox messages failed' 0 "$queued_failed"

delivered="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE status = 'processed' AND processed_at IS NOT NULL")"
want_at_least 'outbox messages delivered' 4 "$delivered"

audited="$(dbq DB_AUDIT "SELECT COUNT(*) FROM audit_log WHERE action LIKE 'security.%'")"
want_at_least 'security events that became audit rows' 4 "$audited"

# The MIDDLEWARE refusal's delivery, asserted by name. The suite makes this claim
# against the classes; this is the same claim against a booted server, and the row
# has to name the path the author was refused.
middleware_row="$(dbq DB_AUDIT "SELECT COUNT(*) FROM audit_log WHERE action = 'security.authz.denied' AND target = '/mark/users'")"
want_at_least 'the refused /mark/users path became an audit row' 1 "$middleware_row"

# The same delivery for the path the sidebar hid. `settings.manage` in the
# detail is the point, not decoration: the middleware records the REQUIRED
# permission, and the literal `no-policy` is what it writes when the path is
# missing from MarkRoutePolicy instead. Those two refusals look identical to the
# client, and the audit row is where an investigation tells them apart —
# "the author lacks the permission" versus "the route table does not cover the
# path". A 403 with the wrong line here would send that investigation after the
# wrong fix.
rest_row="$(dbq DB_AUDIT "SELECT COUNT(*) FROM audit_log WHERE action = 'security.authz.denied' AND target = '/mark/rest' AND detail LIKE '%needs settings.manage%'")"
want_at_least 'the refused /mark/rest path became an audit row naming settings.manage' 1 "$rest_row"

# And nothing may sit under the bare name that no handler claims — the precise
# shape of the defect this section keeps closed. (Other event types are legitimate
# here: the content section publishes an article, so `blog.article.published`
# belongs in this table.)
unclaimed="$(dbq DB_OUTBOX "SELECT COUNT(*) FROM outbox_messages WHERE event_type = 'authz.denied'")"
want 'no event parked under a type no handler claims' 0 "$unclaimed"

# The operator's own worker command. The shipped timetable is stateless cron
# (`*/5` matches, at most, one minute in five), so what is asserted is that it
# runs clean against this queue and reports its outcome — the delivery itself is
# asserted above, where it is deterministic instead of minute-dependent.
#
# ORDERING IS LOAD-BEARING, and this is the line that has to say so. Since
# Boot 31 the timetable also carries `queue:work`
# (`SchedulerServices::withQueueWork`), so `schedule:run` DRAINS THE QUEUE. It
# is green below because nothing has been pushed yet — the first push is the
# unroutable job below, and it is worked explicitly so its exit code can be
# asserted separately. Move a push above this block and `schedule:run` starts
# exiting 1 on a poison job, and the gate fails here rather than where the push
# actually belongs.
if php bin/nativa schedule:run > "$TMP/schedule.log" 2>&1; then
    ok 'bin/nativa schedule:run exits 0'
else
    cat "$TMP/schedule.log"
    bad 'bin/nativa schedule:run failed'
fi

if grep -q 'scheduled task' "$TMP/schedule.log"; then
    ok 'schedule:run reported its outcome'
else
    cat "$TMP/schedule.log"
    bad 'schedule:run printed no outcome line'
fi

# A handler that throws while attempts remain is a RETRY, not a failure. The
# worker must say so: the row goes back with a BACKOFF, so it drops out of the
# batch, and the run stays green. A worker that reddened every minute for a
# retry would be a worker whose "1" means nothing — and with the release writing
# `available_at = now` (no backoff) that was not hypothetical: one `queue:work`
# call burned all three attempts and parked the row.
RETRY_JOB="$(php <<'PHP'
<?php
require 'src/init.php';

echo \Modules\Queue\Interfaces\HTTP\QueueServices::queue()->push(
    'smoke.retryable',
    ['from' => 'mark-smoke'],
    maxAttempts: 3,
);
PHP
)"

if php bin/nativa queue:work > "$TMP/queue-retry.log" 2>&1; then
    ok 'bin/nativa queue:work exits 0 on a job it will retry'
else
    cat "$TMP/queue-retry.log"
    bad 'bin/nativa queue:work reddened the run for a retry'
fi

retry_state="$(dbq DB_QUEUE "SELECT attempts || '/' || (reserved_at IS NULL) FROM jobs WHERE id = '$RETRY_JOB'")"
want 'the retried job is queued again, released, one attempt spent' '1/1' "$retry_state"

retry_future="$(dbq DB_QUEUE "SELECT (available_at > datetime('now')) FROM jobs WHERE id = '$RETRY_JOB'")"
want 'its next attempt is in the future' 1 "$retry_future"

# The queue's own operator command, on the path a cron takes: an empty queue
# must exit 0 and report zeroes. A worker that reddened every tick because it
# had nothing to do is a worker whose "1" means nothing, and this is the line
# that says so.
if php bin/nativa queue:work > "$TMP/queue-empty.log" 2>&1; then
    ok 'bin/nativa queue:work exits 0 on an empty queue'
else
    cat "$TMP/queue-empty.log"
    bad 'bin/nativa queue:work failed on an empty queue'
fi

if grep -q 'processed=0 failed=0' "$TMP/queue-empty.log"; then
    ok 'bin/nativa queue:work reports its counts'
else
    cat "$TMP/queue-empty.log"
    bad 'bin/nativa queue:work printed no counts'
fi

# The Queue module's worker. This tree ships no producer (measured: `push()` has
# no call site outside the module's own tests), so the job is pushed through the
# module's own API — the way the seed block above builds its accounts — and then
# worked by the OPERATOR'S COMMAND, not by an inline heredoc: a gate that proves
# the worker by calling the module's API proves a worker nobody can put in
# crontab. The handler is deliberately unregistered, so the job travels the real
# failure path: UnknownHandlerException → `failed_jobs` with the error, where
# the panel retries it.
QUEUE_JOB="$(php <<'PHP'
<?php
require 'src/init.php';

echo \Modules\Queue\Interfaces\HTTP\QueueServices::queue()->push(
    'smoke.unregistered',
    ['from' => 'mark-smoke'],
    maxAttempts: 1,
);
PHP
)"

if php bin/nativa queue:work > "$TMP/queue-work.log" 2>&1; then
    cat "$TMP/queue-work.log"
    bad 'bin/nativa queue:work exited 0 with an unroutable job in the queue'
else
    ok 'bin/nativa queue:work exits 1 on a parked job'
fi

if grep -q 'failed=1' "$TMP/queue-work.log"; then
    ok 'bin/nativa queue:work counts the parked job'
else
    cat "$TMP/queue-work.log"
    bad 'bin/nativa queue:work reported no failure for a job it could not route'
fi

parked="$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs WHERE id = '$QUEUE_JOB'")"
want 'the unroutable job is parked in failed_jobs' 1 "$parked"

check 'admin GET /mark/queue' '/mark/queue' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"
ADMIN_TOKEN="$(token)"

if grep -q 'smoke.unregistered' "$TMP/last.out"; then
    ok 'the panel lists the failed job'
else
    bad 'the panel does not list the failed job'
fi

# Retry is the reversible half: the row leaves failed_jobs and is queued again
# under its own id (failed_jobs carries no max_attempts, so a retried job gets
# the default — documented in DatabaseQueue, not hidden).
got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/queue/failed/$QUEUE_JOB/retry" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/queue/failed/{id}/retry' 302 "$got"

requeued="$(dbq DB_QUEUE "SELECT COUNT(*) FROM jobs WHERE id = '$QUEUE_JOB'")"
want 'the retried job is queued again' 1 "$requeued"

left_failed="$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs WHERE id = '$QUEUE_JOB'")"
want 'the retried job left failed_jobs' 0 "$left_failed"

# ---------------------------------------------------------------------------
# RETENTION — `queue:prune`, the command `failed_jobs` never had.
#
# Measured 2026-10-16: four parked rows spanning two hours to a year all
# survived a worker run, and DatabaseQueue had no prune/clean/purge/expire
# method at all — the only removal was an operator clicking "drop this job",
# so the table could only ever grow.
#
# The module tests cover `DatabaseQueue`, not this script. If the dispatch case
# in bin/nativa went away, every one of them would still pass, which is why the
# operator's own command is asserted HERE rather than left to the suite.
# ---------------------------------------------------------------------------
OLD_JOB="smoke-stale-$RANDOM"
FRESH_JOB="smoke-fresh-$RANDOM"

# failed_at is the retention clock, so if this went wrong the backdated rows
# would become the OLDEST rows in the table and every count below would read as
# if retention had removed far more than it did. Emptied first, deliberately.
db_exec DB_QUEUE "DELETE FROM failed_jobs"

db_exec DB_QUEUE "INSERT INTO failed_jobs (id, queue, handler, payload, attempts, failed_at, error)
    VALUES ('$OLD_JOB', 'default', 'smoke.stale', '{}', 3, datetime('now', '-400 days'), 'smoke: backdated'),
           ('$FRESH_JOB', 'default', 'smoke.fresh', '{}', 3, datetime('now', '-2 hours'), 'smoke: recent')"

want 'two jobs are parked for the retention checks' 2 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs")"

if php bin/nativa queue:prune --dry-run > "$TMP/prune-dry.log" 2>&1; then
    ok 'bin/nativa queue:prune --dry-run exits 0'
else
    cat "$TMP/prune-dry.log"
    bad 'bin/nativa queue:prune --dry-run failed'
fi

# The preview has to be honest about WHICH rows, or it is decoration: the fresh
# row is two hours old and must not appear in a 30-day prune.
if grep -q '1 failed job(s) older than 30 days would be removed' "$TMP/prune-dry.log"; then
    ok 'the preview counts only the stale job'
else
    cat "$TMP/prune-dry.log"
    bad 'the preview did not report exactly the stale job'
fi

want 'the dry run deleted nothing' 2 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs WHERE id IN ('$OLD_JOB', '$FRESH_JOB')")"

if php bin/nativa queue:prune > "$TMP/prune.log" 2>&1; then
    ok 'bin/nativa queue:prune exits 0'
else
    cat "$TMP/prune.log"
    bad 'bin/nativa queue:prune failed'
fi

want 'the stale job is pruned' 0 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs WHERE id = '$OLD_JOB'")"

want 'the recent job is kept' 1 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs WHERE id = '$FRESH_JOB'")"

# A destructive command that empties an operator's work queue has to refuse a
# malformed interval rather than compare against "now" and remove everything.
if php bin/nativa queue:prune --interval=" " > "$TMP/prune-bad.log" 2>&1; then
    bad 'queue:prune accepted an empty interval'
else
    ok 'queue:prune refuses an empty interval'
fi

got="$(status -b "$ADMIN_JAR" -c "$ADMIN_JAR" -X POST "$BASE/mark/queue/$QUEUE_JOB/delete" \
    --data-urlencode "_token=$ADMIN_TOKEN" -H "Origin: $BASE")"
want 'admin POST /mark/queue/{id}/delete' 302 "$got"

dropped="$(dbq DB_QUEUE "SELECT COUNT(*) FROM jobs WHERE id = '$QUEUE_JOB'")"
want 'the dropped job row is gone' 0 "$dropped"

# Both state changes are audit rows with an actor — the panel's write path, not
# just the row it moved.
queue_audited="$(dbq DB_AUDIT "SELECT COUNT(*) FROM audit_log WHERE action LIKE 'queue.%'")"
want_at_least 'audit rows for the queue state changes' 2 "$queue_audited"

check 'admin GET /mark/outbox' '/mark/outbox' 200 -b "$ADMIN_JAR" -c "$ADMIN_JAR"

# The freshness job is what the retention checks deliberately did NOT remove.
# Emptying it here is what makes the command's own output above falsifiable —
# an age wrongly stored would have pruned it and the "kept" assertion would
# never have run.
db_exec DB_QUEUE "DELETE FROM failed_jobs"
want 'the retention checks left no failed job behind' 0 \
    "$(dbq DB_QUEUE "SELECT COUNT(*) FROM failed_jobs")"

# ---------------------------------------------------------------------------
# Nothing fatal behind it all
# ---------------------------------------------------------------------------
if grep -E 'PHP Fatal|\[KERNEL\] Error|Uncaught' "$TMP/server.log" | head -5 | grep -q .; then
    grep -E 'PHP Fatal|\[KERNEL\] Error|Uncaught' "$TMP/server.log" | head -5
    bad "the server log carries a fatal"
else
    ok "no fatal / kernel error in the server log"
fi

echo
if [ "$FAILED" -eq 0 ]; then
    echo "mark-smoke: all checks passed"
else
    echo "mark-smoke: FAILURES present"
fi

exit "$FAILED"
