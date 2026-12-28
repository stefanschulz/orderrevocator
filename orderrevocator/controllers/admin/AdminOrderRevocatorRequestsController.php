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

use PrestaShop\Module\OrderRevocator\Entity\Definitions;
use PrestaShop\Module\OrderRevocator\Install\Installer;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;
use PrestaShop\Module\OrderRevocator\Service\RevocationMailer;

if (!defined('_PS_VERSION_')) {
    exit;
}

// the classes above are needed before the parent constructor loads the module
require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * Back office list of the received revocations. Access is governed by the
 * permissions of its menu entry.
 */
class AdminOrderRevocatorRequestsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = RevocationRepository::TABLE;
        $this->identifier = RevocationRepository::PRIMARY_KEY;
        $this->list_no_link = true;

        parent::__construct();

        // newest first
        $this->_defaultOrderBy = 'date_add';
        $this->_defaultOrderWay = 'DESC';
        $this->_where = Shop::addSqlRestriction(false, 'a');

        $this->addRowAction('resendmerchant');
        $this->addRowAction('resendcustomer');
        $this->addRowAction('remove');

        $status = [
            RevocationRepository::MAIL_PENDING => $this->trans('Not sent', [], Definitions::TRANS_ADMIN),
            RevocationRepository::MAIL_SENT => $this->trans('Sent', [], Definitions::TRANS_ADMIN),
            RevocationRepository::MAIL_FAILED => $this->trans('Failed', [], Definitions::TRANS_ADMIN),
        ];

        // plain columns are escaped by the list template, callbacks have to do it themselves
        $this->fields_list = [
            'date_add' => ['title' => $this->trans('Received', [], Definitions::TRANS_ADMIN), 'type' => 'datetime', 'filter_key' => 'a!date_add'],
            'order_reference' => ['title' => $this->trans('Order reference', [], Definitions::TRANS_ADMIN)],
            'customer_email' => ['title' => $this->trans('E-mail', [], Definitions::TRANS_ADMIN)],
            'customer_name' => ['title' => $this->trans('Name', [], Definitions::TRANS_ADMIN)],
            'message' => ['title' => $this->trans('Message', [], Definitions::TRANS_ADMIN), 'callback' => 'renderMessage', 'search' => false, 'orderby' => false],
            'merchant_mail_status' => [
                'title' => $this->trans('Merchant mail', [], Definitions::TRANS_ADMIN),
                'callback' => 'renderMailStatus',
                'type' => 'select',
                'list' => $status,
                'filter_key' => 'a!merchant_mail_status',
                'filter_type' => 'int',
            ],
            'customer_mail_status' => [
                'title' => $this->trans('Confirmation', [], Definitions::TRANS_ADMIN),
                'callback' => 'renderMailStatus',
                'type' => 'select',
                'list' => $status,
                'filter_key' => 'a!customer_mail_status',
                'filter_type' => 'int',
            ],
        ];
    }

    public function initToolbar(): void
    {
        parent::initToolbar();
        // revocations only come in through the shop
        unset($this->toolbar_btn['new']);
    }

    public function renderList()
    {
        (new RevocationRepository())->purgeExpired();

        return parent::renderList() . $this->renderRemoveAllForm();
    }

    public function postProcess()
    {
        $action = Tools::getValue('revocationAction');

        if (!$action) {
            return parent::postProcess();
        }

        $id = (int) Tools::getValue(RevocationRepository::PRIMARY_KEY);

        switch ($action) {
            case 'resendMerchant':
            case 'resendCustomer':
                return $this->resend($id, $action === 'resendMerchant');
            case 'remove':
                return $this->remove($id);
            case 'removeAll':
                return $this->removeAll();
        }

        return false;
    }

    public function initContent(): void
    {
        $result = Tools::getValue('revocationResult');

        if ($result === 'sent') {
            $this->confirmations[] = $this->trans('The e-mail has been sent.', [], Definitions::TRANS_ADMIN);
        } elseif ($result === 'failed') {
            $this->errors[] = $this->trans('The e-mail could not be sent. Please check the e-mail settings of the shop.', [], Definitions::TRANS_ADMIN);
        } elseif ($result === 'removed') {
            $this->confirmations[] = $this->trans('Successful deletion.', [], 'Admin.Notifications.Success');
        }

        parent::initContent();
    }

    public function renderMessage($message, array $row): string
    {
        return '<div style="max-width:320px;max-height:7.5em;overflow:auto;white-space:pre-wrap;word-break:break-word">'
            . htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }

    public function renderMailStatus($status, array $row): string
    {
        $status = (int) $status;
        if ($status === RevocationRepository::MAIL_SENT) {
            return '<span class="badge badge-success">' . $this->escape($this->trans('Sent', [], Definitions::TRANS_ADMIN)) . '</span>';
        }
        if ($status === RevocationRepository::MAIL_FAILED) {
            return '<span class="badge badge-danger"><i class="icon-warning-sign"></i> ' . $this->escape($this->trans('Failed', [], Definitions::TRANS_ADMIN)) . '</span>';
        }

        return '<span class="badge badge-warning">' . $this->escape($this->trans('Not sent', [], Definitions::TRANS_ADMIN)) . '</span>';
    }

    public function displayResendmerchantLink($token, $id): string
    {
        return $this->actionLink('resendMerchant', (int) $id, $this->trans('Resend merchant mail', [], Definitions::TRANS_ADMIN));
    }

    public function displayResendcustomerLink($token, $id): string
    {
        return $this->actionLink('resendCustomer', (int) $id, $this->trans('Resend confirmation', [], Definitions::TRANS_ADMIN));
    }

    public function displayRemoveLink($token, $id): string
    {
        return $this->actionLink(
            'remove',
            (int) $id,
            $this->trans('Delete', [], Definitions::TRANS_ADMIN),
            $this->trans('Delete this revocation permanently?', [], Definitions::TRANS_ADMIN)
        );
    }

    private function resend(int $id, bool $toMerchant): bool
    {
        if (!$this->isAllowed('edit')) {
            return false;
        }

        $repository = new RevocationRepository();
        $revocation = $repository->find($id, Shop::getContextListShopID());
        if ($revocation === null) {
            $this->errors[] = $this->trans('This revocation no longer exists.', [], Definitions::TRANS_ADMIN);

            return false;
        }

        $mailer = new RevocationMailer($this->context->getTranslator());
        $sent = $toMerchant ? $mailer->sendToMerchant($revocation) : $mailer->sendToCustomer($revocation);

        // a failed attempt does not take back a mail that had gone out before
        $previous = (int) $revocation[$toMerchant ? 'merchant_mail_status' : 'customer_mail_status'];
        if ($sent || $previous !== RevocationRepository::MAIL_SENT) {
            $repository->setMailStatus($id, $toMerchant ? $sent : null, $toMerchant ? null : $sent);
        }

        return $this->backToList($sent ? 'sent' : 'failed');
    }

    private function remove(int $id): bool
    {
        if (!$this->isAllowed('delete')) {
            return false;
        }

        (new RevocationRepository())->delete($id, Shop::getContextListShopID());

        return $this->backToList('removed');
    }

    private function removeAll(): bool
    {
        // only from the confirmed form below the list
        if (!$this->isAllowed('delete') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }

        (new RevocationRepository())->deleteAll(Shop::getContextListShopID());

        return $this->backToList('removed');
    }

    private function isAllowed(string $permission): bool
    {
        if ($this->access($permission)) {
            return true;
        }

        $this->errors[] = $this->trans('You do not have permission to do this.', [], Definitions::TRANS_ADMIN);

        return false;
    }

    private function backToList(string $result): bool
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(Installer::TAB_CLASS, true, [], ['revocationResult' => $result]));

        return true;
    }

    private function actionLink(string $action, int $id, string $label, ?string $question = null): string
    {
        $url = $this->context->link->getAdminLink(Installer::TAB_CLASS, true, [], [
            'revocationAction' => $action,
            RevocationRepository::PRIMARY_KEY => $id,
        ]);

        // text only: the back office turns an icon in the first action into a button and loses its glyph
        return '<a href="' . $this->escape($url) . '" title="' . $this->escape($label) . '"'
            . ($question === null ? '' : ' onclick="return confirm(' . $this->escape((string) json_encode($question)) . ');"')
            . '>' . $this->escape($label) . '</a>';
    }

    private function renderRemoveAllForm(): string
    {
        if (!$this->access('delete')) {
            return '';
        }

        $url = $this->context->link->getAdminLink(Installer::TAB_CLASS, true, [], ['revocationAction' => 'removeAll']);
        $question = (string) json_encode($this->trans('Delete ALL stored revocations permanently?', [], Definitions::TRANS_ADMIN));

        return '<form method="post" action="' . $this->escape($url) . '" onsubmit="return confirm(' . $this->escape($question) . ');">'
            . '<button type="submit" class="btn btn-default orderrevocator-remove-all"><i class="icon-trash"></i> '
            . $this->escape($this->trans('Delete all', [], Definitions::TRANS_ADMIN))
            . '</button></form>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
