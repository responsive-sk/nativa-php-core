<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleManifest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ModuleManifestTest — the value object's derived answers.
 *
 * The scan owns discovery; this file pins what the manifest computes from its
 * own fields: the SQLite filename, declared dependencies that the scan cannot
 * see, and the closure that combines both without duplicates.
 */
final class ModuleManifestTest extends TestCase
{
    #[Test]
    public function sqliteFileLowercasesTheModuleName(): void
    {
        $manifest = new ModuleManifest('ProbeOne', '/tmp/probe-one');

        self::assertSame('probeone.db', $manifest->sqliteFile());
    }

    #[Test]
    public function aNonListDependsValueDeclaresNothing(): void
    {
        $manifest = new ModuleManifest('ProbeOne', '/tmp/probe-one', extra: ['depends' => 'ProbeTwo']);

        self::assertSame([], $manifest->declaredDependencies());
    }

    #[Test]
    public function declaredDependenciesKeepOnlyNonEmptyStringsUnique(): void
    {
        $manifest = new ModuleManifest('ProbeOne', '/tmp/probe-one', extra: [
            'depends' => ['DepOne', '', 'DepOne', 42, 'DepTwo'],
        ]);

        self::assertSame(['DepOne', 'DepTwo'], $manifest->declaredDependencies());
    }

    #[Test]
    public function closureCombinesScannedAndDeclaredDependenciesWithoutDuplicates(): void
    {
        $manifest = new ModuleManifest(
            'ProbeTwo',
            '/tmp/blog',
            dependencies: ['DepOne', 'DepThree'],
            extra: ['depends' => ['DepOne', 'DepFour']],
        );

        self::assertSame(['DepOne', 'DepThree', 'DepFour'], $manifest->closure());
    }
}
