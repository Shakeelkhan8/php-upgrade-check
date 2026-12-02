<?php

declare(strict_types=1);

namespace UpgradeCheck;

use RuntimeException;

/**
 * Lints PHP files with a given PHP binary and collects compile-time deprecations.
 *
 * Some PHP 8.4 deprecations are raised while a file compiles, so `php -l` on 8.4 reports
 * them without executing any code. The best-known one is implicitly nullable parameters:
 * `function f(User $u = null)` instead of `?User $u = null`.
 *
 * Deliberately narrow: runtime-only changes (DateTime exceptions in 8.3, range() rules,
 * negative keys on empty arrays) cannot be detected this way and need tests.
 */
final class DeprecationScanner
{
    public function __construct(private readonly string $phpBinary = PHP_BINARY)
    {
    }

    /**
     * @param list<string> $paths files or directories to scan
     * @param list<string> $excludeDirs directory names to skip anywhere in the tree
     * @return list<Finding>
     */
    public function scan(array $paths, array $excludeDirs = Files::DEFAULT_EXCLUDES): array
    {
        $findings = [];
        $phpFiles = Files::walk($paths, $excludeDirs, static fn (string $f): bool => str_ends_with($f, '.php'));
        foreach ($phpFiles as $file) {
            array_push($findings, ...$this->lint($file));
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function lint(string $file): array
    {
        // -n: ignore php.ini so local extension/config noise cannot mask or fake results.
        $cmd = [$this->phpBinary, '-n', '-d', 'error_reporting=E_ALL', '-d', 'display_errors=stderr', '-l', $file];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException("Could not run {$this->phpBinary}");
        }
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        $findings = [];
        // e.g. "PHP Deprecated:  Implicitly marking parameter $u as nullable is deprecated, ... in /x.php on line 3"
        if (preg_match_all('/Deprecated:\s+(.+?) in (.+?) on line (\d+)/', $output, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $findings[] = new Finding('compile-deprecation', $file, (int) $match[3], trim($match[1]));
            }
        }

        return $findings;
    }
}
