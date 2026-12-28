<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\OrderRevocator\Install\Installer;
use PrestaShop\Module\OrderRevocator\Repository\RevocationRepository;

class RevocationStorageTest extends TestCase
{
    protected function setUp(): void
    {
        Db::reset();
        Tab::reset();
        Configuration::$values = [];
    }

    private function add(string $reference, string $date): int
    {
        return (new RevocationRepository())->add([
            'id_shop' => 1,
            'id_lang' => 1,
            'customer_name' => 'Max',
            'customer_email' => 'max@example.com',
            'order_reference' => $reference,
            'message' => '',
            'date_add' => $date,
        ]);
    }

    /**
     * @return string[]
     */
    private function references(): array
    {
        return array_column(Db::getInstance()->executeS('SELECT order_reference FROM ps_orderrevocator_request ORDER BY date_add'), 'order_reference');
    }

    public function testInstallationAndUpgradeCreateTheSameTable(): void
    {
        $this->assertTrue((new OrderRevocator())->install());
        $installed = Db::$tableDefinitions;

        Db::reset();
        $this->assertTrue(upgrade_module_1_3_0(new OrderRevocator()));

        $this->assertCount(1, $installed);
        $this->assertSame($installed, Db::$tableDefinitions);
    }

    public function testUpgradeSetsTheRetentionAndAddsTheMenuEntryOnce(): void
    {
        $this->assertTrue(upgrade_module_1_3_0(new OrderRevocator()));
        $this->assertTrue(upgrade_module_1_3_0(new OrderRevocator()));

        $this->assertSame('12', Configuration::$values[RevocationRepository::RETENTION_CONFIG]);
        $this->assertCount(1, Tab::$added);
        $tab = Tab::$added[0];
        $this->assertSame(Installer::TAB_CLASS, $tab->class_name);
        $this->assertSame('orderrevocator', $tab->module);
        $this->assertSame(3, $tab->id_parent);
        $this->assertSame([1 => 'Revocations', 2 => 'Widerrufe'], $tab->name);
    }

    public function testUpgradeDropsTheCombinedStylesheet(): void
    {
        // PrestaShop keeps serving the old combined file after a module upgrade otherwise
        Media::$cacheCleared = 0;

        $this->assertTrue(upgrade_module_1_3_0(new OrderRevocator()));

        $this->assertSame(1, Media::$cacheCleared);
    }

    public function testInstallationLeavesTheMenuEntryToPrestaShop(): void
    {
        $module = new OrderRevocator();
        $module->install();

        $this->assertEmpty(Tab::$added, 'PrestaShop registers $module->tabs itself and complains about existing ones.');
        $this->assertSame(Installer::TAB_CLASS, $module->tabs[0]['class_name']);
        $this->assertFileExists(__DIR__ . '/../../controllers/admin/' . $module->tabs[0]['class_name'] . 'Controller.php');
    }

    public function testResettingTheModuleKeepsRecordsAndRetention(): void
    {
        $module = new OrderRevocator();
        $module->install();
        $this->add('KEEP', date('Y-m-d H:i:s'));
        Configuration::updateGlobalValue(RevocationRepository::RETENTION_CONFIG, 36);

        $module->uninstall();
        $module->install();

        $this->assertSame(['KEEP'], $this->references());
        $this->assertSame(36, (new RevocationRepository())->retentionMonths());
    }

    public function testUninstallingKeepsTheRecordsButNotTheAddressHashes(): void
    {
        $repository = new RevocationRepository();
        $repository->createTable();
        $this->add('KEPT', date('Y-m-d H:i:s'));
        Db::getInstance()->execute("UPDATE ps_orderrevocator_request SET ip_hash = 'abc'");

        (new OrderRevocator())->uninstall();

        $this->assertSame(['KEPT'], $this->references());
        $this->assertNull(Db::getInstance()->getValue('SELECT ip_hash FROM ps_orderrevocator_request'));
    }

    public function testPurgeDeletesOnlyWhatIsOlderThanTheRetentionPeriod(): void
    {
        (new RevocationRepository())->createTable();
        $now = new DateTimeImmutable('2027-06-15 12:00:00');
        $this->add('EXPIRED', '2027-03-15 11:59:59');
        $this->add('JUST-KEPT', '2027-03-15 12:00:00');
        $this->add('NEW', '2027-06-15 11:00:00');

        (new RevocationRepository())->purge(3, $now);

        $this->assertSame(['JUST-KEPT', 'NEW'], $this->references());
    }

    public function testOneMonthBeforeTheEndOfMarchIsTheEndOfFebruary(): void
    {
        (new RevocationRepository())->createTable();
        $this->add('FEBRUARY-27', '2027-02-27 12:00:00');
        $this->add('MARCH-1', '2027-03-01 12:00:00');

        (new RevocationRepository())->purge(1, new DateTimeImmutable('2027-03-31 12:00:00'));

        $this->assertSame(['MARCH-1'], $this->references());
    }

    /**
     * In debug mode a failed query throws. None of it may stop a revocation from being accepted.
     */
    public function testAFailingDatabaseNeverStopsARevocation(): void
    {
        $repository = new RevocationRepository();
        $repository->createTable();
        Db::$failing = ['select', 'update', 'delete'];
        Db::$throwOnFailure = true;

        $this->assertSame('ran', $repository->exclusively(static fn (): string => 'ran'), 'Without the lock it runs anyway.');
        $this->assertSame(0, $repository->countRecentByEmail('max@example.com', 3600));
        $this->assertFalse($repository->hasRecent('max@example.com', 'ORD1', 90));
        $this->assertFalse($repository->setMailStatus(1, true, true));
        $repository->purgeExpired();
    }

    public function testInstallationFailsWithoutTheTable(): void
    {
        Db::$failing = ['create'];

        $this->assertFalse((new Installer())->installStorage());
        $this->assertFalse((bool) Configuration::getGlobalValue(RevocationRepository::RETENTION_CONFIG));
    }

    public function testRetentionIsNeverShorterThanOneMonth(): void
    {
        (new RevocationRepository())->createTable();
        $this->add('YESTERDAY', date('Y-m-d H:i:s', strtotime('-1 day')));

        (new RevocationRepository())->purge(0);

        $this->assertSame(['YESTERDAY'], $this->references());
    }
}
