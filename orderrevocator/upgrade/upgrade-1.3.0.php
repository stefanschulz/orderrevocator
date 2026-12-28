<?php

/**
 * Copyright 2026 Stefan Schulz
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @author    Stefan Schulz <schulz@the-loom.de>
 * @copyright 2026 Stefan Schulz
 * @license   http://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 */

use PrestaShop\Module\OrderRevocator\Install\Installer;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.0 stores revocations: add the table, the retention setting and the menu entry.
 * The stylesheet changed as well, and a module upgrade alone does not rebuild the
 * combined CSS of the shop.
 *
 * Only new classes are used here, the module class of the previous version may
 * still be the one in memory.
 */
function upgrade_module_1_3_0(Module $module): bool
{
    require_once __DIR__ . '/../vendor/autoload.php';

    Media::clearCache();

    $installer = new Installer();

    return $installer->installStorage() && $installer->installTab($module->name);
}
