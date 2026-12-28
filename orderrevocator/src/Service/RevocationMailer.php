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

namespace PrestaShop\Module\OrderRevocator\Service;

use Configuration;
use Language;
use Mail;
use PrestaShop\Module\OrderRevocator\Entity\Definitions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The two mails of a revocation: to the merchant and to the customer. Used when
 * it is submitted and when the merchant resends it from the back office.
 */
class RevocationMailer
{
    /** @var object the PrestaShop context, builds a translator for any language */
    private $context;

    public function __construct(object $context)
    {
        $this->context = $context;
    }

    /**
     * @param array<string, mixed> $revocation the stored columns (id_shop, id_lang, customer_name, ...)
     */
    public function sendToCustomer(array $revocation): bool
    {
        $idLang = (int) $revocation['id_lang'];

        return $this->send(
            $idLang,
            'revocation_customer',
            $this->translatorFor($idLang)->trans('Confirmation of your cancellation request', [], Definitions::TRANS_ADMIN),
            $this->templateVars($revocation),
            (string) $revocation['customer_email'],
            (string) $revocation['customer_name'],
            (int) $revocation['id_shop']
        );
    }

    /**
     * Written in the shop's default language, whatever language the customer used.
     * Answering it reaches the customer.
     *
     * @param array<string, mixed> $revocation
     */
    public function sendToMerchant(array $revocation): bool
    {
        $idShop = (int) $revocation['id_shop'];
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);

        return $this->send(
            $idLang,
            'revocation_admin',
            $this->translatorFor($idLang)->trans('New cancellation request received: ', [], Definitions::TRANS_ADMIN) . $revocation['order_reference'],
            $this->templateVars($revocation),
            (string) Configuration::get('PS_SHOP_EMAIL', null, null, $idShop),
            (string) Configuration::get('PS_SHOP_NAME', null, null, $idShop),
            $idShop,
            (string) $revocation['customer_email'],
            (string) $revocation['customer_name']
        );
    }

    /** A translator for the language the mail is written in, not the one of the request. */
    private function translatorFor(int $idLang): object
    {
        return $this->context->getTranslatorFromLocale((new Language($idLang))->locale);
    }

    /**
     * PrestaShop fills the same variables into the .html and the .txt template.
     * The .html templates use the escaped values, the .txt templates the ones
     * ending in _txt, which are exactly what the customer typed.
     *
     * @param array<string, mixed> $revocation
     *
     * @return array<string, string>
     */
    private function templateVars(array $revocation): array
    {
        $name = (string) $revocation['customer_name'];
        $email = (string) $revocation['customer_email'];
        $orderReference = (string) $revocation['order_reference'];
        $message = (string) $revocation['message'];

        return [
            '{customer_name}' => htmlspecialchars($name),
            '{customer_email}' => htmlspecialchars($email),
            '{order_reference}' => htmlspecialchars($orderReference),
            '{message}' => nl2br(htmlspecialchars($message)),
            '{customer_name_txt}' => $name,
            '{customer_email_txt}' => $email,
            '{order_reference_txt}' => $orderReference,
            '{message_txt}' => $message,
            '{timestamp}' => (string) $revocation['date_add'],
        ];
    }

    /**
     * @param array<string, string> $templateVars
     */
    private function send(int $idLang, string $template, string $subject, array $templateVars, string $to, string $toName, int $idShop, ?string $replyTo = null, string $replyToName = ''): bool
    {
        // Mail::Send() reports success when the shop has e-mails switched off
        if ((int) Configuration::get('PS_MAIL_METHOD', null, null, $idShop) === Mail::METHOD_DISABLE) {
            return false;
        }

        try {
            return (bool) Mail::Send(
                $idLang,
                $template,
                $subject,
                $templateVars,
                $to,
                $toName,
                null,
                null,
                null,
                null,
                _PS_MODULE_DIR_ . Definitions::MODULE_NAME . '/mails/',
                false, // never die(): a failed mail must not end the request
                $idShop,
                null,
                $replyTo,
                $replyToName
            );
        } catch (\Throwable $e) {
            return false;
        }
    }
}
