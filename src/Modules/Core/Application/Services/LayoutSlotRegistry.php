<?php

declare(strict_types = 1);

namespace Modules\Core\Application\Services;

use Modules\Core\Domain\Contracts\LayoutSlotProvider;
use Modules\Core\Domain\LayoutSlot;
use Modules\Core\Domain\PageSurface;
use Modules\Core\Infrastructure\Attributes\AsLayoutSlot;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\LayoutSlotContext;
use ReflectionClass;
use Throwable;

/**
 * LayoutSlotRegistry — which module contributes to which shell slot.
 *
 * Discovery is the text-first scan the other registries use: one narrow glob
 * over installed modules for `Modules/<Name>/Interfaces/HTTP/*LayoutSlot.php`,
 * read the file, skip unless it mentions `AsLayoutSlot`, resolve the namespace
 * and class from declarations only, then load and require the port, the
 * attribute and a zero-argument constructor.
 *
 * A candidate that fails a check or throws while loading is skipped with one
 * bounded log line, so one malformed provider cannot take every page down. A
 * provider that throws from `render()` is not caught: a block that disappears
 * silently is harder to notice than a failing request.
 *
 * Rows sort by priority ascending then class name ascending. Within one slot
 * the matching providers are concatenated unchanged with no separator.
 */
final class LayoutSlotRegistry
{
    /**
     * Every discovered provider, sorted by priority then class name.
     *
     * @var list<array{slot: LayoutSlot, surface: ?string, path: ?string, priority: int, provider: LayoutSlotProvider}>|null
     */
    private static ?array $rows = null;

    /**
     * Render the slots that match one page context.
     *
     * @return array<string, string> slot value to concatenated HTML; absent keys are empty
     */
    public static function renderFor(LayoutSlotContext $context): array
    {
        $html = [];

        foreach (self::all() as $row) {
            if (!self::matches($row, $context)) {
                continue;
            }

            $rendered = $row['provider']->render($context);

            if ('' === $rendered) {
                continue;
            }

            $key = $row['slot']->value;
            $html[$key] = ($html[$key] ?? '') . $rendered;
        }

        return $html;
    }

    /** Reset the cached scan (test isolation). */
    public static function reset(): void
    {
        self::$rows = null;
    }

    /**
     * @return list<array{slot: LayoutSlot, surface: ?string, path: ?string, priority: int, provider: LayoutSlotProvider}>
     */
    private static function all(): array
    {
        if (null !== self::$rows) {
            return self::$rows;
        }

        $found = [];

        foreach (self::files() as $file) {
            $row = self::load($file);

            if (null !== $row) {
                $found[] = $row;
            }
        }

        usort($found, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']
            ?: $a['provider']::class <=> $b['provider']::class);

        return self::$rows = $found;
    }

    /**
     * Candidate files, one narrow glob per installed module.
     *
     * @return list<string>
     */
    private static function files(): array
    {
        $files = glob(AppPaths::instance()->src('Modules') . '/*/Interfaces/HTTP/*LayoutSlot.php');

        return is_array($files) ? $files : [];
    }

    /**
     * @return array{slot: LayoutSlot, surface: ?string, path: ?string, priority: int, provider: LayoutSlotProvider}|null
     */
    private static function load(string $file): ?array
    {
        $subject = $file;

        try {
            $content = file_get_contents($file);

            if (!is_string($content) || !str_contains($content, 'AsLayoutSlot')) {
                return null;
            }

            $fqcn = self::resolveFqcn($content);

            if (null === $fqcn) {
                self::logSkipped($file, 'no class declaration');

                return null;
            }

            $subject = $fqcn;

            if (!class_exists($fqcn)) {
                require_once $file;
            }

            if (!class_exists($fqcn)) {
                self::logSkipped($subject, 'class could not be loaded');

                return null;
            }

            $reflection = new ReflectionClass($fqcn);

            if (!$reflection->implementsInterface(LayoutSlotProvider::class)) {
                self::logSkipped($subject, 'does not implement LayoutSlotProvider');

                return null;
            }

            $attributes = $reflection->getAttributes(AsLayoutSlot::class);

            if ([] === $attributes) {
                self::logSkipped($subject, 'missing AsLayoutSlot attribute');

                return null;
            }

            if ($reflection->getConstructor()?->getNumberOfRequiredParameters() > 0) {
                self::logSkipped($subject, 'constructor requires arguments');

                return null;
            }

            $attribute = $attributes[0]->newInstance();

            if (null !== $attribute->surface && !PageSurface::isKnown($attribute->surface)) {
                self::logSkipped($subject, 'unknown surface ' . $attribute->surface);

                return null;
            }

            if (null !== $attribute->path && !self::isValidPath($attribute->path)) {
                self::logSkipped($subject, 'invalid path ' . $attribute->path);

                return null;
            }

            /** @var LayoutSlotProvider $instance */
            $instance = $reflection->newInstance();

            return [
                'slot' => $attribute->slot,
                'surface' => $attribute->surface,
                'path' => $attribute->path,
                'priority' => $attribute->priority,
                'provider' => $instance,
            ];
        } catch (Throwable $exception) {
            self::logSkipped($subject, $exception->getMessage());

            return null;
        }
    }

    /**
     * @param array{slot: LayoutSlot, surface: ?string, path: ?string, priority: int, provider: LayoutSlotProvider} $row
     */
    private static function matches(array $row, LayoutSlotContext $context): bool
    {
        if (null !== $row['surface'] && $row['surface'] !== $context->surface) {
            return false;
        }

        return self::pathMatches($row['path'], $context->currentPath);
    }

    /**
     * A null path matches every path. `/` matches only the root. Any other
     * path matches exactly or at a segment boundary, so `/blog` matches
     * `/blog` and `/blog/post` but never `/blogger`.
     */
    private static function pathMatches(?string $path, string $currentPath): bool
    {
        if (null === $path) {
            return true;
        }

        $prefix = '/' === $path ? '/' : rtrim($path, '/');

        if ('/' === $prefix) {
            return '/' === $currentPath;
        }

        return $currentPath === $prefix || str_starts_with($currentPath, $prefix . '/');
    }

    private static function isValidPath(string $path): bool
    {
        return '/' === $path || str_starts_with($path, '/');
    }

    /**
     * Extract the FQCN from a file body: its namespace declaration and its type
     * declaration, and nothing else. A declaration starts a LINE, after optional
     * whitespace and the modifiers PHP allows on a type, so prose is not a
     * declaration. `TextFirstFqcnTest` pins this shape for every registry that
     * carries a copy of it.
     */
    private static function resolveFqcn(string $content): ?string
    {
        $namespace = '';
        $className = '';

        if (preg_match('/(?:^|;)\s*namespace\s+([\w\\\\]+)\s*;/m', $content, $namespaceMatch)) {
            $namespace = $namespaceMatch[1];
        }

        if (preg_match('/(?:^|;)\s*(?:(?:final|abstract|readonly)\s+)*class\s+(\w+)/m', $content, $classNameMatch)) {
            $className = $classNameMatch[1];
        }

        if ('' === $className) {
            return null;
        }

        return '' !== $namespace ? $namespace . '\\' . $className : $className;
    }

    private static function logSkipped(string $class, string $reason): void
    {
        error_log(sprintf('[layout] layout slot provider skipped: %s: %s', $class, $reason));
    }
}
