<?php

declare(strict_types=1);

namespace UpgradeCheck\Tests;

use PHPUnit\Framework\TestCase;
use UpgradeCheck\CodePatternScanner;
use UpgradeCheck\Finding;

final class CodePatternScannerTest extends TestCase
{
    /** @return list<array{string, int}> rule and line, in order */
    private function hits(string $code, string $file = '/app/Foo.php'): array
    {
        return array_map(
            static fn (Finding $f): array => [$f->rule, $f->line],
            (new CodePatternScanner())->scanSource($code, $file),
        );
    }

    public function test_flags_pdo_mysql_constants_but_not_other_pdo_constants(): void
    {
        $code = <<<'PHP'
        <?php
        $opts = [
            PDO::MYSQL_ATTR_SSL_CA => '/ca.pem',
            \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];
        PHP;

        $this->assertSame([['pdo-mysql-constant', 3], ['pdo-mysql-constant', 4]], $this->hits($code));
    }

    public function test_suggests_the_pdo_mysql_replacement(): void
    {
        $f = (new CodePatternScanner())->scanSource('<?php $x = PDO::MYSQL_ATTR_SSL_CA;', '/a.php');

        $this->assertSame('PDO::MYSQL_ATTR_SSL_CA -> Pdo\Mysql::ATTR_SSL_CA', $f[0]->message);
    }

    public function test_ignores_matches_inside_comments_and_strings(): void
    {
        $code = <<<'PHP'
        <?php
        // PDO::MYSQL_ATTR_SSL_CA in a comment
        $s = 'PDO::MYSQL_ATTR_SSL_CA in a string';
        /* $table->string('x')->change(); */
        PHP;

        $this->assertSame([], $this->hits($code, '/app/database/migrations/2024_01_01_x.php'));
    }

    public function test_flags_change_only_in_migrations(): void
    {
        $code = <<<'PHP'
        <?php
        Schema::table('users', function ($table) {
            $table->string('name', 100)->nullable()->change();
        });
        $order->change();
        PHP;

        $this->assertSame([['migration-change', 3], ['migration-change', 5]], $this->hits($code, '/app/database/migrations/2024_01_01_alter_users.php'));
        $this->assertSame([], $this->hits($code, '/app/app/Services/Orders.php'));
    }

    public function test_flags_has_uuids_trait_use_not_the_import(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Models;

        use Illuminate\Database\Eloquent\Concerns\HasUuids;
        use Illuminate\Database\Eloquent\Model;

        class Order extends Model
        {
            use HasUuids;
        }

        class Invoice extends Model
        {
            use \Illuminate\Database\Eloquent\Concerns\HasUuids, SoftDeletes;
        }

        class Refund extends Model
        {
            use HasVersion4Uuids;
        }
        PHP;

        $this->assertSame([['has-uuids', 9], ['has-uuids', 14]], $this->hits($code));
    }
}
