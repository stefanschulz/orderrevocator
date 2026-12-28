<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\OrderRevocator\Entity\Definitions;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;

class OrderRevocatorModuleTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
        $_POST = [];
        Db::reset();
        Configuration::$values = [];
        HelperForm::$rendered = null;
    }

    public function testConfigurationPageShowsTheRetentionPeriod(): void
    {
        $html = (new OrderRevocator())->getContent();

        $this->assertSame('<form></form>', $html);
        $this->assertSame(12, HelperForm::$rendered['values'][RevocationRepository::RETENTION_CONFIG]);
    }

    public function testConfigurationPageSavesAValidRetentionPeriod(): void
    {
        $_POST = ['submit_orderrevocator_settings' => '1', RevocationRepository::RETENTION_CONFIG => ' 24 '];

        $html = (new OrderRevocator())->getContent();

        $this->assertStringContainsString('<confirmation>', $html);
        $this->assertSame('24', Configuration::$values[RevocationRepository::RETENTION_CONFIG]);
        $this->assertSame(24, HelperForm::$rendered['values'][RevocationRepository::RETENTION_CONFIG]);
    }

    public function testConfigurationPageRejectsLessThanOneMonthAndNonNumbers(): void
    {
        foreach (['0', '-1', '1.5', 'abc', '', '999999', ['1']] as $value) {
            $_POST = ['submit_orderrevocator_settings' => '1', RevocationRepository::RETENTION_CONFIG => $value];

            $html = (new OrderRevocator())->getContent();

            $this->assertStringContainsString('<error>', $html, var_export($value, true));
            $this->assertArrayNotHasKey(RevocationRepository::RETENTION_CONFIG, Configuration::$values);
        }
    }

    public function testConstructorSetsModuleMetadata(): void
    {
        $module = new OrderRevocator();

        $this->assertSame(Definitions::MODULE_NAME, $module->name);
        $this->assertSame('front_office_features', $module->tab);
        $this->assertSame('Statutory Cancellation Button', $module->displayName);
        $this->assertSame(
            'Provides the legally required two-stage cancellation process without mandatory login.',
            $module->description
        );

        foreach ([$module->displayName, $module->description] as $translated) {
            $this->assertTranslatedWithDomain($module, $translated, Definitions::TRANS_ADMIN);
        }
    }

    public function testInstallRegistersBothHooks(): void
    {
        $module = new OrderRevocator();

        $this->assertTrue($module->install());
        $this->assertSame(['displayFooter', 'displayHeader'], $module->registeredHooks);
    }

    public function testUninstallRemovesBothHooks(): void
    {
        $module = new OrderRevocator();

        $this->assertTrue($module->uninstall());
        $this->assertSame(['displayFooter', 'displayHeader'], $module->unregisteredHooks);
    }

    public function testHookDisplayFooterAssignsLinkAndRendersTemplate(): void
    {
        $module = new OrderRevocator();

        $html = $module->hookDisplayFooter([]);

        $this->assertSame(
            'https://shop.test/module/orderrevocator/form',
            $module->context->smarty->assigned['revocation_url']
        );
        $this->assertSame(
            'module:orderrevocator/views/templates/hook/footer_link.tpl',
            $module->lastFetchedTemplate
        );
        $this->assertStringContainsString($module->lastFetchedTemplate, $html);
    }

    public function testHookDisplayHeaderRegistersTheStylesheet(): void
    {
        $module = new OrderRevocator();

        $module->hookDisplayHeader();

        $this->assertCount(1, $module->context->controller->registeredStylesheets);
        $stylesheet = $module->context->controller->registeredStylesheets[0];
        $this->assertSame('modules-orderrevocator-css', $stylesheet['id']);
        $this->assertSame('modules/orderrevocator/views/css/orderrevocator.css', $stylesheet['path']);
    }

    private function assertTranslatedWithDomain(OrderRevocator $module, string $id, string $domain): void
    {
        foreach ($module->translationLog as $entry) {
            if ($entry['id'] === $id) {
                $this->assertSame($domain, $entry['domain'], "Expected '{$id}' to be translated in domain '{$domain}'.");

                return;
            }
        }

        $this->fail("No trans() call recorded for '{$id}'.");
    }
}
