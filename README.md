# Order Revocator Module for PrestaShop

## About

Module providing a simple revocation function following EU regulations.

## Compatability

Requires PrestaShop 9.0 or later.

## Usage and Installation

See [Module Readme](./orderrevocator/README.md)

## Development and Packaging

The module implementation itself can be found in the orderrevocator subfolder, 
as the module must not contain any non-module files such as php-cs-fixer setup or build files.
A Phing build-file is provided for creating an installable module package.

Phing has to be installed globally: the build replaces the module's `vendor/` folder with one without
development packages, which would take a Phing inside it away while it runs. With Composer and Phing in
your `PATH`, run in the repository root:

```bash
composer global require phing/phing   # once; or use the Phing PHAR
phing package                         # creates orderrevocator-<version>.zip
```

The build installs the module's dependencies itself.

## Releasing

1. Set the new version in `orderrevocator/orderrevocator.php` and `build.xml`, add its section to
   `CHANGELOG.md` (`## [1.3.0] - YYYY-MM-DD`), then commit.
2. Tag that commit with the same version number (e.g. `1.3.0`) and push the tag.

The `Release` workflow runs the tests, builds the installable ZIP and attaches it to a GitHub release.
The section in `CHANGELOG.md` becomes the release description.
It fails if the tag and the two version numbers differ, or if that section is missing.

## Reporting issues and suggestions

You can report issues or submit suggestions with this module in the module's repository.

[Click here to report an issue][report-issue].

## License

This module is released under the [Apache License 2.0][Apache-2.0].

[report-issue]: https://github.com/stefanschulz/orderrevocator/issues

[Apache-2.0]: https://www.apache.org/licenses/LICENSE-2.0