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

use PrestaShop\Module\OrderRevocator\Entity\Definitions;
use PrestaShop\Module\OrderRevocator\Install\Installer;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;

require_once __DIR__ . '/vendor/autoload.php';

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Class OrderRevocator
 */
class OrderRevocator extends Module
{
    public function __construct()
    {
        $this->name = Definitions::MODULE_NAME;
        $this->tab = 'front_office_features';
        $this->version = '1.3.0';
        $this->author = 'Stefan Schulz';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => '9.9.9'];
        $this->bootstrap = true;
        $this->tabs = [(new Installer())->tabDefinition()];

        parent::__construct();

        $this->displayName = $this->trans('Statutory Cancellation Button', [], Definitions::TRANS_ADMIN);
        $this->description = $this->trans('Provides the legally required two-stage cancellation process without mandatory login.', [], Definitions::TRANS_ADMIN);
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook('displayFooter')
            && $this->registerHook('displayHeader')
            && (new Installer())->installStorage();
    }

    /**
     * The stored revocations and the retention period are deliberately kept:
     * "reset" uninstalls first and must not destroy received declarations.
     */
    public function uninstall(): bool
    {
        // the stored revocations stay; the address hashes only served the rate limit
        (new RevocationRepository())->forgetIpHashes();

        return parent::uninstall()
            && $this->unregisterHook('displayFooter')
            && $this->unregisterHook('displayHeader');
    }

    /**
     * Configuration page: how long received revocations are kept.
     */
    public function getContent(): string
    {
        $output = '';

        if (Tools::isSubmit('submit_orderrevocator_settings')) {
            $months = Tools::getValue(RevocationRepository::RETENTION_CONFIG);
            $months = is_string($months) ? trim($months) : '';

            if (ctype_digit($months)
                && (int) $months >= RevocationRepository::RETENTION_MIN_MONTHS
                && (int) $months <= RevocationRepository::RETENTION_MAX_MONTHS
            ) {
                Configuration::updateGlobalValue(RevocationRepository::RETENTION_CONFIG, (int) $months);
                $output .= $this->displayConfirmation($this->trans('Settings updated.', [], Definitions::TRANS_ADMIN));
            } else {
                $output .= $this->displayError($this->trans('Please, enter a number of months, at least 1.', [], Definitions::TRANS_ADMIN));
            }
        }

        return $output . $this->renderSettingsForm();
    }

    private function renderSettingsForm(): string
    {
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->submit_action = 'submit_orderrevocator_settings';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->fields_value[RevocationRepository::RETENTION_CONFIG] = (new RevocationRepository())->retentionMonths();

        return $helper->generateForm([[
            'form' => [
                'legend' => ['title' => $this->trans('Stored revocations', [], Definitions::TRANS_ADMIN)],
                'input' => [[
                    'type' => 'text',
                    'name' => RevocationRepository::RETENTION_CONFIG,
                    'label' => $this->trans('Delete after (months)', [], Definitions::TRANS_ADMIN),
                    'desc' => $this->trans('Older revocations are deleted when the next one is submitted or the list is opened.', [], Definitions::TRANS_ADMIN),
                    'class' => 'fixed-width-sm',
                    'required' => true,
                ]],
                'submit' => ['title' => $this->trans('Save', [], Definitions::TRANS_ADMIN)],
                'buttons' => [[
                    'href' => $this->context->link->getAdminLink(Installer::TAB_CLASS),
                    'title' => $this->trans('Show revocations', [], Definitions::TRANS_ADMIN),
                    'icon' => 'process-icon-preview',
                ]],
            ],
        ]]);
    }

    /**
     * Hook for the footer button (Step 1)
     *
     * @noinspection PhpUnused
     */
    public function hookDisplayFooter($params): string
    {
        // Link to frontend controller
        $revocation_url = $this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form');

        $this->context->smarty->assign([
            'revocation_url' => $revocation_url,
        ]);

        return $this->fetch('module:' . Definitions::MODULE_NAME . '/views/templates/hook/footer_link.tpl');
    }

    /**
     * Hook for adding stylesheet
     *
     * @noinspection PhpUnused
     */
    public function hookDisplayHeader(): void
    {
        $this->context->controller->registerStylesheet(
            'modules-orderrevocator-css',
            'modules/' . $this->name . '/views/css/orderrevocator.css',
            [
                'media' => 'all',
                'priority' => 150,
            ]
        );
    }
}
