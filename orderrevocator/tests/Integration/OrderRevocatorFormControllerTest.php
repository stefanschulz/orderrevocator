<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\OrderRevocator\Entity\Definitions;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;

class OrderRevocatorFormControllerTest extends TestCase
{
    protected function setUp(): void
    {
        $_POST = [];
        $_GET = [];
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Meta::$pages = [];
        Mail::reset();
        Db::reset();
        (new RevocationRepository())->createTable();
        PrestaShopLogger::$log = [];
        Configuration::$values = [
            'PS_MAIL_METHOD' => '2',
            'PS_LANG_DEFAULT' => '1',
            'PS_SHOP_EMAIL' => 'shop@example.com',
            'PS_SHOP_NAME' => 'Example Shop',
        ];
    }

    private function newController(): OrderRevocatorFormModuleFrontController
    {
        return new OrderRevocatorFormModuleFrontController();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'submit_revocation' => '1',
            'website_hp' => '',
            'token' => Tools::TEST_TOKEN,
            'customer_name' => 'Max Mustermann',
            'order_reference' => 'ORD12345',
            'customer_email' => 'max@example.com',
            'message' => 'Please cancel my order.',
        ], $overrides);
    }

    private function markFormAsRenderedInThePast(OrderRevocatorFormModuleFrontController $controller, int $secondsAgo = 10): void
    {
        $controller->context->cookie->orderrevocator_rendered_at = time() - $secondsAgo;
    }

    public function testFreshPageLoadSeedsTheRenderTimestampCookie(): void
    {
        $controller = $this->newController();
        // No submit_revocation in $_POST/$_GET: this is a plain page load.

        $before = time();
        $controller->initContent();
        $after = time();

        $renderedAt = (int) $controller->context->cookie->orderrevocator_rendered_at;
        $this->assertGreaterThanOrEqual($before, $renderedAt);
        $this->assertLessThanOrEqual($after, $renderedAt);
        $this->assertEmpty(Mail::$log);
        $this->assertEmpty($controller->errors);
    }

    public function testHoneypotFilledRedirectsSilentlyWithoutSendingMail(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload(['website_hp' => 'http://spam.example']);

        try {
            $controller->initContent();
            $this->fail('Expected a redirect.');
        } catch (RedirectException $e) {
            $this->assertStringContainsString('success=1', $e->getUrl());
        }

        $this->assertEmpty(Mail::$log, 'A honeypot hit must never trigger an email.');
    }

    private const ASK_AGAIN = 'Please check your details and submit the form again.';

    private function signed(int $time): string
    {
        return $time . '.' . hash_hmac('sha256', 'orderrevocator|' . $time, _COOKIE_KEY_);
    }

    /** A plain (int) cast would read "1798468400.8e46..." as a float with an exponent. */
    private function timeIn(string $signed): int
    {
        return (int) explode('.', $signed)[0];
    }

    /**
     * Without cookie and without the signed field there is nothing to judge the
     * speed by: the form is shown again instead of silently dropping the input.
     */
    public function testSubmissionWithoutAnyTimestampShowsTheFormAgain(): void
    {
        $controller = $this->newController();
        $_POST = $this->validPayload();

        $controller->initContent();

        $this->assertSame([self::ASK_AGAIN], $controller->errors);
        $this->assertTranslatedWithDomain($controller, self::ASK_AGAIN, Definitions::TRANS_SHOP);
        $this->assertEmpty(Mail::$log);
        $this->assertEmpty($this->records());
        $assigned = $this->assigned($controller);
        $this->assertFalse($assigned['success']);
        $this->assertSame('max@example.com', $assigned['form_values']['customer_email']);
        $this->assertSame('Please cancel my order.', $assigned['form_values']['message']);
        $this->assertEqualsWithDelta(time(), $this->timeIn($assigned['rendered_at']), 2, 'The next submission needs a timestamp.');
    }

    public function testTooFastSubmissionShowsTheFormAgainAndKeepsTheFirstTimestamp(): void
    {
        $first = time() - (Definitions::RATE_LIMIT_MIN_FILL_SECONDS - 1);
        $controller = $this->newController();
        $_POST = $this->validPayload(['rendered_at' => $this->signed($first)]);

        $controller->initContent();

        $this->assertSame([self::ASK_AGAIN], $controller->errors);
        $this->assertEmpty(Mail::$log);
        // handing out a newer timestamp each time could lock a quick visitor in a loop
        $this->assertSame($this->signed($first), $this->assigned($controller)['rendered_at']);
    }

    public function testVisitorWithoutCookiesCanRevoke(): void
    {
        $controller = $this->newController();
        $_POST = $this->validPayload(['rendered_at' => $this->signed(time() - 10)]);

        // no redirect: without cookies the next page would not know about the submission
        $controller->initContent();

        $this->assertTrue($this->assigned($controller)['success']);
        $this->assertSame([], $controller->errors);
        $this->assertCount(1, $this->records());
        $this->assertCount(2, Mail::$log);
    }

    public function testSubmissionByGetOnlyShowsTheForm(): void
    {
        foreach (['GET', 'HEAD'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $controller = $this->newController();
            $this->markFormAsRenderedInThePast($controller);
            $_POST = [];
            // complete and with a valid token, as parameters of the address
            $_GET = $this->validPayload();

            $controller->initContent();

            $this->assertSame([], $controller->errors, $method);
            $this->assertEmpty(Mail::$log, $method);
            $this->assertEmpty($this->records(), $method);
            $assigned = $this->assigned($controller);
            $this->assertFalse($assigned['success'], $method);
            $this->assertSame('', $assigned['form_values']['customer_name'], 'Nothing from the address is put into the form.');
        }
    }

    /** Requests the form page again, with the cookies of an earlier request. */
    private function open(?Cookie $cookie = null, array $query = ['success' => '1']): OrderRevocatorFormModuleFrontController
    {
        $_POST = [];
        $_GET = $query;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $controller = $this->newController();
        if ($cookie !== null) {
            $controller->context->cookie = $cookie;
        }
        $controller->initContent();

        return $controller;
    }

    public function testTheAddressAloneDoesNotShowTheConfirmation(): void
    {
        $this->assertFalse($this->assigned($this->open())['success']);
        $this->assertFalse($this->assigned($this->open(null, ['success' => '1', 'submit_revocation' => '']))['success']);
    }

    public function testTheConfirmationAppearsExactlyOnceAfterASubmission(): void
    {
        [$controller] = $this->submit();
        $cookie = $controller->context->cookie;

        $this->assertTrue($this->assigned($this->open($cookie))['success']);
        // reload, bookmark
        $this->assertFalse($this->assigned($this->open($cookie))['success']);
    }

    public function testHoneypotWithoutCookiesLooksLikeSuccessToo(): void
    {
        $controller = $this->newController();
        $_POST = $this->validPayload(['website_hp' => 'http://spam.example']);

        $controller->initContent();

        $this->assertTrue($this->assigned($controller)['success']);
        $this->assertEmpty(Mail::$log);
        $this->assertEmpty($this->records());
    }

    public function testMadeUpTimestampIsIgnored(): void
    {
        foreach (['', 'abc', (time() - 100) . '.0123', (string) (time() - 100), ['x']] as $value) {
            $controller = $this->newController();
            $_POST = $this->validPayload(['rendered_at' => $value]);

            $controller->initContent();

            $this->assertSame([self::ASK_AGAIN], $controller->errors, var_export($value, true));
        }
        $this->assertEmpty(Mail::$log);
    }

    public function testFreshFormCarriesASignedTimestamp(): void
    {
        $controller = $this->newController();

        $controller->initContent();

        $rendered = $this->assigned($controller)['rendered_at'];
        $this->assertSame($this->signed($this->timeIn($rendered)), $rendered);
        $template = file_get_contents(__DIR__ . '/../../views/templates/front/form.tpl');
        $this->assertStringContainsString('name="rendered_at"', $template);
    }

    private const REPEATED = 'You have already submitted a cancellation for this order reference. Please wait a moment and try again, or contact us directly if this is urgent.';
    private const TOO_MANY = 'Too many cancellation requests have been sent in the last hour. Please try again later or contact us directly.';

    /** Moves every stored revocation into the past. */
    private function age(int $seconds): void
    {
        Db::getInstance()->execute("UPDATE ps_orderrevocator_request SET date_add = '" . date('Y-m-d H:i:s', time() - $seconds) . "'");
    }

    private function assertRefused(string $message, array $overrides): void
    {
        $mails = count(Mail::$log);
        $stored = count($this->records());

        [$controller, $url] = $this->submit($overrides);

        $this->assertNull($url, 'A refused submission must not look successful.');
        $this->assertSame([$message], $controller->errors);
        $this->assertTranslatedWithDomain($controller, $message, Definitions::TRANS_SHOP);
        $this->assertCount($mails, Mail::$log, 'A refused submission sends nothing.');
        $this->assertCount($stored, $this->records());
        $assigned = $this->assigned($controller);
        $this->assertFalse($assigned['success']);
        $this->assertTrue($assigned['offer_contact']);
        $this->assertSame('shop@example.com', $assigned['contact_email']);
        $this->assertSame($overrides['order_reference'] ?? 'ORD12345', $assigned['form_values']['order_reference']);
    }

    private function assertAccepted(array $overrides): void
    {
        [$controller, $url] = $this->submit($overrides);

        $this->assertSame([], $controller->errors);
        $this->assertStringContainsString('success=1', (string) $url);
    }

    public function testCooldownBlocksASecondSubmissionFromTheSameVisitor(): void
    {
        $this->assertAccepted([]);
        $this->age(Definitions::RATE_LIMIT_COOLDOWN_SECONDS - 5);

        // the same order and address, however it is typed, and with fresh cookies
        $this->assertRefused(self::REPEATED, ['order_reference' => 'ord12345', 'customer_email' => 'MAX@Example.com']);

        $this->age(Definitions::RATE_LIMIT_COOLDOWN_SECONDS + 1);
        $this->assertAccepted([]);
    }

    public function testDifferentOrderNumbersPassBackToBack(): void
    {
        $this->assertAccepted(['order_reference' => 'FIRST']);
        $this->assertAccepted(['order_reference' => 'SECOND']);
        // the same order number of another customer is not a repeat either
        $this->assertAccepted(['order_reference' => 'FIRST', 'customer_email' => 'erika@example.com']);
    }

    public function testFourthSubmissionToOneAddressWithinAnHourIsRefused(): void
    {
        for ($i = 1; $i <= Definitions::RATE_LIMIT_MAX_PER_EMAIL; ++$i) {
            $_SERVER['REMOTE_ADDR'] = '203.0.113.' . $i;
            $this->assertAccepted(['order_reference' => 'ORD' . $i, 'customer_email' => 'victim@example.com']);
        }

        $_SERVER['REMOTE_ADDR'] = '203.0.113.99';
        $this->assertSame(3, Definitions::RATE_LIMIT_MAX_PER_EMAIL);
        $this->assertRefused(self::TOO_MANY, ['order_reference' => 'ORD4', 'customer_email' => 'Victim@Example.COM']);
        // other recipients are not affected
        $this->assertAccepted(['order_reference' => 'ORD4']);
    }

    public function testEleventhSubmissionFromOneAddressWithinAnHourIsRefused(): void
    {
        for ($i = 1; $i <= Definitions::RATE_LIMIT_MAX_PER_IP; ++$i) {
            $this->assertAccepted(['order_reference' => 'ORD' . $i, 'customer_email' => "c{$i}@example.com"]);
        }

        $this->assertSame(10, Definitions::RATE_LIMIT_MAX_PER_IP);
        $this->assertRefused(self::TOO_MANY, ['order_reference' => 'ORD11', 'customer_email' => 'c11@example.com']);
        // other visitors are not affected
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $this->assertAccepted(['order_reference' => 'ORD11', 'customer_email' => 'c11@example.com']);
    }

    public function testIpv6AddressesOfOneNetworkShareTheLimit(): void
    {
        for ($i = 1; $i <= Definitions::RATE_LIMIT_MAX_PER_IP; ++$i) {
            $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:' . dechex($i) . '::1';
            $this->assertAccepted(['order_reference' => 'ORD' . $i, 'customer_email' => "c{$i}@example.com"]);
        }

        // another address and another spelling, same /64 network
        $_SERVER['REMOTE_ADDR'] = '2001:0DB8:0001:0002:ffff:ffff:ffff:ffff';
        $this->assertRefused(self::TOO_MANY, ['order_reference' => 'ORD11', 'customer_email' => 'c11@example.com']);
        // the neighbouring network is somebody else
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
        $this->assertAccepted(['order_reference' => 'ORD11', 'customer_email' => 'c11@example.com']);
    }

    public function testIpv4AddressesWrittenAsIpv6AreCountedOneByOne(): void
    {
        for ($i = 1; $i <= Definitions::RATE_LIMIT_MAX_PER_IP; ++$i) {
            $_SERVER['REMOTE_ADDR'] = '::ffff:203.0.113.10';
            $this->assertAccepted(['order_reference' => 'ORD' . $i, 'customer_email' => "c{$i}@example.com"]);
        }

        $_SERVER['REMOTE_ADDR'] = '::ffff:198.51.100.7';
        $this->assertAccepted(['order_reference' => 'ORD11', 'customer_email' => 'c11@example.com']);
    }

    public function testLimitsOnlyCountTheLastHour(): void
    {
        for ($i = 1; $i <= Definitions::RATE_LIMIT_MAX_PER_EMAIL; ++$i) {
            $this->assertAccepted(['order_reference' => 'ORD' . $i]);
        }
        $this->age(Definitions::RATE_LIMIT_WINDOW_SECONDS + 1);

        $this->assertAccepted(['order_reference' => 'ORD4']);
    }

    public function testVisitorAddressIsOnlyStoredAsKeyedHashAndForgottenAfterADay(): void
    {
        $this->assertAccepted([]);

        $stored = $this->records()[0];
        $this->assertSame(hash_hmac('sha256', 'ip|203.0.113.10', _COOKIE_KEY_), $stored['ip_hash']);
        $this->assertStringNotContainsString('203.0.113.10', implode('|', array_map('strval', $stored)));

        (new RevocationRepository())->purgeExpired();
        $this->assertNotNull($this->records()[0]['ip_hash'], 'Still needed for the limit.');

        $this->age(Definitions::IP_HASH_LIFETIME_SECONDS + 1);
        (new RevocationRepository())->purgeExpired();
        $this->assertNull($this->records()[0]['ip_hash']);
        $this->assertSame('max@example.com', $this->records()[0]['customer_email'], 'Only the hash goes.');
    }

    public function testCountingAndStoringHappenUnderALock(): void
    {
        $this->assertAccepted([]);
        $this->assertSame(['GET_LOCK', 'RELEASE_LOCK'], Db::$locks);

        // a refusal releases it too
        $this->assertRefused(self::REPEATED, []);
        $this->assertSame(['GET_LOCK', 'RELEASE_LOCK', 'GET_LOCK', 'RELEASE_LOCK'], Db::$locks);
    }

    public function testInvalidTokenAddsAnErrorWithoutSendingMail(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload(['token' => 'not-the-right-token']);

        $controller->initContent();

        $this->assertEmpty(Mail::$log);
        $this->assertCount(1, $controller->errors);
        $this->assertSame('Invalid security token.', $controller->errors[0]);
        $this->assertTranslatedWithDomain($controller, $controller->errors[0], Definitions::TRANS_SHOP);
    }

    public function testInvalidFieldsAddOneErrorEach(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => 'Max <Mustermann>', // "<" and ">" are refused
            'customer_email' => 'not-an-email',
            'order_reference' => 'ORD<1>', // "<" and ">" are rejected by isReference()
        ]);

        $controller->initContent();

        $this->assertEmpty(Mail::$log);
        $this->assertSame(
            [
                'Please, enter a valid name.',
                'Please, enter a valid email address.',
                'The order reference contains invalid characters.',
            ],
            $controller->errors
        );

        foreach ($controller->errors as $error) {
            $this->assertTranslatedWithDomain($controller, $error, Definitions::TRANS_SHOP);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function namesRejectedByPrestaShopCustomerAccounts(): array
    {
        return [
            'brackets' => ['Anna (geb. Meier)'],
            'digit' => ['Firma 1a'],
            'ordinal' => ['Max Mustermann 2nd'],
            'other punctuation' => ['Müller, Schmidt + Co. KG; "Nord"'],
        ];
    }

    /**
     * @dataProvider namesRejectedByPrestaShopCustomerAccounts
     */
    public function testAnyNameOfAPersonOrCompanyIsAccepted(string $name): void
    {
        $this->assertFalse(Validate::isName($name), 'guard: the account rule would refuse this');

        [$controller, $url] = $this->submit(['customer_name' => $name]);

        $this->assertSame([], $controller->errors);
        $this->assertStringContainsString('success=1', (string) $url);
        $this->assertSame($name, $this->records()[0]['customer_name']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedNames(): array
    {
        return [
            'script' => ['<script>alert(1)</script>'],
            'less than' => ['a < b'],
            'greater than' => ['a > b'],
            'line break' => ["Max\r\nBcc: x@example.com"],
            'tab' => ["Max\tMustermann"],
            'null byte' => ["Max\0Mustermann"],
            'delete' => ["Max\x7F"],
            'invalid utf-8' => ["M\xFCller"],
        ];
    }

    /**
     * @dataProvider refusedNames
     */
    public function testMarkupAndControlCharactersInTheNameAreRefused(string $name): void
    {
        [$controller, $url] = $this->submit(['customer_name' => $name]);

        $this->assertNull($url);
        $this->assertSame(['Please, enter a valid name.'], $controller->errors);
        $this->assertEmpty(Mail::$log);
        $this->assertEmpty($this->records());
    }

    public function testMissingFieldsAreReportedAsInvalid(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => '',
            'customer_email' => '',
            'order_reference' => '',
        ]);

        $controller->initContent();

        $this->assertEmpty(Mail::$log);
        $this->assertCount(3, $controller->errors);
    }

    public function testArrayInputsProduceFieldErrorsInsteadOfACrash(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => ['a'],
            'order_reference' => ['a'],
            'customer_email' => ['a'],
            'message' => ['a'],
        ]);

        $controller->initContent();

        $this->assertEmpty(Mail::$log);
        $this->assertSame(
            [
                'Please, enter a valid name.',
                'Please, enter a valid email address.',
                'The order reference contains invalid characters.',
                'Please, enter a valid message.',
            ],
            $controller->errors
        );
        // the form is shown again, so nothing but strings may reach the template
        $this->assertContainsOnly('string', $controller->context->smarty->assigned['form_values']);
    }

    public function testOverlongInputsAreRejected(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => str_repeat('a', Definitions::MAX_LENGTH_NAME + 1),
            'order_reference' => str_repeat('A', Definitions::MAX_LENGTH_ORDER_REFERENCE + 1),
            'customer_email' => str_repeat('a', 60) . '@' . str_repeat(str_repeat('b', 60) . '.', 4) . 'com',
            'message' => str_repeat('m', Definitions::MAX_LENGTH_MESSAGE + 1),
        ]);

        $controller->initContent();

        $this->assertEmpty(Mail::$log);
        $this->assertSame(
            [
                'Please, enter a valid name.',
                'Please, enter a valid email address.',
                'The order reference is too long (maximum 64 characters).',
                'Your message is too long (maximum 5000 characters).',
            ],
            $controller->errors
        );
    }

    public function testInputsAtTheLimitAreAccepted(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => str_repeat('ä', Definitions::MAX_LENGTH_NAME),
            'order_reference' => str_repeat('A', Definitions::MAX_LENGTH_ORDER_REFERENCE),
            // a textarea sends CRLF, which counts as one character
            'message' => str_repeat("\r\n", 10) . str_repeat('m', 100) . str_repeat("\r\n", 4890) . str_repeat('m', 10),
        ]);

        try {
            $controller->initContent();
            $this->fail('Expected a redirect after a successful submission.');
        } catch (RedirectException $e) {
            $this->assertStringContainsString('success=1', $e->getUrl());
        }

        $this->assertEmpty($controller->errors);
        $this->assertCount(2, Mail::$log);
    }

    public function testFormCarriesTheServerLimitsAsMaxlength(): void
    {
        $template = file_get_contents(__DIR__ . '/../../views/templates/front/form.tpl');

        foreach (['customer_name', 'order_reference', 'customer_email', 'message'] as $field) {
            $this->assertStringContainsString('maxlength="{$max_length.' . $field . '}"', $template);
        }
        $this->assertStringNotContainsString('$smarty.post', $template);
    }

    public function testValidSubmissionSendsBothMails(): void
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload([
            'customer_name' => "O'Brien & Söhne",
            'order_reference' => 'ORD&1',
        ]);

        try {
            $controller->initContent();
            $this->fail('Expected a redirect after a successful submission.');
        } catch (RedirectException $e) {
            $this->assertStringContainsString('success=1', $e->getUrl());
        }

        $this->assertEmpty($controller->errors);
        $this->assertCount(2, Mail::$log, 'Both the customer confirmation and the admin notification must be sent.');

        [$customerMail, $adminMail] = Mail::$log;

        $this->assertSame('revocation_customer', $customerMail['template']);
        $this->assertSame('max@example.com', $customerMail['to']);

        $this->assertSame('revocation_admin', $adminMail['template']);
        $this->assertSame('shop@example.com', $adminMail['to']);
        $this->assertSame('Example Shop', $adminMail['toName']);
        $this->assertStringContainsString('ORD&1', $adminMail['subject']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function records(): array
    {
        return Db::getInstance()->executeS('SELECT * FROM ps_orderrevocator_request ORDER BY id_orderrevocator_request');
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array{0: OrderRevocatorFormModuleFrontController, 1: string|null} the controller and the redirect URL, null if the page was rendered
     */
    private function submit(array $overrides = []): array
    {
        $controller = $this->newController();
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload($overrides);

        try {
            $controller->initContent();
        } catch (RedirectException $e) {
            return [$controller, $e->getUrl()];
        }

        return [$controller, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function assigned(OrderRevocatorFormModuleFrontController $controller): array
    {
        return $controller->context->smarty->assigned;
    }

    public function testStoredAndSentRedirectsToSuccess(): void
    {
        [, $url] = $this->submit(['message' => "He said \"<b>no</b>\" & left\nline two", 'customer_name' => "O'Brien"]);

        $this->assertStringContainsString('success=1', (string) $url);
        [$record] = $this->records();
        // stored as typed, escaping happens wherever it is shown
        $this->assertSame("He said \"<b>no</b>\" & left\nline two", $record['message']);
        $this->assertSame("O'Brien", $record['customer_name']);
        $this->assertSame('ORD12345', $record['order_reference']);
        $this->assertEquals(RevocationRepository::MAIL_SENT, $record['merchant_mail_status']);
        $this->assertEquals(RevocationRepository::MAIL_SENT, $record['customer_mail_status']);
        $this->assertContainsOnly('bool', array_column(Mail::$log, 'die'));
        $this->assertNotContains(true, array_column(Mail::$log, 'die'), 'A failed mail must never end the request.');
    }

    public function testStoredWithFailedMerchantMailStillConfirmsToTheCustomer(): void
    {
        Mail::$results['revocation_admin'] = false;

        [, $url] = $this->submit();

        $this->assertStringContainsString('success=1', (string) $url);
        [$record] = $this->records();
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $record['merchant_mail_status']);
        $this->assertEquals(RevocationRepository::MAIL_SENT, $record['customer_mail_status']);
        $this->assertCount(1, PrestaShopLogger::$log);
        $this->assertSame(1, PrestaShopLogger::$log[0]['objectId']);
        $this->assertStringNotContainsString('max@example.com', PrestaShopLogger::$log[0]['message']);
        $this->assertStringNotContainsString('Mustermann', PrestaShopLogger::$log[0]['message']);
    }

    public function testStoredWithFailedConfirmationDoesNotPromiseAMail(): void
    {
        Mail::$results['revocation_customer'] = false;

        [$controller, $url] = $this->submit();

        $this->assertNull($url, 'There must be no redirect to the success message.');
        $this->assertEmpty($controller->errors);
        [$record] = $this->records();
        $this->assertEquals(RevocationRepository::MAIL_SENT, $record['merchant_mail_status']);
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $record['customer_mail_status']);
        $assigned = $this->assigned($controller);
        $this->assertSame($record['date_add'], $assigned['unconfirmed_since']);
        $this->assertFalse($assigned['success']);
        $this->assertSame('shop@example.com', $assigned['contact_email']);
        $this->assertSame('https://shop.test/contact', $assigned['contact_url']);
    }

    public function testNotStoredButBothMailsSentRedirectsToSuccess(): void
    {
        Db::$failing = ['insert'];

        [, $url] = $this->submit();

        $this->assertStringContainsString('success=1', (string) $url);
        $this->assertSame(['revocation_admin', 'revocation_customer'], array_column(Mail::$log, 'template'));
        $this->assertStringContainsString('could not be stored', PrestaShopLogger::$log[0]['message']);
    }

    public function testNotStoredWithFailedConfirmationDoesNotPromiseAMail(): void
    {
        Db::$failing = ['insert'];
        Mail::$results['revocation_customer'] = false;

        [$controller, $url] = $this->submit();

        $this->assertNull($url);
        $this->assertNotNull($this->assigned($controller)['unconfirmed_since']);
    }

    public function testNeitherStoredNorSentKeepsTheInputAndSaysSo(): void
    {
        Db::$failing = ['insert'];
        Mail::$results['revocation_admin'] = false;

        [$controller, $url] = $this->submit();

        $this->assertNull($url);
        $this->assertSame(['revocation_admin'], array_column(Mail::$log, 'template'), 'No confirmation for something that did not arrive.');
        $this->assertSame(['Your cancellation could not be submitted. Please try again later or contact us directly.'], $controller->errors);
        $assigned = $this->assigned($controller);
        $this->assertTrue($assigned['offer_contact']);
        $this->assertNull($assigned['unconfirmed_since']);
        $this->assertSame('ORD12345', $assigned['form_values']['order_reference']);

        // a lost revocation must not lock the visitor out
        Db::$failing = [];
        Mail::$results = [];
        $this->assertAccepted([]);
    }

    public function testDatabaseExceptionInDebugModeCountsAsNotStored(): void
    {
        Db::$failing = ['insert', 'delete'];
        Db::$throwOnFailure = true;

        [, $url] = $this->submit();

        $this->assertStringContainsString('success=1', (string) $url);
        $this->assertCount(2, Mail::$log);
    }

    public function testDisabledMailCountsAsNotSent(): void
    {
        Configuration::$values['PS_MAIL_METHOD'] = (string) Mail::METHOD_DISABLE;

        [$controller, $url] = $this->submit();

        $this->assertNull($url);
        $this->assertEmpty(Mail::$log, 'Mail::Send() would report success, so it must not be asked.');
        [$record] = $this->records();
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $record['merchant_mail_status']);
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $record['customer_mail_status']);
        $this->assertNotNull($this->assigned($controller)['unconfirmed_since']);
    }

    public function testExceptionFromTheMailerCountsAsNotSent(): void
    {
        Mail::$results['revocation_customer'] = new RuntimeException('address rejected');

        [$controller, $url] = $this->submit();

        $this->assertNull($url);
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $this->records()[0]['customer_mail_status']);
    }

    public function testEverySubmissionDeletesExpiredRecords(): void
    {
        $repository = new RevocationRepository();
        $old = [
            'id_shop' => 1, 'id_lang' => 1, 'customer_name' => 'Old', 'customer_email' => 'old@example.com',
            'order_reference' => 'OLD', 'message' => '', 'date_add' => date('Y-m-d H:i:s', strtotime('-13 months')),
        ];
        $repository->add($old);
        $repository->add(array_merge($old, ['order_reference' => 'YOUNG', 'date_add' => date('Y-m-d H:i:s', strtotime('-11 months'))]));

        $this->submit();

        $this->assertSame(['YOUNG', 'ORD12345'], array_column($this->records(), 'order_reference'));
    }

    public function testMailVariablesAreConsistentlyEscaped(): void
    {
        $controller = $this->newController();

        $controller->sendMails(
            "O'Brien & Söhne",
            'ORD&1',
            'customer@example.com',
            "Line one\n<b>not actually bold</b> & 'quoted'"
        );

        $this->assertCount(2, Mail::$log);

        foreach (Mail::$log as $mail) {
            $vars = $mail['templateVars'];
            $this->assertSame('O&#039;Brien &amp; Söhne', $vars['{customer_name}']);
            $this->assertSame('customer@example.com', $vars['{customer_email}']);
            $this->assertSame('ORD&amp;1', $vars['{order_reference}']);
            $this->assertStringContainsString('&lt;b&gt;not actually bold&lt;/b&gt;', $vars['{message}']);
            $this->assertStringContainsString('&#039;quoted&#039;', $vars['{message}']);
        }
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: string, 3: string}> default language, customer language and their locales
     */
    public static function languageCombinations(): array
    {
        return [
            'German customer, English shop' => [1, 2, 'en-US', 'de-DE'],
            'English customer, German shop' => [2, 1, 'de-DE', 'en-US'],
        ];
    }

    /**
     * @dataProvider languageCombinations
     */
    public function testMerchantMailIsInTheDefaultLanguageAndAnswersTheCustomer(int $default, int $customer, string $defaultLocale, string $customerLocale): void
    {
        Configuration::$values['PS_LANG_DEFAULT'] = (string) $default;
        $controller = $this->newController();
        $controller->context->language = new Language($customer);
        $this->markFormAsRenderedInThePast($controller);
        $_POST = $this->validPayload();

        try {
            $controller->initContent();
        } catch (RedirectException $e) {
            // accepted
        }

        [$customerMail, $merchantMail] = Mail::$log;

        $this->assertSame($default, $merchantMail['idLang']);
        $this->assertSame("[{$defaultLocale}] New cancellation request received: ORD12345", $merchantMail['subject']);
        $this->assertSame('max@example.com', $merchantMail['replyTo']);
        $this->assertSame('Max Mustermann', $merchantMail['replyToName']);
        $this->assertSame(1, $merchantMail['idShop']);

        $this->assertSame($customer, $customerMail['idLang']);
        $this->assertSame("[{$customerLocale}] Confirmation of your cancellation request", $customerMail['subject']);
        $this->assertNull($customerMail['replyTo']);
    }

    public function testTextPartOfTheMailsShowsTheInputAsTyped(): void
    {
        $name = "Müller & O'Neil";
        $message = "Zeile1 & \"Zitat\"\nZeile2 <b>";

        $this->submit(['customer_name' => $name, 'message' => str_replace("\n", "\r\n", $message)]);

        $this->assertCount(2, Mail::$log);
        foreach (Mail::$log as $mail) {
            foreach (['en', 'de'] as $iso) {
                $template = __DIR__ . '/../../mails/' . $iso . '/' . $mail['template'];

                $text = strtr(file_get_contents($template . '.txt'), $mail['templateVars']);
                $this->assertStringContainsString($name, $text, $template);
                $this->assertStringContainsString($message, $text, $template);
                $this->assertStringNotContainsString('&amp;', $text, $template);
                $this->assertStringNotContainsString('<br', $text, $template);

                $html = strtr(file_get_contents($template . '.html'), $mail['templateVars']);
                $this->assertStringContainsString('Müller &amp; O&#039;Neil', $html, $template);
                $this->assertStringContainsString("Zeile1 &amp; &quot;Zitat&quot;<br />\nZeile2 &lt;b&gt;", $html, $template);
                $this->assertStringNotContainsString($name, $html, $template);
            }
        }
    }

    public function testUnescapedVariablesAreUsedInTextTemplatesOnly(): void
    {
        $templates = glob(__DIR__ . '/../../mails/*/*.{html,txt}', GLOB_BRACE);
        $this->assertNotEmpty($templates);

        foreach ($templates as $template) {
            $content = file_get_contents($template);
            if (substr($template, -5) === '.html') {
                $this->assertDoesNotMatchRegularExpression('/\{\w+_txt\}/', $content, $template);
            } else {
                $this->assertDoesNotMatchRegularExpression('/\{(customer_name|customer_email|order_reference|message)\}/', $content, $template);
            }
        }
    }

    public function testPageHasATitleAndABreadcrumb(): void
    {
        $controller = $this->newController();

        $page = $controller->getTemplateVarPage();
        $links = $controller->getBreadcrumb()['links'];

        $this->assertSame('Revoke order', $page['title']);
        $this->assertSame('Revoke order', $page['meta']['title']);
        $this->assertSame(['Home', 'Revoke order'], array_column($links, 'title'));
        $this->assertStringContainsString('form', $links[1]['url']);
        $this->assertTranslatedWithDomain($controller, 'Revoke order', Definitions::TRANS_SHOP);
    }

    public function testAMetaTitleSetByTheMerchantStays(): void
    {
        Meta::$pages = ['module-orderrevocator-form' => ['title' => 'Cancel your order | Example']];

        $page = $this->newController()->getTemplateVarPage();

        $this->assertSame('Cancel your order | Example', $page['meta']['title']);
        $this->assertSame('Revoke order', $page['title']);
    }

    /**
     * page.tpl of the theme prints the h1 and the element with id="content".
     */
    public function testTemplateFillsTheHeadingAndAddsNoSecondContentId(): void
    {
        $template = file_get_contents(__DIR__ . '/../../views/templates/front/form.tpl');

        $this->assertMatchesRegularExpression("/\{block name='page_title'\}\s*\{l s='Revoke order' d='Modules\.Orderrevocator\.Shop'\}\s*\{\/block\}/", $template);
        $this->assertStringNotContainsString('<h1', $template);
        $this->assertStringNotContainsString('<h2', $template);
        $this->assertDoesNotMatchRegularExpression('/<\w+[^>]*\sid="content"/', $template);
        $this->assertSame(substr_count($template, '<div'), substr_count($template, '</div>'));
        $this->assertStringNotContainsString('<section', $template);
        $this->assertStringNotContainsString('</section>', $template);
    }

    private function assertTranslatedWithDomain(OrderRevocatorFormModuleFrontController $controller, string $id, string $domain): void
    {
        foreach ($controller->translationLog as $entry) {
            if ($entry['id'] === $id) {
                $this->assertSame($domain, $entry['domain'], "Expected '{$id}' to be translated in domain '{$domain}'.");

                return;
            }
        }

        $this->fail("No trans() call recorded for '{$id}'.");
    }
}
