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

namespace PrestaShop\Module\OrderRevocator\Repository;

use Configuration;
use Db;
use PrestaShop\Module\OrderRevocator\Entity\Definitions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * All database access for stored revocations.
 *
 * The constants live here rather than in Definitions on purpose: during an
 * upgrade the previous version of Definitions may already be loaded.
 */
class RevocationRepository
{
    public const TABLE = 'orderrevocator_request';
    public const PRIMARY_KEY = 'id_orderrevocator_request';

    /** A mail that has not been attempted, was sent, or could not be sent. */
    public const MAIL_PENDING = 0;
    public const MAIL_SENT = 1;
    public const MAIL_FAILED = 2;

    public const RETENTION_CONFIG = 'ORDERREVOCATOR_RETENTION_MONTHS';
    public const RETENTION_DEFAULT_MONTHS = 12;
    public const RETENTION_MIN_MONTHS = 1;
    public const RETENTION_MAX_MONTHS = 1200;

    public function createTable(): bool
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . $this->table() . '` (
                `id_orderrevocator_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_shop` INT UNSIGNED NOT NULL,
                `id_lang` INT UNSIGNED NOT NULL,
                `customer_name` VARCHAR(255) NOT NULL,
                `customer_email` VARCHAR(255) NOT NULL,
                `order_reference` VARCHAR(64) NOT NULL,
                `message` TEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                `merchant_mail_status` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `customer_mail_status` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `ip_hash` CHAR(64) DEFAULT NULL,
                PRIMARY KEY (`id_orderrevocator_request`),
                KEY `date_add` (`date_add`),
                KEY `customer_email` (`customer_email`, `date_add`),
                KEY `ip_hash` (`ip_hash`, `date_add`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    /**
     * @param array{id_shop: int, id_lang: int, customer_name: string, customer_email: string, order_reference: string, message: string, date_add: string, ip_hash?: string} $revocation
     *
     * @return int the new ID, or 0 if the revocation could not be stored
     */
    public function add(array $revocation): int
    {
        try {
            $db = Db::getInstance();
            // pSQL() with $htmlOK: store what was typed, output is escaped where it is shown
            $columns = [
                'id_shop' => (int) $revocation['id_shop'],
                'id_lang' => (int) $revocation['id_lang'],
                'customer_name' => pSQL($revocation['customer_name'], true),
                'customer_email' => pSQL($revocation['customer_email'], true),
                'order_reference' => pSQL($revocation['order_reference'], true),
                'message' => pSQL($revocation['message'], true),
                'date_add' => pSQL($revocation['date_add']),
            ];
            if (!empty($revocation['ip_hash'])) {
                $columns['ip_hash'] = pSQL($revocation['ip_hash']);
            }
            $inserted = $db->insert(self::TABLE, $columns);

            return $inserted ? (int) $db->Insert_ID() : 0;
        } catch (\Exception $e) {
            // in debug mode a failed query throws instead of returning false
            return 0;
        }
    }

    /**
     * Runs $action while no other request can count or insert revocations, so that
     * parallel submissions cannot all pass a limit. Without the lock (not granted
     * in time) it runs anyway: a revocation must not get lost over it.
     *
     * @return mixed what $action returns
     */
    public function exclusively(callable $action)
    {
        // lock names are global to the database server, so tell shops apart
        $name = "'orderrevocator_" . md5(_DB_NAME_ . _DB_PREFIX_) . "'";
        $locked = $this->lockQuery('SELECT GET_LOCK(' . $name . ', 5)');

        try {
            return $action();
        } finally {
            if ($locked) {
                $this->lockQuery('SELECT RELEASE_LOCK(' . $name . ')');
            }
        }
    }

    /** Whether this order reference was already revoked with this address moments ago. */
    public function hasRecent(string $email, string $orderReference, int $seconds): bool
    {
        return $this->countRecent($this->equals('customer_email', $email) . ' AND ' . $this->equals('order_reference', $orderReference), $seconds) > 0;
    }

    public function countRecentByEmail(string $email, int $seconds): int
    {
        return $this->countRecent($this->equals('customer_email', $email), $seconds);
    }

    public function countRecentByIpHash(string $ipHash, int $seconds): int
    {
        return $this->countRecent("`ip_hash` = '" . pSQL($ipHash) . "'", $seconds);
    }

    /** Empties the address hashes of records older than the given age; 0 empties all of them. */
    public function forgetIpHashes(int $olderThanSeconds = 0): void
    {
        $older = $olderThanSeconds > 0 ? " AND `date_add` < '" . date('Y-m-d H:i:s', time() - $olderThanSeconds) . "'" : '';

        try {
            Db::getInstance()->execute('UPDATE `' . $this->table() . '` SET `ip_hash` = NULL WHERE `ip_hash` IS NOT NULL' . $older);
        } catch (\Exception $e) {
            // cleaning up must never stop a revocation from being accepted
        }
    }

    public function setMailStatus(int $id, ?bool $merchantSent, ?bool $customerSent): bool
    {
        $data = [];
        if ($merchantSent !== null) {
            $data['merchant_mail_status'] = $merchantSent ? self::MAIL_SENT : self::MAIL_FAILED;
        }
        if ($customerSent !== null) {
            $data['customer_mail_status'] = $customerSent ? self::MAIL_SENT : self::MAIL_FAILED;
        }

        try {
            return (bool) Db::getInstance()->update(self::TABLE, $data, self::PRIMARY_KEY . ' = ' . $id);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @param int[] $shopIds
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, array $shopIds): ?array
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . $this->table() . '` WHERE `' . self::PRIMARY_KEY . '` = ' . $id
            . ' AND `id_shop` IN (' . $this->intList($shopIds) . ')',
            false
        );

        return $row ?: null;
    }

    /** @param int[] $shopIds */
    public function delete(int $id, array $shopIds): bool
    {
        return (bool) Db::getInstance()->delete(
            self::TABLE,
            self::PRIMARY_KEY . ' = ' . $id . ' AND id_shop IN (' . $this->intList($shopIds) . ')'
        );
    }

    /** @param int[] $shopIds */
    public function deleteAll(array $shopIds): bool
    {
        return (bool) Db::getInstance()->delete(self::TABLE, 'id_shop IN (' . $this->intList($shopIds) . ')');
    }

    public function retentionMonths(): int
    {
        return (int) Configuration::getGlobalValue(self::RETENTION_CONFIG) ?: self::RETENTION_DEFAULT_MONTHS;
    }

    public function purgeExpired(): void
    {
        $this->purge($this->retentionMonths());
        $this->forgetIpHashes(Definitions::IP_HASH_LIFETIME_SECONDS);
    }

    /**
     * Deletes revocations that are older than the retention period.
     */
    public function purge(int $months, ?\DateTimeImmutable $now = null): void
    {
        $cutoff = $this->monthsBefore($now ?? new \DateTimeImmutable(), max(self::RETENTION_MIN_MONTHS, $months));

        try {
            Db::getInstance()->delete(self::TABLE, "date_add < '" . $cutoff->format('Y-m-d H:i:s') . "'");
        } catch (\Exception $e) {
            // cleaning up must never stop a revocation from being accepted
        }
    }

    /** Case-insensitive comparison of a column with what the visitor typed. */
    private function equals(string $column, string $value): string
    {
        return 'LOWER(`' . $column . "`) = '" . pSQL(mb_strtolower($value, 'UTF-8'), true) . "'";
    }

    private function countRecent(string $condition, int $seconds): int
    {
        try {
            return (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . $this->table() . "` WHERE `date_add` > '" . date('Y-m-d H:i:s', time() - $seconds) . "' AND " . $condition,
                false
            );
        } catch (\Exception $e) {
            // without the table there is nothing to count, and the revocation still has to go through
            return 0;
        }
    }

    private function lockQuery(string $sql): bool
    {
        try {
            return (int) Db::getInstance()->getValue($sql, false) === 1;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Calendar months back, without PHP's overflow: one month before 31 March
     * is the last day of February, not 3 March.
     */
    private function monthsBefore(\DateTimeImmutable $now, int $months): \DateTimeImmutable
    {
        $month = $now->modify('first day of this month')->modify('-' . $months . ' months');

        return $month->setDate(
            (int) $month->format('Y'),
            (int) $month->format('n'),
            min((int) $now->format('j'), (int) $month->format('t'))
        );
    }

    /** @param int[] $ids */
    private function intList(array $ids): string
    {
        return implode(',', array_map('intval', $ids ?: [0]));
    }

    private function table(): string
    {
        return _DB_PREFIX_ . self::TABLE;
    }
}
