<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\ToolingFs;

/**
 * `copyTree()` is the one copy every install and reinstall goes through, so
 * this pins the two properties a plain `copy()` loop gets wrong: a file keeps
 * its mode, and a symlink is moved as a link instead of being followed.
 *
 * Every fixture lives under the system temp directory: none of these tests
 * touches the install's module tree or its storage.
 */
final class ModuleCopyTreeTest extends TestCase
{
    private string $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->work = sys_get_temp_dir() . '/module-copy-' . bin2hex(random_bytes(6));

        if (!mkdir($this->work . '/src', 0o775, true) && !is_dir($this->work . '/src')) {
            throw new RuntimeException('Cannot create the copy fixture: ' . $this->work);
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->work)) {
            ModuleInstaller::deleteTree($this->work);
        }

        parent::tearDown();
    }

    #[Test]
    public function aFileKeepsItsExecutableMode(): void
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Windows does not carry a POSIX mode through chmod.');
        }

        $source = $this->work . '/src/tool.sh';
        file_put_contents($source, "#!/bin/sh\necho hi\n");

        if (!chmod($source, 0o755)) {
            throw new RuntimeException('Cannot set the fixture mode: ' . $source);
        }

        ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');

        $installed = $this->work . '/out/tool.sh';

        $this->assertFileExists($installed);
        $this->assertSame(0o755, fileperms($installed) & 0o777, 'copyTree must not lose the executable bit to the umask.');
    }

    #[Test]
    public function anInternalDirectorySymlinkIsCopiedAsALink(): void
    {
        if (!mkdir($this->work . '/src/assets', 0o775, true)) {
            throw new RuntimeException('Cannot create the asset fixture.');
        }

        file_put_contents($this->work . '/src/assets/site.css', "body {}\n");

        if (!@symlink('assets', $this->work . '/src/styles')) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');

        $this->assertTrue(is_link($this->work . '/out/styles'), 'The link must survive as a link.');
        $this->assertSame('assets', readlink($this->work . '/out/styles'));
        $this->assertSame("body {}\n", (string) file_get_contents($this->work . '/out/styles/site.css'));
    }

    #[Test]
    public function anAbsoluteSymlinkIsRefused(): void
    {
        if (!mkdir($this->work . '/outside', 0o775, true)) {
            throw new RuntimeException('Cannot create the outside fixture.');
        }

        file_put_contents($this->work . '/outside/secret.txt', "outside\n");

        if (!@symlink($this->work . '/outside/secret.txt', $this->work . '/src/absolute.txt')) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('absolute symlink');

        ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
    }

    #[Test]
    public function aSymlinkOutsideTheSliceIsRefused(): void
    {
        if (!mkdir($this->work . '/outside', 0o775, true)) {
            throw new RuntimeException('Cannot create the outside fixture.');
        }

        file_put_contents($this->work . '/outside/secret.txt', "outside\n");

        if (!@symlink('../outside/secret.txt', $this->work . '/src/escape.txt')) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('outside the slice');

        ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
    }

    #[Test]
    public function aMissingSourceIsRefusedAfterCreatingTheDestination(): void
    {
        try {
            ModuleInstaller::copyTree($this->work . '/missing', $this->work . '/out');
            self::fail('A missing source tree must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot read the source tree', $e->getMessage());
        }

        $this->assertDirectoryExists($this->work . '/out');
    }

    #[Test]
    public function aDestinationUnderAFileIsRefused(): void
    {
        file_put_contents($this->work . '/blocker', 'x');

        try {
            ModuleInstaller::copyTree($this->work . '/src', $this->work . '/blocker/out');
            self::fail('A destination under a file must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot create directory', $e->getMessage());
        }
    }

    #[Test]
    public function aNestedFileWhereADirectoryBelongsIsRefused(): void
    {
        mkdir($this->work . '/src/assets', 0o775, true);
        file_put_contents($this->work . '/src/assets/site.css', "body {}\n");
        mkdir($this->work . '/out', 0o775, true);
        file_put_contents($this->work . '/out/assets', 'blocked');

        try {
            ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
            self::fail('A file where a directory belongs must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot create directory', $e->getMessage());
        }
    }

    #[Test]
    public function aFileWhereADirectoryBelongsIsRefused(): void
    {
        file_put_contents($this->work . '/src/file.txt', "body\n");
        mkdir($this->work . '/out/file.txt', 0o775, true);

        try {
            ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
            self::fail('A directory where a file belongs must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot copy', $e->getMessage());
        }
    }

    #[Test]
    public function aSymlinkWhoseDestinationExistsIsRefused(): void
    {
        file_put_contents($this->work . '/src/target.txt', "body\n");

        if (!@symlink('target.txt', $this->work . '/src/link.txt')) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        mkdir($this->work . '/out/link.txt', 0o775, true);

        try {
            ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
            self::fail('A symlink whose destination exists must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot create the symlink', $e->getMessage());
        }
    }

    #[Test]
    public function removeTreeRefusesAMissingPath(): void
    {
        try {
            ModuleInstaller::removeTree($this->work . '/missing');
            self::fail('Removing a missing tree must be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot move', $e->getMessage());
        }
    }

    #[Test]
    public function deleteTreeRefusesWhenTheParentDirectoryIsNotWritable(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        if ('\\' === DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Windows does not enforce directory write bits.');
        }

        $parent = $this->work . '/parent';
        mkdir($parent . '/tree', 0o775, true);
        chmod($parent, 0o555);

        try {
            ModuleInstaller::deleteTree($parent . '/tree');
            self::fail('A read-only parent directory must block the final rmdir.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot remove directory', $e->getMessage());
        } finally {
            chmod($parent, 0o775);
        }
    }

    #[Test]
    public function copyLinkRefusesAPathThatIsNotASymlink(): void
    {
        $plain = $this->work . '/src/plain.txt';
        file_put_contents($plain, "plain\n");
        $copyLink = new \ReflectionMethod(ModuleInstaller::class, 'copyLink');
        set_error_handler(static fn (): bool => true);

        try {
            try {
                $copyLink->invoke(null, $plain, $this->work . '/out/plain.txt', $this->work . '/src');
                self::fail('A non-symlink path must refuse the link copy.');
            } catch (RuntimeException $e) {
                self::assertStringContainsString('Cannot read the symlink', $e->getMessage());
            }
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function copyTreeReportsAFileModeFailure(): void
    {
        file_put_contents($this->work . '/src/file.txt', "body\n");
        $target = $this->work . '/out/file.txt';

        try {
            ToolingFs::with(
                'chmod',
                static fn (string $path, int $mode): bool => $path === $target ? false : \chmod($path, $mode),
                fn () => ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out'),
            );
            self::fail('A mode failure on a copied file must be reported.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot set the mode of ' . $target . '.', $e->getMessage());
        }
    }

    #[Test]
    public function copyTreeReportsADirectoryModeFailure(): void
    {
        mkdir($this->work . '/src/assets', 0o775, true);
        file_put_contents($this->work . '/src/assets/site.css', "body {}\n");
        $target = $this->work . '/out/assets';

        try {
            ToolingFs::with(
                'chmod',
                static fn (string $path, int $mode): bool => $path === $target ? false : \chmod($path, $mode),
                fn () => ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out'),
            );
            self::fail('A mode failure on a copied directory must be reported.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cannot set the mode of ' . $target . '.', $e->getMessage());
        }
    }

    #[Test]
    public function aDanglingSymlinkIsRefused(): void
    {
        if (!@symlink('../missing/Target.php', $this->work . '/src/broken.php')) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dangling symlink');

        ModuleInstaller::copyTree($this->work . '/src', $this->work . '/out');
    }
}
