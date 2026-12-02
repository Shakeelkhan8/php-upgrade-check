<?php

declare(strict_types=1);

namespace UpgradeCheck;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Walks files under a set of paths, skipping dependency and build directories.
 */
final class Files
{
    public const DEFAULT_EXCLUDES = ['vendor', 'node_modules', 'storage', '.git', 'bootstrap/cache'];

    /**
     * @param list<string> $paths files or directories
     * @param list<string> $excludeDirs directory names (or name/subname) to skip anywhere in the tree
     * @param callable(string): bool $accept receives the normalised path
     * @return \Generator<int, string>
     */
    public static function walk(array $paths, array $excludeDirs, callable $accept): \Generator
    {
        foreach ($paths as $path) {
            if (is_file($path)) {
                if ($accept(self::normalise($path))) {
                    yield $path;
                }
                continue;
            }
            if (!is_dir($path)) {
                throw new RuntimeException("Path not found: {$path}");
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));
            /** @var \SplFileInfo $info */
            foreach ($it as $info) {
                $file = self::normalise($info->getPathname());
                if (self::excluded($file, $excludeDirs) || !$accept($file)) {
                    continue;
                }
                yield $info->getPathname();
            }
        }
    }

    public static function normalise(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /** @param list<string> $excludeDirs */
    private static function excluded(string $file, array $excludeDirs): bool
    {
        foreach ($excludeDirs as $dir) {
            if (str_contains('/' . $file . '/', '/' . trim($dir, '/') . '/')) {
                return true;
            }
        }

        return false;
    }
}
