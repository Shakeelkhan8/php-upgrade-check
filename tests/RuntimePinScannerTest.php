<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\TestCase;
use UpgradeCheck\Finding;
use UpgradeCheck\RuntimePinScanner;

final class RuntimePinScannerTest extends TestCase
{
    private string $dir = __DIR__ . '/fixtures/project';

    /** @return list<string> "relative/path:line" */
    private function hits(string $from): array
    {
        $out = array_map(
            fn (Finding $f): string => ltrim(str_replace('\\', '/', substr($f->file, strlen($this->dir))), '/') . ':' . $f->line,
            (new RuntimePinScanner())->scan([$this->dir], $from),
        );
        sort($out);

        return $out;
    }

    public function test_finds_every_82_pin_and_nothing_else(): void
    {
        $this->assertSame([
            '.github/workflows/tests.yml:12', // string sort: ":12" < ":9"
            '.github/workflows/tests.yml:9',
            '.php-version:1',
            'Dockerfile:1',
            'docker-compose.yml:4',
            'docker/worker/Dockerfile.worker:1',
        ], $this->hits('8.2'));
    }

    public function test_83_pins_are_separate_from_82(): void
    {
        $this->assertSame(['.github/workflows/tests.yml:9'], $this->hits('8.3'));
    }

    public function test_ignores_vendor_and_comment_lines(): void
    {
        foreach ($this->hits('8.2') as $hit) {
            $this->assertStringStartsNotWith('vendor/', $hit);
        }
        // Dockerfile line 2 is a comment mentioning php:8.2 and must not be reported.
        $this->assertNotContains('Dockerfile:2', $this->hits('8.2'));
    }

    public function test_recognises_runtime_config_files(): void
    {
        $this->assertTrue(RuntimePinScanner::isRuntimeConfig('/p/Dockerfile'));
        $this->assertTrue(RuntimePinScanner::isRuntimeConfig('/p/docker/Dockerfile.worker'));
        $this->assertTrue(RuntimePinScanner::isRuntimeConfig('/p/compose.prod.yaml'));
        $this->assertTrue(RuntimePinScanner::isRuntimeConfig('/p/.github/workflows/ci.yml'));
        $this->assertFalse(RuntimePinScanner::isRuntimeConfig('/p/README.md'));
        $this->assertFalse(RuntimePinScanner::isRuntimeConfig('/p/config/app.yml'));
    }
}
