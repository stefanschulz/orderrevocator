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
use PrestaShopBundle\Translation\DomainNormalizer;

/**
 * Class OrderRevocatorFormModuleFrontController
 */
class OrderRevocatorFormModuleFrontController extends ModuleFrontController
{
    /** @var array<string, string> what the visitor typed, to fill the form again */
    private $formValues = [
        'customer_name' => '',
        'order_reference' => '',
        'customer_email' => '',
        'message' => '',
    ];

    /**
     * @throws PrestaShopException
     */
    public function initContent(): void
    {
        parent::initContent();

        // form sent?
        if (Tools::isSubmit('submit_revocation')) {
            $this->handleRevocationSubmit();
        } else {
            // remember when the (empty) form was handed to the visitor, used to rate-limit submissions
            $this->context->cookie->orderrevocator_rendered_at = time();
            $this->context->cookie->write();
        }

        $this->context->smarty->assign([
            'action_url' => $this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form'),
            'errors' => $this->errors,
            'form_values' => $this->formValues,
            'max_length' => [
                'customer_name' => Definitions::MAX_LENGTH_NAME,
                'order_reference' => Definitions::MAX_LENGTH_ORDER_REFERENCE,
                'customer_email' => Definitions::MAX_LENGTH_EMAIL,
                'message' => Definitions::MAX_LENGTH_MESSAGE,
            ],
            'success' => (bool) Tools::getValue('success'),
            'token' => Tools::getToken(false),
        ]);

        $this->setTemplate('module:' . Definitions::MODULE_NAME . '/views/templates/front/form.tpl');
    }

    protected function handleRevocationSubmit(): void
    {
        $input = [];
        foreach (array_keys($this->formValues) as $field) {
            $input[$field] = $this->readField($field);
            $this->formValues[$field] = (string) $input[$field];
        }

        // bot protection, check honeypot
        if (!empty(Tools::getValue('website_hp'))) {
            Tools::redirect($this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form', ['success' => 1]));
        }

        // bot protection, reject submissions that arrive faster than a human could fill the form
        $renderedAt = (int) $this->context->cookie->orderrevocator_rendered_at;
        if ($renderedAt === 0 || (time() - $renderedAt) < Definitions::RATE_LIMIT_MIN_FILL_SECONDS) {
            Tools::redirect($this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form', ['success' => 1]));
        }

        // rate limit, avoid repeated submissions from the same visitor in quick succession
        $lastSubmitAt = (int) $this->context->cookie->orderrevocator_last_submit_at;
        if ($lastSubmitAt !== 0 && (time() - $lastSubmitAt) < Definitions::RATE_LIMIT_COOLDOWN_SECONDS) {
            $this->errors[] = $this->trans('You have already submitted a cancellation request recently. Please wait a moment and try again, or contact us directly if this is urgent.', [], Definitions::TRANS_SHOP);

            return;
        }

        // form protection
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->errors[] = $this->trans('Invalid security token.', [], Definitions::TRANS_SHOP);

            return;
        }

        // validate input
        $customerName = $input['customer_name'];
        $orderReference = $input['order_reference'];
        $customerEmail = $input['customer_email'];
        $message = $input['message'];

        if (empty($customerName) || !Validate::isName($customerName) || $this->isLongerThan($customerName, Definitions::MAX_LENGTH_NAME)) {
            $this->errors[] = $this->trans('Please, enter a valid name.', [], Definitions::TRANS_SHOP);
        }

        if (empty($customerEmail) || !Validate::isEmail($customerEmail) || $this->isLongerThan($customerEmail, Definitions::MAX_LENGTH_EMAIL)) {
            $this->errors[] = $this->trans('Please, enter a valid email address.', [], Definitions::TRANS_SHOP);
        }

        if (empty($orderReference) || !Validate::isReference($orderReference)) {
            $this->errors[] = $this->trans('The order reference contains invalid characters.', [], Definitions::TRANS_SHOP);
        } elseif ($this->isLongerThan($orderReference, Definitions::MAX_LENGTH_ORDER_REFERENCE)) {
            $this->errors[] = $this->trans('The order reference is too long (maximum 64 characters).', [], Definitions::TRANS_SHOP);
        }

        if ($message === null) {
            $this->errors[] = $this->trans('Please, enter a valid message.', [], Definitions::TRANS_SHOP);
        } elseif ($this->isLongerThan($message, Definitions::MAX_LENGTH_MESSAGE)) {
            $this->errors[] = $this->trans('Your message is too long (maximum 5000 characters).', [], Definitions::TRANS_SHOP);
        }

        if (!empty($this->errors)) {
            return;
        }

        // all is fine, send the mails
        $this->sendMails($customerName, $orderReference, $customerEmail, $message);

        // start the cooldown for this visitor
        $this->context->cookie->orderrevocator_last_submit_at = time();
        $this->context->cookie->write();

        // redirect, avoid page refresh duplicate submits
        Tools::redirect($this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form', ['success' => 1]));
    }

    /**
     * A submitted value as trimmed string with unix line breaks, or null if the
     * request sent something else, e.g. an array (customer_name[]=a).
     */
    private function readField(string $key): ?string
    {
        $value = Tools::getValue($key, '');

        if (!is_string($value)) {
            return null;
        }

        // browsers send CRLF but count a line break as one character for maxlength
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    private function isLongerThan(string $value, int $limit): bool
    {
        return mb_strlen($value, 'UTF-8') > $limit;
    }

    /**
     * Send mails to customer and admin.
     *
     * @param string $customerName
     * @param string $orderReference
     * @param string $customerEmail
     * @param string $message
     *
     * @return void
     */
    public function sendMails(string $customerName, string $orderReference, string $customerEmail, string $message): void
    {
        // prepare e-mails
        $timestamp = date('Y-m-d H:i:s');
        $mailVars = [
            '{customer_name}' => htmlspecialchars($customerName),
            '{customer_email}' => htmlspecialchars($customerEmail),
            '{order_reference}' => htmlspecialchars($orderReference),
            '{message}' => nl2br(htmlspecialchars($message)),
            '{timestamp}' => $timestamp,
        ];

        // customer confirmation
        Mail::Send(
            (int) $this->context->language->id,
            'revocation_customer',
            $this->trans('Confirmation of your cancellation request', [], Definitions::TRANS_ADMIN),
            $mailVars,
            $customerEmail,
            $customerName,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . Definitions::MODULE_NAME . '/mails/',
            true
        );

        // shop admin notification
        $shopEmail = (string) Configuration::get('PS_SHOP_EMAIL');
        $shopName = (string) Configuration::get('PS_SHOP_NAME');
        Mail::Send(
            (int) $this->context->language->id,
            'revocation_admin',
            $this->trans('New cancellation request received: ', [], Definitions::TRANS_ADMIN) . $orderReference,
            $mailVars,
            $shopEmail,
            $shopName,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . Definitions::MODULE_NAME . '/mails/',
            true
        );
    }
}
