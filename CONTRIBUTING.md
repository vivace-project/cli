# Contributing

Thank you for helping to improve Vivace.

## Where to contribute

`vivace-project/cli` is developed in this repository; its issues and pull requests belong here. The core packages (`admin-bundle`, `admin-orm-bundle`, `block-bundle`, `exporter`, `form-extensions`, `twig-extensions`) are developed in [vivace-project/core](https://github.com/vivace-project/core), the migrator that `vivace migrate` runs in [vivace-project/migrator](https://github.com/vivace-project/migrator). How decisions are made is described in the [governance of the Vivace project](https://github.com/vivace-project/core/blob/main/GOVERNANCE.md).

## Branches and versions

`main` holds the next minor release. Maintenance branches (`1.4`, ...) exist only for supported release lines. The CLI follows Semantic Versioning for its commands, their options and their exit codes: bug fixes in patch releases, compatible features in minor releases, breaking changes only in major releases. It is released on its own schedule, independent of the core packages.

## Development

PHP 8.2 or newer, Composer and git. The commands are thin: each delegates to a service in `src/` (`Link/`, `Doctor/`, `Update/`, `Create/`, ...), and every program the CLI runs (Composer, `bin/console`, git, the Symfony CLI) goes through `Process\ProcessRunner`, every download through `Http\HttpClient`, so the tests replace both.

```bash
composer install
bin/vivace list                      # the CLI from the checkout
vendor/bin/phpunit                   # without the groups network and phar
vendor/bin/phpunit --group network   # the real downloads and "vivace new" against Packagist
vendor/bin/phpstan analyse           # level max, against PHP 8.2
php-cs-fixer fix --dry-run --diff
composer build                       # build/vivace.phar and its SHA-256
VIVACE_PHAR=build/vivace.phar vendor/bin/phpunit --group phar
```

`composer test:all` runs the coding standard, PHPStan and PHPUnit. php-cs-fixer is not a Composer dependency; install it globally or use its PHAR. CI runs these checks and builds and tests the PHAR on every pull request.

`composer.lock` is committed: the PHAR contains exactly its dependencies, resolved for PHP 8.2 (`config.platform`), the lowest version the PHAR runs on. Box, which builds the PHAR, lives in `tools/box` with a lock file of its own, so its dependencies never mix with those of the CLI. Dependabot keeps both lock files and the workflow actions current.

## Releases

A release is a tag. Push `v1.2.0` and the workflow `.github/workflows/release.yml` does the rest: it runs the tests on PHP 8.2, builds `vivace.phar` with the version of the tag, tests the PHAR, attests its build provenance and publishes it with `vivace.phar.sha256` as the GitHub release `v1.2.0`, with notes generated from the merged pull requests. `vivace self-update` takes it from there; Packagist picks the tag up for `composer global require` through its GitHub hook.

## Pull requests

Keep a pull request focused on one change and include tests.

Commit messages follow the Symfony convention without a component prefix, because the CLI is a single package: a capitalized, imperative sentence without a trailing period, for example `Install the assets as symlinks after a switch`. After a blank line, the body explains why, in plain text wrapped at 72 characters, without Markdown headings. The pull request title is the subject of the commit.

Breaking changes need an RFC first, see the governance.

## File headers

New PHP files start with:

```php
/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */
```

php-cs-fixer adds and checks it, also in `bin/vivace` and `bin/build`.

## Security

Report vulnerabilities privately, see [.github/SECURITY.md](.github/SECURITY.md).
