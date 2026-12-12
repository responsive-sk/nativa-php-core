<?php

declare(strict_types = 1);

namespace Modules\Setup\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SetupAbsenceTest — the two artifact rules the wizard depends on.
 *
 * A built artifact is not assembled by a test: `build-dist.sh` needs a network,
 * a lockfile and minutes, and the kernel-only export is a separate profile.
 * So this file reads the rules that produce those trees and the source file
 * they name, which is what a hand edit would break: an export that stops
 * pruning the module, or a build that stops copying it, is caught here before
 * anyone ships it.
 */
final class SetupAbsenceTest extends TestCase
{
    #[Test]
    public function aKernelOnlyTreeHasNoWizard(): void
    {
        $prune = (string) file_get_contents(APP_BASE_PATH . '/bin/export/kernel/prune.txt');

        self::assertMatchesRegularExpression(
            '/^modules\/Setup\s*$/m',
            $prune,
            'the kernel-only export prunes the module, so no /setup route is discovered there.',
        );
        self::assertFileExists(APP_BASE_PATH . '/modules/Setup/Interfaces/HTTP/Actions/SetupAction.php', 'the pruned path names a module that exists.');
    }

    #[Test]
    public function theDistArtifactCarriesTheWizard(): void
    {
        $build = (string) file_get_contents(APP_BASE_PATH . '/bin/build/build-dist.sh');

        self::assertStringContainsString('modules/Setup', $build);
        self::assertStringContainsString(
            '$DIST_DIR/src/Modules/Setup',
            $build,
            'the artifact carries the slice as an installed copy, not as a catalogue entry.',
        );
        self::assertFileExists(
            APP_BASE_PATH . '/modules/Setup/Interfaces/HTTP/Actions/SetupAction.php',
            'the copy names a file that exists in the source tree.',
        );
    }
}
