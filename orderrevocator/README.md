# Order Revocator Module for PrestaShop

## About

Module providing a simple revocation function following EU regulations.

## Compatibility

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

## Limits against misuse

The form sends mail to whatever address is typed in, so accepted revocations are limited:

- at most 10 per hour from one IP address (with IPv6: from one /64 network),
- at most 3 per hour to one e-mail address,
- the same order reference with the same e-mail address only once within 90 seconds.

A refused visitor keeps the input and is shown how to contact the shop. The values are constants in
`src/Entity/Definitions.php`. These limits do not stop someone who spreads requests over many IP
addresses and many recipients.

The IP address is never stored, only a hash keyed with the shop's secret, and that is emptied after 24
hours (on the next submission or when the list is opened).

**Behind a proxy or CDN:** the module asks PrestaShop for the visitor's address. PrestaShop reads
`X-Forwarded-For` only if the request comes from a private or loopback IPv4 address. If your proxy or
CDN connects from a public or IPv6 address, configure the web server to restore the visitor's address
(for example Apache `mod_remoteip` or nginx `real_ip`), otherwise all visitors behind it share one limit.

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
