<?php

declare(strict_types=1);

namespace UpgradeCheck;

use Composer\Semver\Semver;
use UnexpectedValueException;

/**
 * Checks every locked package's own PHP requirement against a target PHP version.
 *
 * A package whose constraint does not allow the target (for example "^7.4|~8.0.0" against 8.4)
 * stops `composer install` on the new runtime, so it must be bumped or replaced first.
 *
 * Packages that declare no PHP requirement are reported as UNKNOWN, not OK: the absence of a
 * constraint says nothing about whether the code runs on the target version.
 */
final class LockfileChecker
{
    public const OK = 'ok';
    public const BLOCKS = 'blocks';
    public const UNKNOWN = 'unknown';

    /**
     * @return list<array{package: string, version: string, constraint: ?string, status: string, dev: bool}>
     */
    public function check(ComposerProject $project, string $targetPhp, bool $includeDev = true): array
    {
        if (preg_match('/^\d+\.\d+(\.\d+)?$/', $targetPhp) !== 1) {
            throw new UnexpectedValueException("Target PHP version must look like 8.4 or 8.4.1, got '{$targetPhp}'.");
        }
        // Semver::satisfies needs a full version; "8.4" means 8.4.0 and later patches.
        $target = substr_count($targetPhp, '.') === 1 ? $targetPhp . '.0' : $targetPhp;

        $results = [];
        foreach ($project->packages($includeDev) as $package) {
            // "php-64bit" is a Composer platform package carrying the same version as "php"
            // (zipstream-php 3.x, for example, declares only "php-64bit": "^8.2").
            $constraint = $package['require']['php'] ?? $package['require']['php-64bit'] ?? null;
            $results[] = [
                'package' => $package['name'],
                'version' => $package['version'],
                'constraint' => $constraint,
                'status' => $this->status($constraint, $target),
                'dev' => $package['dev'],
            ];
        }

        usort($results, static fn (array $a, array $b): int => [self::rank($a['status']), $a['package']] <=> [self::rank($b['status']), $b['package']]);

        return $results;
    }

    private function status(?string $constraint, string $target): string
    {
        if ($constraint === null || trim($constraint) === '') {
            return self::UNKNOWN;
        }

        try {
            return Semver::satisfies($target, $constraint) ? self::OK : self::BLOCKS;
        } catch (UnexpectedValueException) {
            // An unparseable constraint is something a human must look at.
            return self::UNKNOWN;
        }
    }

    private static function rank(string $status): int
    {
        return match ($status) {
            self::BLOCKS => 0,
            self::UNKNOWN => 1,
            default => 2,
        };
    }
}
