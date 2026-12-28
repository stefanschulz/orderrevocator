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
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;
use PrestaShop\Module\OrderRevocator\Service\RevocationMailer;

if (!defined('_PS_VERSION_')) {
    exit;
}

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

    /** @var bool whether to show that the revocation was received; $success belongs to the parent class */
    private $confirmed = false;

    /** @var string|null receipt time of a revocation whose confirmation mail failed */
    private $unconfirmedSince;

    /** @var bool show the shop's contact details next to the errors */
    private $offerContact = false;

    /** @var int|null when the visitor first received the form they submitted */
    private $formRenderedAt;

    /**
     * @throws PrestaShopException
     */
    public function initContent(): void
    {
        parent::initContent();

        // form sent? By POST only, so that name, address and message never end up in a URL
        if (Tools::isSubmit('submit_revocation') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->handleRevocationSubmit();
        } else {
            // the confirmation of a submission is shown once; the address alone cannot bring it up
            $this->confirmed = (bool) $this->context->cookie->orderrevocator_confirm;
            unset($this->context->cookie->orderrevocator_confirm);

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
            'success' => $this->confirmed,
            'token' => Tools::getToken(false),
            'rendered_at' => $this->signedTimestamp($this->formRenderedAt ?? time()),
            'unconfirmed_since' => $this->unconfirmedSince,
            'offer_contact' => $this->offerContact,
            'contact_email' => (string) Configuration::get('PS_SHOP_EMAIL'),
            'contact_url' => $this->context->link->getPageLink('contact', true),
        ]);

        $this->setTemplate('module:' . Definitions::MODULE_NAME . '/views/templates/front/form.tpl');
    }

    /**
     * @return array<string, mixed> the page variables of the theme, with a title of our own
     */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['title'] = $this->pageTitle();

        // a title the merchant has set under "SEO & URLs" stays
        $custom = Meta::getMetaByPage($this->getPageName(), $this->context->language->id);
        if (empty($custom['title'])) {
            $page['meta']['title'] = $this->pageTitle();
        }

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->pageTitle(),
            'url' => $this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form'),
        ];

        return $breadcrumb;
    }

    private function pageTitle(): string
    {
        return $this->trans('Revoke order', [], Definitions::TRANS_SHOP);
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
            // answer as if it had worked
            $this->confirm();

            return;
        }

        // there is no scheduler in PrestaShop, so every submission cleans up
        (new RevocationRepository())->purgeExpired();

        // bot protection, ask again if the form came back faster than a human could fill it.
        // Never swallow such a submission: it may be autofill, or a browser without cookies.
        $renderedAt = $this->submittedTimestamp() ?: (int) $this->context->cookie->orderrevocator_rendered_at;
        if ($renderedAt === 0 || (time() - $renderedAt) < Definitions::RATE_LIMIT_MIN_FILL_SECONDS) {
            // keep the first timestamp, so that submitting again succeeds
            $this->formRenderedAt = $renderedAt ?: time();
            $this->errors[] = $this->trans('Please check your details and submit the form again.', [], Definitions::TRANS_SHOP);

            return;
        }
        $this->formRenderedAt = $renderedAt;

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

        if (!$this->isAcceptableName($customerName)) {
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

        $this->acceptRevocation($customerName, $orderReference, $customerEmail, $message);
    }

    /**
     * What is stored has been received. The mails are reported to the customer
     * only as far as they really went out.
     */
    private function acceptRevocation(string $customerName, string $orderReference, string $customerEmail, string $message): void
    {
        $receivedAt = date('Y-m-d H:i:s');
        $repository = new RevocationRepository();
        $ipHash = $this->ipHash();
        $revocation = $this->revocation($customerName, $orderReference, $customerEmail, $message, $receivedAt) + ['ip_hash' => $ipHash];

        // checking the limits and storing must not be interleaved with another request
        [$refusal, $id] = $repository->exclusively(function () use ($repository, $revocation, $ipHash): array {
            $refusal = $this->refusal($repository, $revocation['customer_email'], $revocation['order_reference'], $ipHash);

            return [$refusal, $refusal === null ? $repository->add($revocation) : 0];
        });

        if ($refusal !== null) {
            $this->errors[] = $refusal;
            $this->offerContact = true;

            return;
        }

        if ($id > 0) {
            $sent = $this->sendMails($customerName, $orderReference, $customerEmail, $message, $receivedAt);
            $repository->setMailStatus($id, $sent['merchant'], $sent['customer']);

            if (!$sent['merchant'] || !$sent['customer']) {
                $this->log('orderrevocator: a mail for revocation #' . $id . ' could not be sent', $id);
            }
        } else {
            // without a record the merchant only learns of it by mail: try that one first
            $sent = $this->sendMails($customerName, $orderReference, $customerEmail, $message, $receivedAt, true);
            $this->log('orderrevocator: a revocation could not be stored');

            if (!$sent['merchant']) {
                $this->errors[] = $this->trans('Your cancellation could not be submitted. Please try again later or contact us directly.', [], Definitions::TRANS_SHOP);
                $this->offerContact = true;

                return;
            }
        }

        if (!$sent['customer']) {
            // no redirect: this message must not be reachable by a link
            $this->unconfirmedSince = $receivedAt;

            return;
        }

        $this->confirm();
    }

    /**
     * Tells the visitor once that the revocation was received.
     */
    private function confirm(): void
    {
        // without cookies nothing survives a redirect: confirm in the answer to the submission
        if (!$this->context->cookie->orderrevocator_rendered_at) {
            $this->confirmed = true;

            return;
        }

        // redirect, so that reloading the page does not submit again
        $this->context->cookie->orderrevocator_confirm = 1;
        $this->context->cookie->write();
        Tools::redirect($this->context->link->getModuleLink(Definitions::MODULE_NAME, 'form', ['success' => 1]));
    }

    /**
     * The limits are checked against the stored revocations, so dropping cookies does not reset them.
     *
     * @return string|null why this revocation is not accepted right now, for the visitor to read
     */
    private function refusal(RevocationRepository $repository, string $customerEmail, string $orderReference, string $ipHash): ?string
    {
        if ($repository->hasRecent($customerEmail, $orderReference, Definitions::RATE_LIMIT_COOLDOWN_SECONDS)) {
            return $this->trans('You have already submitted a cancellation for this order reference. Please wait a moment and try again, or contact us directly if this is urgent.', [], Definitions::TRANS_SHOP);
        }

        $window = Definitions::RATE_LIMIT_WINDOW_SECONDS;
        if ($repository->countRecentByEmail($customerEmail, $window) >= Definitions::RATE_LIMIT_MAX_PER_EMAIL
            || ($ipHash !== '' && $repository->countRecentByIpHash($ipHash, $window) >= Definitions::RATE_LIMIT_MAX_PER_IP)) {
            return $this->trans('Too many cancellation requests have been sent in the last hour. Please try again later or contact us directly.', [], Definitions::TRANS_SHOP);
        }

        return null;
    }

    /**
     * The visitor's address as a keyed hash, the address itself is never stored.
     * Behind a proxy with a public address the web server has to restore the
     * visitor's address, see README.
     */
    private function ipHash(): string
    {
        $address = (string) Tools::getRemoteAddr();

        return $address === '' ? '' : hash_hmac('sha256', 'ip|' . $this->limitedAddress($address), _COOKIE_KEY_);
    }

    /**
     * What the limit counts as one visitor. An IPv6 connection usually has a whole
     * /64 network to pick addresses from, so for IPv6 that network counts as one.
     */
    private function limitedAddress(string $address): string
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($address);

        // an IPv4 address written as IPv6 (::ffff:a.b.c.d) stays a single address
        if ($packed === false || str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return $address;
        }

        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /**
     * @return array<string, mixed> the columns of a stored revocation
     */
    private function revocation(string $customerName, string $orderReference, string $customerEmail, string $message, string $receivedAt): array
    {
        return [
            'id_shop' => (int) $this->context->shop->id,
            'id_lang' => (int) $this->context->language->id,
            'customer_name' => $customerName,
            'customer_email' => $customerEmail,
            'order_reference' => $orderReference,
            'message' => $message,
            'date_add' => $receivedAt,
        ];
    }

    private function log(string $message, ?int $id = null): void
    {
        // no customer data in the log, only the ID of the record
        PrestaShopLogger::addLog($message, 3, null, 'OrderRevocator', $id, true);
    }

    /**
     * The render time as a value for a hidden field, signed so it cannot be made up.
     * It works without cookies.
     */
    private function signedTimestamp(int $time): string
    {
        return $time . '.' . hash_hmac('sha256', Definitions::MODULE_NAME . '|' . $time, _COOKIE_KEY_);
    }

    /**
     * @return int the time from the submitted form, 0 if missing or not signed by this shop
     */
    private function submittedTimestamp(): int
    {
        $value = (string) $this->readField('rendered_at');
        $time = (int) strtok($value, '.');

        return $time > 0 && hash_equals($this->signedTimestamp($time), $value) ? $time : 0;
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

    /**
     * Whatever a person or company is called. Validate::isName() is made for
     * customer accounts and rejects digits and brackets, which must not keep
     * anyone from revoking. The name is escaped wherever it is shown.
     */
    private function isAcceptableName(?string $name): bool
    {
        // preg_match() returns false for invalid UTF-8, which is refused as well
        return $name !== null && $name !== ''
            && !$this->isLongerThan($name, Definitions::MAX_LENGTH_NAME)
            && preg_match('/[\p{Cc}<>]/u', $name) === 0;
    }

    private function isLongerThan(string $value, int $limit): bool
    {
        return mb_strlen($value, 'UTF-8') > $limit;
    }

    /**
     * Send mails to customer and merchant, independently of each other.
     *
     * @param string|null $receivedAt when the revocation came in, now by default
     * @param bool $merchantFirst send the confirmation only if the merchant mail went out
     *
     * @return array{merchant: bool, customer: bool} which of the two mails were sent
     */
    public function sendMails(string $customerName, string $orderReference, string $customerEmail, string $message, ?string $receivedAt = null, bool $merchantFirst = false): array
    {
        $revocation = $this->revocation($customerName, $orderReference, $customerEmail, $message, $receivedAt ?? date('Y-m-d H:i:s'));
        $mailer = new RevocationMailer($this->context);

        if ($merchantFirst) {
            $merchant = $mailer->sendToMerchant($revocation);

            return ['merchant' => $merchant, 'customer' => $merchant && $mailer->sendToCustomer($revocation)];
        }

        $customer = $mailer->sendToCustomer($revocation);

        return ['merchant' => $mailer->sendToMerchant($revocation), 'customer' => $customer];
    }
}
