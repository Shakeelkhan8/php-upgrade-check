<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use UpgradeCheck\ComposerProject;

final class ComposerProjectTest extends TestCase
{
    public function test_reads_root_constraints(): void
    {
        $p = new ComposerProject(
            ['require' => ['php' => '^8.2'], 'config' => ['platform' => ['php' => '8.2.0']]],
            ['packages' => [['name' => 'laravel/framework', 'version' => 'v11.9.0']]],
        );

        $this->assertSame('^8.2', $p->requirePhp());
        $this->assertSame('8.2.0', $p->platformPhp());
        $this->assertSame('v11.9.0', $p->packageVersion('laravel/framework'));
        $this->assertNull($p->packageVersion('laravel/lumen'));
    }

    public function test_malformed_shapes_are_skipped_not_fatal(): void
    {
        $p = new ComposerProject(
            ['require' => 'oops', 'config' => ['platform' => ['php' => 8.2]]],
            ['packages' => [
                'not-an-array',
                ['version' => '1.0.0'],
                ['name' => 'ok/one', 'require' => ['php' => '^8.1', 'ext-x' => ['bad']]],
            ], 'packages-dev' => 'nope'],
        );

        $this->assertNull($p->requirePhp());
        $this->assertNull($p->platformPhp(), 'a non-string platform version is ignored, not cast');
        $this->assertSame(
            [['name' => 'ok/one', 'version' => '?', 'require' => ['php' => '^8.1'], 'dev' => false]],
            $p->packages(includeDev: true),
        );
    }

    public function test_missing_lockfile_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);
        ComposerProject::fromDirectory(__DIR__ . '/fixtures/app');
    }
}
