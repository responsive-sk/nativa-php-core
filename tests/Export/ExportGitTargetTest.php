<?php

declare(strict_types = 1);

namespace Tests\Export;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ExportGitTargetTest — `--force` replaces the tree, never the history.
 *
 * The exporter deletes its target before it extracts, so a target that is a
 * checkout used to come back as a plain tree with the repository gone. The
 * operator's remedy was to export somewhere else and copy the bytes in, which
 * is the round trip this test makes unnecessary: it exports over a real
 * checkout and asserts that the tree is replaced while `.git` and the commit
 * stay.
 *
 * The export is read from `HEAD`, so this is a source-tree test. A generated
 * tree prunes `bin/export` and carries no `.git`; there it skips instead of
 * failing on a subject the export deliberately does not ship.
 *
 * @internal
 *
 * @coversNothing
 */
final class ExportGitTargetTest extends TestCase
{
    private string $target = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(self::root() . '/bin/export') || !is_dir(self::root() . '/.git')) {
            self::markTestSkipped(
                'The export profiles are source-only: this tree prunes bin/export and has no HEAD to export.',
            );
        }

        $this->target = sys_get_temp_dir() . '/nativa-export-git-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->target, 0o777, true), 'Could not create the export target.');

        $this->git('init -q');
        $this->git('config user.email export-test@example.test');
        $this->git('config user.name Export');
        file_put_contents($this->target . '/operator-note.txt', "a file the export must replace\n");
        $this->git('add operator-note.txt');
        $this->git('commit -q -m "operator commit"');
    }

    protected function tearDown(): void
    {
        if ($this->target !== '') {
            exec('rm -rf ' . escapeshellarg($this->target));
        }

        parent::tearDown();
    }

    #[Test]
    public function replacingACheckoutKeepsItsRuntimeState(): void
    {
        $runtime = [
            'storage/data/forms.db' => "form rows\n",
            'storage/logs/app.log' => "a log line\n",
            'storage/cache/page.bin' => "a cached page\n",
            'storage/sessions/session1' => "a session\n",
            'storage/uploads/photo.jpg' => "a photo\n",
        ];

        foreach ($runtime as $path => $contents) {
            $directory = dirname($this->target . '/' . $path);
            self::assertTrue(mkdir($directory, 0o777, true) || is_dir($directory));
            file_put_contents($this->target . '/' . $path, $contents);
        }

        $command = escapeshellarg(self::root() . '/bin/build/export-core.sh')
            . ' --profile ' . escapeshellarg('bin/export/core')
            . ' --to ' . escapeshellarg($this->target)
            . ' --force 2>&1';

        exec($command, $output, $exit);

        self::assertSame(0, $exit, "The export failed:\n" . implode("\n", $output));

        foreach ($runtime as $path => $contents) {
            self::assertFileExists($this->target . '/' . $path, "The export dropped {$path}.");
            self::assertSame($contents, file_get_contents($this->target . '/' . $path), "{$path} changed.");
        }

        self::assertFileExists(
            $this->target . '/storage/data/.gitkeep',
            'The export did not keep the placeholders the archive carries.',
        );
    }

    #[Test]
    public function replacingACheckoutKeepsItsRepositoryAndCommit(): void
    {
        $head = $this->git('rev-parse HEAD');

        $command = escapeshellarg(self::root() . '/bin/build/export-core.sh')
            . ' --profile ' . escapeshellarg('bin/export/core')
            . ' --to ' . escapeshellarg($this->target)
            . ' --force 2>&1';

        exec($command, $output, $exit);

        self::assertSame(0, $exit, "The export failed:\n" . implode("\n", $output));
        self::assertDirectoryExists($this->target . '/.git', 'The export removed the target repository.');
        self::assertSame($head, $this->git('rev-parse HEAD'), 'The export rewrote the target history.');
        self::assertFileDoesNotExist(
            $this->target . '/operator-note.txt',
            'The export left a file the replaced tree owned.',
        );
        self::assertFileExists(
            $this->target . '/' . self::marker(),
            'The export did not write its marker into the checkout.',
        );
    }

    private function git(string $arguments): string
    {
        $command = 'git -C ' . escapeshellarg($this->target) . ' ' . $arguments . ' 2>&1';
        exec($command, $output, $exit);

        self::assertSame(0, $exit, "git {$arguments} failed:\n" . implode("\n", $output));

        return trim(implode("\n", $output));
    }

    private static function marker(): string
    {
        $profile = file_get_contents(self::root() . '/bin/export/core/profile.json');

        if (!is_string($profile)) {
            self::fail('The core profile is unreadable.');
        }

        $data = json_decode($profile, true);

        if (!is_array($data)) {
            self::fail('The core profile is not JSON.');
        }

        $marker = $data['marker'] ?? null;

        if (!is_string($marker)) {
            self::fail('The core profile names no marker.');
        }

        return $marker;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
