<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;

class AdminOrderRevocatorRequestsControllerTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Db::reset();
        Mail::reset();
        ModuleAdminController::$permissions = [];
        Shop::$contextIds = [1];
        Configuration::$values = ['PS_MAIL_METHOD' => '2', 'PS_SHOP_EMAIL' => 'shop@example.com', 'PS_SHOP_NAME' => 'Example Shop', 'PS_LANG_DEFAULT' => '1'];
        (new RevocationRepository())->createTable();
    }

    private function add(string $reference, int $idShop = 1, ?string $date = null): int
    {
        return (new RevocationRepository())->add([
            'id_shop' => $idShop,
            'id_lang' => 2,
            'customer_name' => 'Max',
            'customer_email' => 'max@example.com',
            'order_reference' => $reference,
            'message' => 'Please.',
            'date_add' => $date ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function records(): array
    {
        return Db::getInstance()->executeS('SELECT * FROM ps_orderrevocator_request ORDER BY id_orderrevocator_request');
    }

    private function act(string $action, int $id = 0): array
    {
        $controller = new AdminOrderRevocatorRequestsController();
        $_GET = ['revocationAction' => $action, 'id_orderrevocator_request' => (string) $id];

        try {
            $controller->postProcess();
        } catch (RedirectException $e) {
            return [$controller, $e->getUrl()];
        }

        return [$controller, null];
    }

    public function testListIsSortedNewestFirstAndSearchableByReferenceAndEmail(): void
    {
        $controller = new AdminOrderRevocatorRequestsController();

        $this->assertSame(['date_add', 'DESC'], [$controller->_defaultOrderBy, $controller->_defaultOrderWay]);
        $this->assertSame(' AND a.id_shop IN (1)', $controller->_where);
        $this->assertArrayNotHasKey('search', $controller->fields_list['order_reference']);
        $this->assertArrayNotHasKey('search', $controller->fields_list['customer_email']);
        $this->assertSame(['resendmerchant', 'resendcustomer', 'remove'], $controller->actions);
        $controller->initToolbar();
        $this->assertArrayNotHasKey('new', $controller->toolbar_btn);
    }

    public function testResendMerchantMailSendsTheStoredDataAndMarksItSent(): void
    {
        $id = $this->add('ORD1', 1, '2027-01-02 03:04:05');
        (new RevocationRepository())->setMailStatus($id, false, true);

        [, $url] = $this->act('resendMerchant', $id);

        $this->assertStringContainsString('revocationResult=sent', (string) $url);
        [$mail] = Mail::$log;
        $this->assertSame('revocation_admin', $mail['template']);
        $this->assertSame('shop@example.com', $mail['to']);
        $this->assertSame(1, $mail['idShop']);
        $this->assertSame('2027-01-02 03:04:05', $mail['templateVars']['{timestamp}'], 'The time of receipt, not of resending.');
        $this->assertEquals(RevocationRepository::MAIL_SENT, $this->records()[0]['merchant_mail_status']);
    }

    public function testResendConfirmationGoesToTheCustomerInTheirLanguage(): void
    {
        $id = $this->add('ORD1');

        $this->act('resendCustomer', $id);

        [$mail] = Mail::$log;
        $this->assertSame('revocation_customer', $mail['template']);
        $this->assertSame('max@example.com', $mail['to']);
        $this->assertSame(2, $mail['idLang']);
        $this->assertSame('[de-DE] Confirmation of your cancellation request', $mail['subject'], "Not in the employee's language.");
        $this->assertEquals(RevocationRepository::MAIL_SENT, $this->records()[0]['customer_mail_status']);
    }

    public function testFailedResendDoesNotUndoAnEarlierSuccess(): void
    {
        $id = $this->add('ORD1');
        (new RevocationRepository())->setMailStatus($id, true, false);
        Mail::$results = ['revocation_admin' => false, 'revocation_customer' => false];

        [, $url] = $this->act('resendMerchant', $id);
        $this->act('resendCustomer', $id);

        $this->assertStringContainsString('revocationResult=failed', (string) $url);
        $this->assertEquals(RevocationRepository::MAIL_SENT, $this->records()[0]['merchant_mail_status']);
        $this->assertEquals(RevocationRepository::MAIL_FAILED, $this->records()[0]['customer_mail_status']);
    }

    public function testWithoutAKnownActionNothingIsChanged(): void
    {
        $this->add('ORD1');

        $this->assertFalse((new AdminOrderRevocatorRequestsController())->postProcess());
        [, $url] = $this->act('unknown', 1);

        $this->assertNull($url);
        $this->assertCount(1, $this->records());
        $this->assertEmpty(Mail::$log);
    }

    public function testRemoveDeletesThatRecordOnly(): void
    {
        $id = $this->add('ORD1');
        $this->add('ORD2');

        [, $url] = $this->act('remove', $id);

        $this->assertStringContainsString('revocationResult=removed', (string) $url);
        $this->assertSame(['ORD2'], array_column($this->records(), 'order_reference'));
    }

    public function testRecordsOfAnotherShopAreNotTouched(): void
    {
        $id = $this->add('SHOP2', 2);

        $this->act('remove', $id);
        [$controller] = $this->act('resendCustomer', $id);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->act('removeAll');

        $this->assertEmpty(Mail::$log);
        $this->assertSame(['This revocation no longer exists.'], $controller->errors);
        $this->assertCount(1, $this->records());
    }

    public function testRemoveAllOnlyWorksAsPostFromTheConfirmedForm(): void
    {
        $this->add('ORD1');
        $this->add('ORD2');

        $this->act('removeAll');
        $this->assertCount(2, $this->records());

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->act('removeAll');
        $this->assertCount(0, $this->records());
    }

    public function testMenuPermissionsAreEnforced(): void
    {
        $id = $this->add('ORD1');
        ModuleAdminController::$permissions = ['edit' => false, 'delete' => false];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        foreach (['resendMerchant', 'resendCustomer', 'remove', 'removeAll'] as $action) {
            [$controller, $url] = $this->act($action, $id);
            $this->assertNull($url);
            $this->assertSame(['You do not have permission to do this.'], $controller->errors);
        }

        $this->assertEmpty(Mail::$log);
        $this->assertCount(1, $this->records());
        $this->assertStringNotContainsString('<form', (new AdminOrderRevocatorRequestsController())->renderList());
    }

    public function testOpeningTheListDeletesExpiredRecordsAndOffersToDeleteAll(): void
    {
        $this->add('OLD', 1, date('Y-m-d H:i:s', strtotime('-13 months')));
        $this->add('NEW');

        $html = (new AdminOrderRevocatorRequestsController())->renderList();

        $this->assertSame(['NEW'], array_column($this->records(), 'order_reference'));
        $this->assertStringContainsString('method="post"', $html);
        $this->assertStringContainsString('onsubmit="return confirm(', $html);
        $this->assertStringContainsString('revocationAction=removeAll', $html);
    }

    public function testCustomOutputIsEscaped(): void
    {
        $controller = new AdminOrderRevocatorRequestsController();

        $html = $controller->renderMessage('<script>alert("x")</script>', []);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('badge-danger', $controller->renderMailStatus('2', []));
        $this->assertStringContainsString('badge-success', $controller->renderMailStatus('1', []));
        $this->assertStringContainsString('badge-warning', $controller->renderMailStatus('0', []));
    }

    public function testRowActionsLinkToTheirRecord(): void
    {
        $controller = new AdminOrderRevocatorRequestsController();

        foreach ([
            'resendMerchant' => $controller->displayResendmerchantLink('t', 7),
            'resendCustomer' => $controller->displayResendcustomerLink('t', 7),
            'remove' => $controller->displayRemoveLink('t', 7),
        ] as $action => $html) {
            $this->assertStringContainsString("revocationAction={$action}&amp;id_orderrevocator_request=7", $html);
        }
        $this->assertStringContainsString('return confirm(', $controller->displayRemoveLink('t', 7));
    }

    public function testResultOfAnActionIsReported(): void
    {
        foreach (['sent' => 'confirmations', 'failed' => 'errors', 'removed' => 'confirmations'] as $result => $list) {
            $controller = new AdminOrderRevocatorRequestsController();
            $_GET = ['revocationResult' => $result];

            $controller->initContent();

            $this->assertCount(1, $controller->{$list});
        }
    }
}
