<?php

declare(strict_types=1);

// The module's queries run against an in-memory SQLite database.
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "The tests need the pdo_sqlite extension. Enable it in php.ini or run:\n    php -d extension=pdo_sqlite vendor/bin/phpunit\n");
    exit(1);
}

// Autoload Composer dependencies (installed in the module folder).
require_once __DIR__ . '/../vendor/autoload.php';

// Define PrestaShop constants the module files check for, so they can be
// require()'d outside of a real shop installation.
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '9.1.0'); // dummy version for testing purposes
}

if (!defined('_DB_PREFIX_')) {
    define('_DB_PREFIX_', 'ps_');
}

if (!defined('_PS_MODULE_DIR_')) {
    define('_PS_MODULE_DIR_', sys_get_temp_dir() . '/orderrevocator-tests-modules/');
}

if (!defined('_MYSQL_ENGINE_')) {
    define('_MYSQL_ENGINE_', 'InnoDB');
}

if (!defined('_COOKIE_KEY_')) {
    define('_DB_NAME_', 'prestashop_test');
define('_COOKIE_KEY_', 'unit-test-cookie-key');
}

// Minimal stand-ins for the PrestaShop core classes this module depends on.
require_once __DIR__ . '/Mocks/PrestaShopMock.php';
require_once __DIR__ . '/Mocks/DbMock.php';
require_once __DIR__ . '/Mocks/AdminMock.php';

// Load the module's own classes, which composer's classmap autoloader
// would otherwise only resolve lazily on first use.
require_once __DIR__ . '/../controllers/front/form.php';
require_once __DIR__ . '/../orderrevocator.php';
require_once __DIR__ . '/../controllers/admin/AdminOrderRevocatorRequestsController.php';
require_once __DIR__ . '/../upgrade/upgrade-1.3.0.php';
