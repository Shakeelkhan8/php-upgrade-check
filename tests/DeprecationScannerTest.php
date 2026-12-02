<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UpgradeCheck\DeprecationScanner;

final class DeprecationScannerTest extends TestCase
{
    private string $fixtures = __DIR__ . '/fixtures/app';

    #[RequiresPhp('>= 8.4')]
    public function test_finds_implicitly_nullable_parameter_on_84(): void
    {
        $findings = (new DeprecationScanner())->scan([$this->fixtures . '/ImplicitNullable.php']);

        $this->assertCount(1, $findings);
        $this->assertSame('compile-deprecation', $findings[0]->rule);
        $this->assertSame(4, $findings[0]->line);
        $this->assertStringContainsString('Implicitly marking parameter $user as nullable is deprecated', $findings[0]->message);
    }

    #[RequiresPhp('< 8.4')]
    public function test_reports_nothing_below_84_because_the_deprecation_does_not_exist_yet(): void
    {
        $this->assertSame([], (new DeprecationScanner())->scan([$this->fixtures . '/ImplicitNullable.php']));
    }

    public function test_clean_file_has_no_findings(): void
    {
        $this->assertSame([], (new DeprecationScanner())->scan([$this->fixtures . '/Clean.php']));
    }

    public function test_excluded_directories_are_skipped(): void
    {
        $this->assertSame([], (new DeprecationScanner())->scan([$this->fixtures], excludeDirs: ['app']));
    }

    public function test_missing_path_is_an_error_not_a_silent_pass(): void
    {
        $this->expectException(RuntimeException::class);
        (new DeprecationScanner())->scan([$this->fixtures . '/does-not-exist']);
    }
}
