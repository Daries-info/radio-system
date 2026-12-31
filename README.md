# Radio System

A radio system as a package for [Forenkern](https://forenkern.de). [Tonveil](https://github.com/Daries-info/Tonveil) is the radio server it manages; stations of other radio servers can only be shown.

The package is in early development and has no features yet.

## Requirements

- Forenkern 1.0.16 or newer (1.x)
- PHP 8.4 or newer

## Development

Needed: PHP 8.4, Composer, Node.js 24, `zip` and `unzip`.

```sh
composer install && npm ci
bin/prepare-forenkern.sh /path/to/forenkern   # once per Forenkern version
npm run build                                 # dist/forenkern.daries.radio-system.zip
bin/check.sh                                  # everything, before a pull request
php8.4 bin/install.php /path/to/test/site     # install or update in a test installation
```

The pull request workflow builds the package and checks the syntax only: downloading Forenkern needs an account, so PHPStan, PHPUnit and the package checker of Forenkern run locally.

## License

[Radio System License](LICENSE.md): free for private and commercial use, no changes. Bugs, ideas and pull requests are welcome, see [contributing](CONTRIBUTING.md).
