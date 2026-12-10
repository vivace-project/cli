# vivace-project/cli

The command line tool of Vivace: it switches the Vivace packages of an application between their releases and your
checkouts, runs Composer and the console of a project, checks a project, brings its Vivace packages to their newest
releases, migrates an application from Sonata, creates a new project with the admin and sets up the demo.

`vivace-project/cli` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source ecosystem for
Symfony, built from selected Sonata components and maintained for the long term. It is not one of the core packages:
it has its own repository, its own issues and its own releases.

## Requirements

PHP 8.2 or newer with the extension `openssl` (and `phar` for the PHAR), and git. `vivace new`
with the AdminLTE theme and `vivace demo` need PHP 8.4, as the theme and the demo do.

## Installation

### As a PHAR

Download `vivace.phar` and its checksum from the [latest release](https://github.com/vivace-project/cli/releases/latest),
check it and put it into your PATH:

```bash
curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar
curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar.sha256
sha256sum --check vivace.phar.sha256          # macOS: shasum -a 256 --check vivace.phar.sha256
chmod +x vivace.phar
sudo mv vivace.phar /usr/local/bin/vivace
```

The release workflow attests where the PHAR was built. With the [GitHub CLI](https://cli.github.com/), verify it:

```bash
gh attestation verify vivace.phar --repo vivace-project/cli
```

`vivace self-update` replaces the PHAR with the newest release, checked against its published SHA-256 (with
`--verify-attestation` also against the attestation).

### With Composer

```bash
composer global require vivace-project/cli
```

Composer's global `vendor/bin` must be in your PATH (`composer global config bin-dir --absolute` shows it). Update it
with `composer global update vivace-project/cli`.

## Commands

`vivace list` shows them all, `vivace help <command>` explains one. Shell completion: `vivace completion --help`.

### Trying a fix: the development mode

```bash
vivace dev:link audit-bundle --workspace=~/Projects/vivace   # the workspace is remembered
vivace dev:link audit-bundle admin-bundle
vivace dev:link                     # every Vivace package of the project the workspace has a checkout of
vivace dev:status                   # where each Vivace package comes from, with the branch of a checkout
vivace dev:unlink audit-bundle      # this package back to its release
vivace dev:unlink                   # every package back to composer.lock
```

`dev:link` switches Vivace packages of an application from their releases to your checkouts, to try a fix before it
is released. The workspace holds the checkouts side by side, as the GitHub organization has them: a core package in
`core/packages/<name>` (the monorepo), every other package in `<name>`. Name it once with `--workspace`, or set
`VIVACE_WORKSPACE`.

`composer.json`, `composer.lock` and `symfony.lock` stay untouched. The development mode works on copies
(`composer.local.json`, `composer.local.lock`, `symfony.local.lock`), which `.git/info/exclude` keeps out of
`git status`:

* `composer.local.json` has one path repository per linked package in front of Packagist, and Composer symlinks the
  checkout into `vendor/`, so a change there is live at once;
* a checkout is linked as the branch alias of its main branch (`1.x-dev`), whatever branch it is on, so the
  constraints of the application and of the other packages (`^1.0`) still accept it;
* only the linked packages are updated, the others stay as `composer.lock` has them;
* in a Symfony application, the public files of the bundles are installed again as relative symlinks
  (`assets:install --symlink --relative`), so a new build in a checkout (`npm run build` of the theme) reaches the
  application.

After a switch, restart the PHP server of the application: a running PHP process keeps the old paths of the packages
in its realpath cache and fails with "Cannot redeclare class". A server of the Symfony CLI is restarted for you. If
the application runs in a container, Composer and PHP need the workspace at the same relative path there.

### Composer and the console

```bash
vivace composer update              # Composer without the memory limit of PHP
vivace console cache:clear          # bin/console of the project, also from a subdirectory
```

The arguments go to the other program as they are; `vivace composer --version` is the version of Composer. Without a
Composer in the PATH, the CLI downloads the latest stable `composer.phar` once into its cache directory and checks it
against the SHA-256 that getcomposer.org publishes. In the development mode, a `vivace composer` command that changes
`vendor/` (install, update, require, remove) links the same packages again afterwards; a plain `composer update`
would leave the development mode behind.

### Checking and updating a project

```bash
vivace doctor                       # exit code 1 when a check fails
vivace update --dry-run
vivace update
```

`doctor` checks PHP and the extensions the installed Vivace packages require, the six core packages in lockstep, that
the Vivace packages accept each other's versions (the theme those of the core), the public files of the bundles
(also that those of a linked package follow its checkout), a development mode that does not match `vendor/`, Sonata
packages that cannot run next to Vivace and published vulnerabilities (`composer audit`, skipped with `--no-audit`).

`update` requires the Vivace packages of `composer.json` anew at their newest releases with
`composer require ... --with-all-dependencies`: the core packages together at the newest core release, every other
package at its own. The constraints become `^<major>.<minor>` of that release, so a new major version is taken as
well; read its upgrade notes.

### Migrating from Sonata

```bash
vivace migrate --dry-run
vivace migrate --report=migration.md
```

The migrator of [vivace-project/migrator](https://github.com/vivace-project/migrator) comes with the CLI, so the
application needs no development dependency for the move. The working tree must be clean; `migrate` never commits.

### A new project, the demo, the documentation

```bash
vivace new my-admin                 # Symfony with the admin, the Doctrine ORM and the AdminLTE theme
vivace new my-admin --no-theme --no-orm --symfony=7.4.*
vivace demo                         # clones, installs and starts the demo application
vivace docs admin-bundle            # the documentation of the version the project has
```

`new` creates a Symfony project (`symfony/skeleton`) and sets up the admin as its installation guide describes it:
the bundles, the configuration, the routes below `/admin`, a login page with one user (`--user`, its password hash in
`.env.local`, the password printed once) and a SQLite database. It ends with `assets:install` and checks the
container and the routes. Start it with `symfony serve` or `php -S 127.0.0.1:8000 -t public` and log in at
`/admin/login`.

`demo` clones [vivace-project/demo](https://github.com/vivace-project/demo), installs it, loads its data and starts
it with the Symfony CLI or PHP's built-in web server (`--no-serve`, `--serve-only`, `--port`). Log in as `anna` with
the password `demo`.

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md); it also describes
the release. Please report security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE): Copyright (c) 2026 [Byteworks GmbH](https://byteworks.ch).
