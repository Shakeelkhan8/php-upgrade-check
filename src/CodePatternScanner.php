<?php

declare(strict_types=1);

namespace UpgradeCheck;

/**
 * Token-based search for code whose behaviour changes across the PHP 8.2 -> 8.4/8.5
 * and Laravel 10 -> 12 jumps. Using the tokenizer (not grep) means matches inside
 * comments and strings are ignored.
 *
 * These are review hints, not errors: each one marks a place where the upgrade
 * notes say behaviour changed, so a human reads it once.
 *
 * Rules:
 *  - pdo-mysql-constant  PDO::MYSQL_ATTR_* is deprecated in PHP 8.5 (use Pdo\Mysql::ATTR_*).
 *  - migration-change    ->change() in a migration drops column attributes you don't restate (Laravel 11).
 *  - has-uuids           HasUuids generates UUIDv7 from Laravel 12 (HasVersion4Uuids keeps v4).
 */
final class CodePatternScanner
{
    /** Why each rule matters, printed once per rule rather than once per hit. */
    public const RULES = [
        'pdo-mysql-constant' => 'PDO::MYSQL_ATTR_* constants are deprecated in PHP 8.5 in favour of Pdo\Mysql::ATTR_*. Harmless on 8.4; fix before 8.5.',
        'migration-change' => 'Since Laravel 11, ->change() drops any attribute you do not restate. Migrations that already ran in production are unaffected, but fresh databases (CI, tests, new installs) rebuild from them and can end up with a different schema. Check each call restates default/unsigned/nullable/comment, or squash with schema:dump.',
        'has-uuids' => 'From Laravel 12, HasUuids generates ordered UUIDv7. Use HasVersion4Uuids where code or clients depend on v4.',
    ];

    /**
     * @param list<string> $paths
     * @param list<string> $excludeDirs
     * @return list<Finding>
     */
    public function scan(array $paths, array $excludeDirs = Files::DEFAULT_EXCLUDES): array
    {
        $findings = [];
        $phpFiles = Files::walk($paths, $excludeDirs, static fn (string $f): bool => str_ends_with($f, '.php'));
        foreach ($phpFiles as $file) {
            $code = (string) file_get_contents($file);
            array_push($findings, ...$this->scanSource($code, $file));
        }

        return $findings;
    }

    /** @return list<Finding> */
    public function scanSource(string $code, string $file): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn (\PhpToken $t): bool => !$t->isIgnorable(),
        ));
        $isMigration = str_contains(Files::normalise($file), '/migrations/');

        $findings = [];
        $depth = 0;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if ($t->text === '{' || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                continue;
            }
            if ($t->text === '}') {
                $depth--;
                continue;
            }

            // PDO::MYSQL_ATTR_*  (also \PDO::...)
            if ($t->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && ltrim($t->text, '\\') === 'PDO'
                && ($tokens[$i + 1] ?? null)?->is(T_DOUBLE_COLON)
                && ($next = $tokens[$i + 2] ?? null) !== null && $next->is(T_STRING)
                && str_starts_with($next->text, 'MYSQL_ATTR_')) {
                $findings[] = new Finding(
                    'pdo-mysql-constant',
                    $file,
                    $t->line,
                    "PDO::{$next->text} -> Pdo\\Mysql::" . substr($next->text, strlen('MYSQL_')),
                );
            }

            // ->change() inside a migration
            if ($isMigration && $t->is(T_OBJECT_OPERATOR)
                && ($tokens[$i + 1] ?? null)?->text === 'change'
                && ($tokens[$i + 2] ?? null)?->text === '(') {
                $findings[] = new Finding(
                    'migration-change',
                    $file,
                    $t->line,
                    '->change()',
                );
            }

            // `use HasUuids;` as a trait inside a class body (not the top-level import)
            if ($depth > 0 && $t->is(T_USE)) {
                for ($j = $i + 1; $j < $count && $tokens[$j]->text !== ';' && $tokens[$j]->text !== '{'; $j++) {
                    $name = $tokens[$j];
                    if ($name->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
                        && preg_match('/(^|\\\\)HasUuids$/', $name->text)) {
                        $findings[] = new Finding(
                            'has-uuids',
                            $file,
                            $name->line,
                            'use HasUuids',
                        );
                    }
                }
            }
        }

        return $findings;
    }
}
