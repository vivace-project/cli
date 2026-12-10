# vivace-project/cli

The command line tool of Vivace: it switches the Vivace packages of an application between their releases and your
checkouts, runs Composer and the console of a project, checks a project, brings its Vivace packages to their newest
releases, migrates an application from Sonata, creates a new project with the admin and sets up the demo.

`vivace-project/cli` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source ecosystem for
Symfony, built from selected Sonata components and maintained for the long term. It is not one of the core packages:
it has its own repository, its own issues and its own releases.

## Requirements

PHP 8.2 or newer with the extension `openssl` (and `phar` for the PHAR), and git. `vivace new` with the AdminLTE theme
and `vivace demo` need PHP 8.4, as the theme and the demo do.

## Installation

Download `vivace.phar` and its checksum from the [latest release](https://github.com/vivace-project/cli/releases/latest),
check it and put it into your PATH:

```bash
curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar
curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar.sha256
sha256sum --check vivace.phar.sha256          # macOS: shasum -a 256 --check vivace.phar.sha256
chmod +x vivace.phar
sudo mv vivace.phar /usr/local/bin/vivace
```

`gh attestation verify vivace.phar --repo vivace-project/cli` verifies where the PHAR was built, and
`vivace self-update` replaces it with the newest release. Or install it with Composer:
`composer global require vivace-project/cli`.

## Usage

```bash
vivace dev:link audit-bundle --workspace=~/Projects/vivace   # try a fix: your checkout instead of the release
vivace dev:status                   # where each Vivace package comes from
vivace dev:unlink                   # back to composer.lock
vivace composer update              # Composer without the memory limit, keeps the development mode
vivace console cache:clear          # bin/console of the project, also from a subdirectory
vivace doctor                       # checks the project
vivace update                       # the Vivace packages at their newest releases
vivace migrate --dry-run            # moves an application from Sonata to Vivace
vivace new my-admin                 # a new Symfony project with the admin
vivace demo                         # clones, installs and starts the demo
vivace docs admin-bundle            # the documentation of the version the project has
```

`vivace list` shows every command, `vivace help <command>` explains one.

## Documentation

Read the documentation at [docs.vivace-project.org](https://docs.vivace-project.org/cli/) or in
[`doc/`](doc/index.rst).

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md); it also describes
the release. Please report security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE): Copyright (c) 2026 [Byteworks GmbH](https://byteworks.ch).
