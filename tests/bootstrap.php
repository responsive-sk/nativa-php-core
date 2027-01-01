<?php

declare(strict_types = 1);

/*
 * tests/bootstrap.php — the harness boots the REAL kernel init, not a
 * fixture. A fixture init that drifts from src/init.php is exactly the
 * staleness this harness exists to catch: what the tests dispatch through
 * is what :8000 serves.
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/init.php';

/*
 * FileSessionHandler calls ini_get() in its namespace. Load the proxy before
 * the first test so the engine's function cache binds to it from the start;
 * outside an override it delegates to the real ini_get() unchanged.
 */
require_once __DIR__ . '/Support/Fakes/SessionIni.php';

/*
 * CsrfMiddleware reads post_max_size in its own namespace. Load its proxy
 * before the first test for the same reason as SessionIni above.
 */
require_once __DIR__ . '/Support/Fakes/MiddlewareIni.php';

/*
 * The Core coverage seams bind glob(), session_name() and preg_replace() in
 * their namespaces. Load them before the first test for the same reason;
 * each delegates to the real function when no override is active.
 */
require_once __DIR__ . '/Support/Fakes/CoreGlob.php';
require_once __DIR__ . '/Support/Fakes/KernelSessionName.php';
require_once __DIR__ . '/Support/Fakes/InlineCssPreg.php';

/*
 * The Tooling coverage seams bind the filesystem and curl calls in the Tooling
 * namespace. They load before the first test for the same reason; each
 * delegates to the real function when no override is active.
 */
require_once __DIR__ . '/Support/Fakes/ToolingFs.php';
require_once __DIR__ . '/Support/Fakes/ToolingCurl.php';

/*
 * The run may not write the install's own storage. The suite gives every test
 * that needs a database a temporary one; a test that skipped that is a write
 * the operator keeps, so the snapshot is taken here and the difference fails
 * the process at shutdown. `logs` and `sessions` are left out on purpose:
 * both move during an ordinary request (see Tests\Support\OperatorState).
 *
 * The test name comes from OperatorStateExtension, which `phpunit.xml`
 * registers: the shutdown function runs after the runner, when only that
 * subscriber still knows which test was last prepared.
 */
\Tests\Support\OperatorState::watch();

register_shutdown_function(static function (): void {
    $changes = \Tests\Support\OperatorState::leaked();

    if ([] === $changes) {
        return;
    }

    $test = \Tests\Support\OperatorState::current();

    fwrite(STDERR, "\nOperator state changed during the test run:\n  "
        . implode("\n  ", $changes)
        . (null === $test ? '' : "\nLast test started: " . $test)
        . "\nA test wrote the install's storage; give it a temporary database"
        . " (Tests\Support\SqliteDatabase) or remove its write.\n\n");

    exit(1);
});
