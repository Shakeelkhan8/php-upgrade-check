<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use UpgradeCheck\ComposerProject;
use UpgradeCheck\LockfileChecker;

final class LockfileCheckerTest extends TestCase
{
    private function project(): ComposerProject
    {
        return new ComposerProject([], [
            'packages' => [
                ['name' => 'acme/modern', 'version' => '2.0.0', 'require' => ['php' => '^8.1']],
                ['name' => 'acme/stuck-on-80', 'version' => '1.4.2', 'require' => ['php' => '^7.4|~8.0.0']],
                ['name' => 'acme/capped-at-83', 'version' => '3.1.0', 'require' => ['php' => '>=8.1 <8.4']],
                ['name' => 'acme/no-constraint', 'version' => '0.9.0', 'require' => ['ext-json' => '*']],
                ['name' => 'acme/garbage', 'version' => '1.0.0', 'require' => ['php' => 'not a constraint']],
            ],
            'packages-dev' => [
                ['name' => 'acme/dev-tool', 'version' => '5.0.0', 'require' => ['php' => '~8.2.0']],
            ],
        ]);
    }

    /**
     * @param list<array{package: string, version: string, constraint: ?string, status: string, dev: bool}> $results
     * @return array<string, string>
     */
    private function statuses(array $results): array
    {
        $out = [];
        foreach ($results as $r) {
            $out[$r['package']] = $r['status'];
        }
        ksort($out);

        return $out;
    }

    public function test_classifies_each_package_against_php_84(): void
    {
        $results = (new LockfileChecker())->check($this->project(), '8.4');

        $this->assertSame([
            'acme/capped-at-83' => 'blocks',
            'acme/dev-tool' => 'blocks',
            'acme/garbage' => 'unknown',
            'acme/modern' => 'ok',
            'acme/no-constraint' => 'unknown',
            'acme/stuck-on-80' => 'blocks',
        ], $this->statuses($results));
    }

    public function test_same_lockfile_on_83_only_blocks_the_80_pin_and_the_82_dev_pin(): void
    {
        $statuses = $this->statuses((new LockfileChecker())->check($this->project(), '8.3'));

        $this->assertSame('ok', $statuses['acme/capped-at-83']);
        $this->assertSame('blocks', $statuses['acme/stuck-on-80']);
        $this->assertSame('blocks', $statuses['acme/dev-tool']);
    }

    public function test_no_dev_skips_packages_dev(): void
    {
        $results = (new LockfileChecker())->check($this->project(), '8.4', includeDev: false);

        $this->assertArrayNotHasKey('acme/dev-tool', $this->statuses($results));
        $this->assertCount(5, $results);
    }

    public function test_blockers_are_listed_first(): void
    {
        $results = (new LockfileChecker())->check($this->project(), '8.4');

        $this->assertSame(['blocks', 'blocks', 'blocks'], array_column(array_slice($results, 0, 3), 'status'));
        $this->assertSame('ok', $results[count($results) - 1]['status']);
    }

    public function test_patch_level_target_is_accepted(): void
    {
        $project = new ComposerProject([], ['packages' => [['name' => 'a/b', 'version' => '1', 'require' => ['php' => '>=8.4.2']]]]);

        $this->assertSame('blocks', (new LockfileChecker())->check($project, '8.4.1')[0]['status']);
        $this->assertSame('ok', (new LockfileChecker())->check($project, '8.4.2')[0]['status']);
    }

    public function test_php_64bit_platform_requirement_counts_as_a_php_constraint(): void
    {
        // Real case: maennchen/zipstream-php 3.x declares "php-64bit": "^8.2" and no plain "php".
        $project = new ComposerProject([], ['packages' => [
            ['name' => 'maennchen/zipstream-php', 'version' => '3.1.2', 'require' => ['php-64bit' => '^8.2']],
            ['name' => 'old/sixty-four', 'version' => '1.0.0', 'require' => ['php-64bit' => '~8.1.0']],
        ]]);

        $statuses = $this->statuses((new LockfileChecker())->check($project, '8.4'));

        $this->assertSame(['maennchen/zipstream-php' => 'ok', 'old/sixty-four' => 'blocks'], $statuses);
    }

    public function test_rejects_a_malformed_target(): void
    {
        $this->expectException(UnexpectedValueException::class);
        (new LockfileChecker())->check($this->project(), 'eight');
    }
}
