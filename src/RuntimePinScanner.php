<?php

declare(strict_types=1);

namespace UpgradeCheck;

/**
 * Finds places outside composer.json that pin the old PHP version: Dockerfiles,
 * compose files, CI workflows, .php-version, Forge/Envoyer-style deploy scripts.
 *
 * A common failure after an upgrade is a second runtime left behind (a queue worker
 * image, a cron container, a CI job still on 8.2). This lists the pins so every one
 * moves together.
 */
final class RuntimePinScanner
{
    /**
     * @param list<string> $paths
     * @param list<string> $excludeDirs
     * @return list<Finding>
     */
    public function scan(array $paths, string $fromVersion, array $excludeDirs = Files::DEFAULT_EXCLUDES): array
    {
        if (!preg_match('/^(\d+)\.(\d+)$/', $fromVersion, $v)) {
            throw new \UnexpectedValueException("Version must look like 8.2, got '{$fromVersion}'.");
        }
        [, $major, $minor] = $v;
        $dotted = preg_quote("{$major}.{$minor}", '/');
        // php:8.2 / php8.2 / php-8.2 / php 8.2 / php82 / PHP_VERSION=8.2 / php-version: '8.2' / "8.2" in a version list
        $patterns = [
            "/\\bphp[\\s:_\\-]?(?:version)?['\"\\s:=\\[]*{$dotted}(?![\\d])/i",
            "/\\bphp{$major}{$minor}\\b/i",
            "/^\\s*{$dotted}(?:\\.\\d+)?\\s*$/",
            // CI matrices: php: [8.1, 8.2, 8.3] / php-versions: ['8.2', '8.3']
            "/\\bphp[\\w-]*['\"]?\\s*:\\s*\\[[^\\]]*(?<![\\d.]){$dotted}(?![\\d])/i",
        ];

        $findings = [];
        foreach (Files::walk($paths, $excludeDirs, self::isRuntimeConfig(...)) as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $isVersionFile = str_ends_with(Files::normalise($file), '.php-version');
            foreach ($lines as $n => $line) {
                if (str_starts_with(ltrim($line), '#')) {
                    continue;
                }
                $hit = false;
                foreach ($isVersionFile ? [$patterns[2]] : [$patterns[0], $patterns[1], $patterns[3]] as $p) {
                    $hit = $hit || preg_match($p, $line) === 1;
                }
                if ($hit) {
                    $findings[] = new Finding('runtime-pin', $file, $n + 1, 'Pins PHP ' . $major . '.' . $minor . ': ' . trim($line));
                }
            }
        }

        return $findings;
    }

    public static function isRuntimeConfig(string $file): bool
    {
        $base = strtolower(basename($file));

        return $base === '.php-version'
            || str_starts_with($base, 'dockerfile')
            || preg_match('/^(docker-)?compose[\w.-]*\.ya?ml$/', $base) === 1
            || $base === '.gitlab-ci.yml'
            || $base === 'bitbucket-pipelines.yml'
            || (str_contains($file, '/.github/workflows/') && preg_match('/\.ya?ml$/', $base) === 1)
            || preg_match('/\.(sh|conf|ini)$/', $base) === 1 && str_contains($file, '/deploy');
    }
}
