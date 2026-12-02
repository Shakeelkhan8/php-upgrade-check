<?php

declare(strict_types=1);

namespace UpgradeCheck;

use RuntimeException;

/**
 * Typed read-only view over a project's composer.json and composer.lock.
 *
 * JSON is untrusted input: every accessor validates the shape it relies on and
 * returns null/empty for anything unexpected instead of throwing deep inside a check.
 */
final class ComposerProject
{
    /**
     * @param array<mixed> $root decoded composer.json (may be empty)
     * @param array<mixed> $lock decoded composer.lock
     */
    public function __construct(private readonly array $root, private readonly array $lock)
    {
    }

    public static function fromDirectory(string $dir): self
    {
        $lockFile = "{$dir}/composer.lock";
        if (!is_file($lockFile)) {
            throw new RuntimeException("No composer.lock in {$dir}");
        }
        $rootFile = "{$dir}/composer.json";

        return new self(
            is_file($rootFile) ? self::decode($rootFile) : [],
            self::decode($lockFile),
        );
    }

    public function requirePhp(): ?string
    {
        return self::string($this->root, 'require', 'php');
    }

    public function platformPhp(): ?string
    {
        return self::string($this->root, 'config', 'platform', 'php');
    }

    public function packageVersion(string $name): ?string
    {
        foreach ($this->packages(includeDev: true) as $package) {
            if ($package['name'] === $name) {
                return $package['version'];
            }
        }

        return null;
    }

    /**
     * @return list<array{name: string, version: string, require: array<string, string>, dev: bool}>
     */
    public function packages(bool $includeDev): array
    {
        $out = [];
        foreach ($includeDev ? ['packages' => false, 'packages-dev' => true] : ['packages' => false] as $key => $isDev) {
            $list = $this->lock[$key] ?? [];
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $package) {
                if (!is_array($package) || !is_string($package['name'] ?? null)) {
                    continue;
                }
                $require = [];
                foreach (is_array($package['require'] ?? null) ? $package['require'] : [] as $dep => $constraint) {
                    if (is_string($dep) && is_string($constraint)) {
                        $require[$dep] = $constraint;
                    }
                }
                $out[] = [
                    'name' => $package['name'],
                    'version' => is_string($package['version'] ?? null) ? $package['version'] : '?',
                    'require' => $require,
                    'dev' => $isDev,
                ];
            }
        }

        return $out;
    }

    /** @return array<mixed> */
    private static function decode(string $file): array
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string ...$path): ?string
    {
        $node = $data;
        foreach ($path as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return is_string($node) ? $node : null;
    }
}
