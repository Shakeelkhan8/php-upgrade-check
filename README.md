# php-upgrade-check

PHP 8.2 gets its last security fix on 31 December 2026. Moving a Laravel app off it is
rarely hard work, but finding everything that will break is tedious, and the bits people
miss are usually outside the app code: a package pinned to an old PHP range, a
`config.platform.php` nobody remembers setting, a queue worker image still on `php:8.2`.

This is the tool I use to do that finding, plus the notes I check against while doing the upgrade.

```
$ php bin/upgrade-check ../invoiceninja --php=8.4 --scan=app,database

Target PHP 8.4 (running 8.4.28)
require.php:          ^8.2|^8.3|^8.4|^8.5
config.platform.php:  8.2.0  <- composer will keep resolving for this version
laravel/framework:    v12.73.0

Packages: 318 checked, 0 block PHP 8.4, 6 declare no PHP constraint
  UNKNOWN  setasign/fpdf                              1.9.0
  ...

Compile-time deprecations (app, database): 0

Code to review: 196
  [migration-change] 196 in 34 file(s)
    Since Laravel 11, ->change() drops any attribute you do not restate. ...
    database/migrations/2020_10_19_101823_project_name_unique_removal.php:29, 30, 31, 32, 33
    ...

Runtime pins on PHP 8.2: 1
    .github/workflows/react_release.yml:53  Pins PHP 8.2: php-version: 8.2
```

That's a real run against [Invoice Ninja](https://github.com/invoiceninja/invoiceninja),
a well-maintained Laravel 12 app. Nothing in `app/` or `database/` raises a compile-time
deprecation on 8.4, yet there are still two things to fix before the switch: the platform
pin and a release workflow still on 8.2.

## What it checks

| | How | Exit code |
|---|---|---|
| Locked packages whose own PHP requirement excludes the target | `composer/semver` over `composer.lock` (`php` and `php-64bit`) | 1 if any |
| `config.platform.php` still on the old version | `composer.json` | – |
| Compile-time deprecations in your code, e.g. `User $u = null` | `php -l` with the target binary | 1 if any |
| Code whose behaviour changes across the upgrade | tokenizer, see rules below | – |
| Old PHP version left in Dockerfiles, compose files, CI, `.php-version` | line scan | – |

The last two are review hints. They're printed once per rule with the reason, grouped by
file, and don't fail the build: a `->change()` in an old migration is something to look at,
not something to block on.

Rules:

- `pdo-mysql-constant`: `PDO::MYSQL_ATTR_*` is deprecated in 8.5 in favour of `Pdo\Mysql::ATTR_*`.
- `migration-change`: Laravel 11+ drops column attributes you don't restate in `->change()`.
  Migrations that already ran are fine in production, but CI and fresh installs rebuild from them.
- `has-uuids`: Laravel 12's `HasUuids` generates UUIDv7. Use `HasVersion4Uuids` if anything depends on v4.

## Usage

```bash
composer install

php bin/upgrade-check /path/to/app                       # packages + pins, target 8.4
php8.4 bin/upgrade-check /path/to/app --scan=app,config,database,routes
php bin/upgrade-check /path/to/app --php=8.5 --format=json > report.json
```

`--scan` lints with whichever PHP binary runs the script, so run it on the version you're
moving to. Without one installed:

```bash
docker run --rm -v "$PWD:/tool" -v "/path/to/app:/app:ro" php:8.4-cli \
  php /tool/bin/upgrade-check /app --scan=app,database
```

Other options: `--from=8.2` (the version being left, for the pin scan), `--no-dev`, `--all`.

## Upgrade notes, 8.2 → 8.4/8.5

Each item is taken from the PHP migration guides and the Laravel 11 and 12 upgrade guides, linked below.

Go to 8.4 (security support until 31 Dec 2028) or 8.5 (until 31 Dec 2029). Stopping at
8.3 buys a year. ([supported versions](https://www.php.net/supported-versions.php))

**PHP**

- 8.4 deprecates implicitly nullable parameters: `User $u = null` needs to be `?User $u = null`.
  It shows up in old packages and old helper code first. `--scan` finds it.
  ([8.4 deprecations](https://www.php.net/manual/en/migration84.deprecated.php))
- 8.3 moved the Date extension to `DateError`/`DateException` subclasses "instead of warnings
  and generic exceptions". Anything parsing dates from webhooks or imports with `@` or a narrow
  `catch` is worth a test. ([8.3 changes](https://www.php.net/manual/en/migration83.incompatible.php))
- 8.3 made `range()` strict: `TypeError` on array/object bounds, `ValueError` on a zero step,
  a negative step on an increasing range, or INF/NAN.
- 8.3: `$a[-5] = 'x'` on an empty array now makes the next key `-4`, not `0`.
- 8.4 turned `PDO::ATTR_AUTOCOMMIT`, `ATTR_EMULATE_PREPARES` and `MYSQL_ATTR_DIRECT_QUERY` into
  boolean attributes; 8.5 deprecates the `PDO::MYSQL_ATTR_*` constants.
  ([8.5 deprecations](https://www.php.net/manual/en/migration85.deprecated.php))

**Laravel, if you bump it in the same release**

- 11: `->change()` must restate every attribute ("Any missing attributes will be dropped").
  `double()`/`float()` lost their precision arguments and the `unsigned*` float helpers are gone.
  Carbon 3's `diffIn*` methods return floats and can be negative.
  ([11.x upgrade](https://laravel.com/docs/11.x/upgrade))
- 12: the container now honours constructor defaults, so `public ?Carbon $date = null`
  resolves to `null`, not a new `Carbon`. `HasUuids` switches to UUIDv7.
  ([12.x upgrade](https://laravel.com/docs/12.x/upgrade))

**Process**

1. Log `E_DEPRECATED` in staging on 8.2 for a few days before touching anything.
2. Run this, then Rector's PHP 8.4 set or PHPCompatibility for what a linter can't see.
3. Set `config.platform.php` to the target before `composer update`.
4. Move every runtime together: FPM, CLI, `schedule:run`, queue workers, Horizon. A worker left
   on 8.2 is the classic source of "works on web, fails in jobs".
5. Keep the old image deployable until a full billing/reporting cycle has run on the new one.

## Design notes

- A package with no PHP constraint is `UNKNOWN`, not `OK`. Missing metadata isn't evidence.
- Code rules use `PhpToken`, not regex, so matches in comments and strings don't count, and
  `use HasUuids;` is only flagged inside a class body, not on the import line.
- The linter runs PHP with `-n`, so a local `php.ini` can't hide or invent deprecations.
- `composer.json`/`composer.lock` go through one typed loader (`ComposerProject`); nothing
  downstream touches decoded JSON directly. PHPStan runs at `max`.
- Runtime-only behaviour changes (dates, `range()`, PDO attributes) are documented rather
  than guessed at. A scanner that can't tell `range(1, $n)` from a bug would just be noise.

## Development

```bash
composer install
vendor/bin/phpunit          # CI runs 8.2, 8.3, 8.4 and 8.5; some tests are version-specific
vendor/bin/phpstan analyse
```

## Licence

MIT
