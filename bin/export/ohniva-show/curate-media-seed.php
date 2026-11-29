#!/usr/bin/env php
<?php

declare(strict_types = 1);

/*
 * curate-media-seed.php: keep only the gallery tables in a media snapshot.
 *
 * `db:import --force` deletes the target rows of every table the manifest
 * lists. A full media export therefore carries `assets`, `media_folders` and
 * `media_tags` with zero rows, and importing it erases a site's media library
 * even though the files stay on disk. Measured on 2026-11-29 against the real
 * DatabaseTransfer: two assets before the import, zero after.
 *
 * The ohniva-show seed owns galleries, not the library, so this tool slices
 * `media.ndjson` by the manifest's own row counts and keeps only
 * `media_galleries` and `media_gallery_items`. The importer then deletes and
 * writes only those two tables, and every other media table is untouched.
 *
 * Why a tool and not a hand-edited manifest: the seed is generated, and a
 * maintainer who regenerates it from a full export would otherwise silently
 * bring the deletion back. This is the only documented path from a full
 * snapshot to the committed seed, and it refuses a snapshot that does not hold
 * both gallery tables.
 *
 * Usage:
 *   php bin/export/ohniva-show/curate-media-seed.php --snapshot=<dir>
 *
 * The snapshot is rewritten in place: `media.ndjson` and `manifest.json` only.
 * Other database entries and their files are copied through untouched.
 */

/**
 * @return never
 */
function fail(string $message): void
{
    fwrite(STDERR, 'curate-media-seed: ' . $message . PHP_EOL);
    exit(1);
}

/**
 * @param list<string> $argv
 */
function snapshotOption(array $argv): string
{
    $snapshot = '';

    foreach ($argv as $argument) {
        if ('--help' === $argument || '-h' === $argument) {
            fwrite(STDOUT, "Usage: php bin/export/ohniva-show/curate-media-seed.php --snapshot=<dir>\n");
            exit(0);
        }

        if (str_starts_with($argument, '--snapshot=')) {
            $snapshot = substr($argument, strlen('--snapshot='));
        }
    }

    if ('' === $snapshot) {
        fail('--snapshot=<dir> is required.');
    }

    if (!is_dir($snapshot)) {
        fail('not a directory: ' . $snapshot);
    }

    return rtrim($snapshot, '/');
}

/**
 * @param list<string> $keep
 *
 * @return array{manifest: array<string, mixed>, media: array<string, mixed>, lines: list<string>}
 */
function readSnapshot(string $snapshot, array $keep): array
{
    $manifestPath = $snapshot . '/manifest.json';

    if (!is_file($manifestPath)) {
        fail('no manifest.json in ' . $snapshot);
    }

    $raw = file_get_contents($manifestPath);

    if (false === $raw) {
        fail('cannot read ' . $manifestPath);
    }

    $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($manifest) || 1 !== ($manifest['format'] ?? null)) {
        fail('manifest.json has an unsupported format.');
    }

    $databases = $manifest['databases'] ?? null;

    if (!is_array($databases)) {
        fail('manifest.json has no database list.');
    }

    $media = null;

    foreach ($databases as $entry) {
        if (is_array($entry) && 'media' === ($entry['name'] ?? null)) {
            $media = $entry;

            break;
        }
    }

    if (null === $media) {
        fail('the snapshot has no media database.');
    }

    $file = $media['file'] ?? null;
    $hash = $media['sha256'] ?? null;
    $tables = $media['tables'] ?? null;

    if (!is_string($file) || basename($file) !== $file || !is_string($hash) || !is_array($tables)) {
        fail('the media entry is incomplete.');
    }

    $path = $snapshot . '/' . $file;

    if (!is_file($path)) {
        fail('the media snapshot file is missing: ' . $path);
    }

    if (hash_file('sha256', $path) !== $hash) {
        fail('the media snapshot file does not match its manifest hash.');
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);

    if (false === $lines) {
        fail('cannot read ' . $path);
    }

    $present = [];
    $expected = 0;
    $offset = 0;

    foreach ($tables as $table) {
        if (!is_array($table)) {
            fail('the media table list is malformed.');
        }

        $name = $table['name'] ?? null;
        $rows = $table['rows'] ?? null;

        if (!is_string($name) || '' === $name || !is_int($rows) || $rows < 0) {
            fail('the media table list is malformed.');
        }

        $present[$name] = true;
        $expected += $rows;
    }

    foreach ($keep as $name) {
        if (!isset($present[$name])) {
            fail('the media snapshot has no ' . $name . ' table.');
        }
    }

    if (count($lines) !== $expected) {
        fail(sprintf(
            'the media file holds %d row(s), the manifest promises %d.',
            count($lines),
            $expected,
        ));
    }

    $kept = [];
    $keptLines = [];

    foreach ($tables as $table) {
        $name = $table['name'];
        $rows = $table['rows'];

        if (in_array($name, $keep, true)) {
            $kept[] = $table;

            for ($index = 0; $index < $rows; $index++) {
                $keptLines[] = $lines[$offset + $index];
            }
        }

        $offset += $rows;
    }

    if ([] === $keptLines) {
        fail('the curated media snapshot would hold no rows.');
    }

    // Rebuild the manifest entry with the kept tables, in their original
    // order, so the importer reads the same table sequence it would have.
    $media['tables'] = $kept;
    $manifest['databases'] = $databases;

    return ['manifest' => $manifest, 'media' => $media, 'lines' => $keptLines];
}

/**
 * @param list<string> $lines
 */
function writeSnapshot(string $snapshot, array $manifest, array $lines): void
{
    $mediaPath = $snapshot . '/media.ndjson';
    $manifestPath = $snapshot . '/manifest.json';

    $mediaTmp = $mediaPath . '.tmp';
    $manifestTmp = $manifestPath . '.tmp';

    $body = implode("\n", $lines) . "\n";

    if (strlen($body) !== file_put_contents($mediaTmp, $body)) {
        fail('cannot write ' . $mediaTmp);
    }

    $encoded = json_encode(
        $manifest,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ) . "\n";

    if (strlen($encoded) !== file_put_contents($manifestTmp, $encoded)) {
        fail('cannot write ' . $manifestTmp);
    }

    if (!rename($mediaTmp, $mediaPath)) {
        fail('cannot replace ' . $mediaPath);
    }

    if (!rename($manifestTmp, $manifestPath)) {
        fail('cannot replace ' . $manifestPath);
    }
}

$snapshot = snapshotOption(array_slice($argv, 1));
$keep = ['media_galleries', 'media_gallery_items'];
$read = readSnapshot($snapshot, $keep);

$media = $read['media'];
$lines = $read['lines'];
$media['sha256'] = hash('sha256', implode("\n", $lines) . "\n");

$databases = $read['manifest']['databases'];

foreach ($databases as $index => $entry) {
    if (is_array($entry) && 'media' === ($entry['name'] ?? null)) {
        $databases[$index] = $media;
    }
}

$read['manifest']['databases'] = $databases;

writeSnapshot($snapshot, $read['manifest'], $lines);

fwrite(STDOUT, sprintf(
    "curate-media-seed: kept %d table(s) and %d row(s) in %s/media.ndjson\n",
    count($media['tables']),
    count($lines),
    $snapshot,
));
