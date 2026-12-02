<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end: runs bin/upgrade-check as a subprocess against tests/fixtures/project.
 */
final class CliTest extends TestCase
{
    private const PROJECT = __DIR__ . '/fixtures/project';

    /** @return array{0: int, 1: string} exit code and stdout */
    private function exec(string ...$args): array
    {
        $cmd = [PHP_BINARY, __DIR__ . '/../bin/upgrade-check', ...array_values($args)];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($proc), $out];
    }

    /**
     * Runs with --format=json and returns one key of the report.
     *
     * @return array<mixed>
     */
    private function report(string $key, string ...$args): array
    {
        [, $out] = $this->exec(self::PROJECT, '--php=8.4', '--format=json', ...$args);
        $data = json_decode($out, true);
        $this->assertIsArray($data, "not JSON:\n{$out}");
        $this->assertIsArray($data[$key] ?? null, "missing key {$key}");

        return $data[$key];
    }

    /**
     * @param array<mixed> $rows
     * @param list<string> $fields
     * @return list<string> one "a b:c" style string per row
     */
    private static function pluck(array $rows, array $fields, string $format): array
    {
        $out = [];
        foreach ($rows as $row) {
            self::assertIsArray($row);
            $values = array_map(static fn (string $f): string => is_scalar($row[$f] ?? null) ? (string) $row[$f] : '?', $fields);
            $out[] = vsprintf($format, $values);
        }
        sort($out);

        return $out;
    }

    public function test_blocking_package_gives_exit_code_1(): void
    {
        [$code] = $this->exec(self::PROJECT, '--php=8.4');

        $this->assertSame(1, $code);
    }

    public function test_json_reports_project_facts(): void
    {
        $this->assertSame(
            ['require_php' => '^8.1', 'config_platform_php' => '8.2.0', 'laravel_framework' => 'v10.48.0'],
            $this->report('project'),
        );
    }

    public function test_json_reports_the_blocking_package(): void
    {
        $packages = $this->report('packages');
        $this->assertIsArray($packages['blocking'] ?? null);

        $this->assertSame(['acme/legacy'], self::pluck($packages['blocking'], ['package'], '%s'));
    }

    public function test_json_reports_code_patterns_with_relative_paths(): void
    {
        $this->assertSame(
            ['has-uuids app/Models/Order.php:5', 'migration-change database/migrations/2023_01_01_alter_users.php:2'],
            self::pluck($this->report('code_patterns', '--scan=app,database'), ['rule', 'file', 'line'], '%s %s:%s'),
        );
        $this->assertArrayHasKey('migration-change', $this->report('rules'));
    }

    #[RequiresPhp('>= 8.4')]
    public function test_json_reports_compile_deprecation_on_84(): void
    {
        $this->assertSame(
            ['app/Models/Order.php:6'],
            self::pluck($this->report('compile_deprecations', '--scan=app'), ['file', 'line'], '%s:%s'),
        );
    }

    public function test_usage_error_gives_exit_code_2(): void
    {
        [$code] = $this->exec(__DIR__ . '/fixtures/app');

        $this->assertSame(2, $code);
    }
}
