# Order Revocator Module for PrestaShop

## About

Module providing a simple revocation function following EU regulations.

## Compatability

Requires PrestaShop 9.0 or later.

## Installation

1. Download the file orderrevocator.zip
2. Go to the PrestaShop administration page
3. Go to 'Modules' » 'Module Manager'
4. Use 'Upload a module' and drop or select the downloaded zip-file
5. The module will be installed

## Stored revocations

Every accepted revocation is stored in the shop database and listed in the back office under
**Orders » Revocations**. The list shows whether the merchant mail and the confirmation to the customer
were sent, and lets you send either again, delete single entries or delete all of them.

Access follows the permissions of the menu entry: *view* to see the list, *edit* to send mails again,
*delete* to delete. As for every module, a restricted profile also needs the view permission for the module.

## Configuration

Open the module's configuration in the Module Manager:

- **Delete after (months)**: stored revocations older than this are deleted. Default 12, at least 1.

PrestaShop has no scheduler of its own. Expired entries are deleted when the next revocation is submitted
or the list is opened. Without either of these nothing is deleted.

## Uninstalling and personal data

Uninstalling or resetting the module **keeps** the stored revocations and the retention setting, so that
no received declaration is lost. Nothing deletes them afterwards. To remove the data, use **Delete all** in
the list before uninstalling, or drop the table `<prefix>orderrevocator_request` yourself.

## Multistore compatibility

Untested.

## Reporting issues

You can report issues with this module in the module's repository. [Click here to report an issue][report-issue].

## License

This module is released under the [Apache License 2.0][Apache-2.0]

## Testing

You can run the test suite locally with:

```bash
composer install    # installs dev dependencies (PHPUnit, php-cs-fixer, ...)
vendor/bin/phpunit   # runs both the Unit and Integration suites
```

The tests run the module's queries on SQLite. If `pdo_sqlite` is not enabled in your `php.ini`, use
`php -d extension=pdo_sqlite vendor/bin/phpunit`.

The CI workflow (`.github/workflows/phpunit.yml`) executes the same command on every push.

[report-issue]: https://github.com/stefanschulz/orderrevocator/issues

[Apache-2.0]: https://www.apache.org/licenses/LICENSE-2.0
