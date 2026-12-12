# vivace-project/{{ package }}

{{ description }}.

`vivace-project/{{ package }}` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source ecosystem for Symfony, built from selected Sonata components and maintained for the long term. It is not one of the core packages: it has its own repository, its own issues and its own releases.

## Requirements

PHP 8.2 or newer, Symfony 7.4 or 8.x.

## Installation

```bash
composer require vivace-project/{{ package }}
```

If Symfony Flex does not register the bundle, add it to `config/bundles.php`:

```php
return [
    // ...
    Vivace\{{ namespace }}\Vivace{{ namespace }}::class => ['all' => true],
];
```

## Documentation

See [vivace-project.org](https://vivace-project.org/).

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE).
