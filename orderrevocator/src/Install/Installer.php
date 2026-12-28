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
declare(strict_types=1);

namespace PrestaShop\Module\OrderRevocator\Install;

use Configuration;
use Language;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;
use Tab;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What a new installation and the upgrade from 1.2.x have in common.
 */
class Installer
{
    public const TAB_CLASS = 'AdminOrderRevocatorRequests';
    private const TAB_PARENT = 'AdminParentOrders';
    private const TAB_NAMES = ['en' => 'Revocations', 'de' => 'Widerrufe'];
    private const TAB_WORDING_DOMAIN = 'Modules.Orderrevocator.Orderrevocator';

    /**
     * The menu entry in the form of Module::$tabs.
     *
     * @return array<string, mixed>
     */
    public function tabDefinition(): array
    {
        return [
            'class_name' => self::TAB_CLASS,
            'parent_class_name' => self::TAB_PARENT,
            'name' => self::TAB_NAMES,
            'wording' => self::TAB_NAMES['en'],
            'wording_domain' => self::TAB_WORDING_DOMAIN,
        ];
    }

    /**
     * The table and the default settings. An existing table and an existing
     * retention period are kept, so that resetting the module loses nothing.
     */
    public function installStorage(): bool
    {
        if (!(new RevocationRepository())->createTable()) {
            return false;
        }

        if (!Configuration::getGlobalValue(RevocationRepository::RETENTION_CONFIG)) {
            return (bool) Configuration::updateGlobalValue(
                RevocationRepository::RETENTION_CONFIG,
                RevocationRepository::RETENTION_DEFAULT_MONTHS
            );
        }

        return true;
    }

    /**
     * PrestaShop registers Module::$tabs on installation only, so an upgrade
     * has to add the menu entry itself.
     */
    public function installTab(string $moduleName): bool
    {
        if (Tab::getIdFromClassName(self::TAB_CLASS)) {
            return true;
        }

        $definition = $this->tabDefinition();
        $tab = new Tab();
        $tab->class_name = $definition['class_name'];
        $tab->module = $moduleName;
        $tab->id_parent = (int) Tab::getIdFromClassName($definition['parent_class_name']);
        $tab->active = true;
        $tab->enabled = true;
        $tab->wording = $definition['wording'];
        $tab->wording_domain = $definition['wording_domain'];
        $tab->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = self::TAB_NAMES[$language['iso_code']] ?? self::TAB_NAMES['en'];
        }

        return (bool) $tab->add();
    }
}
