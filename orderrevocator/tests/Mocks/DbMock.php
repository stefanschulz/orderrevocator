<?php

/**
 * Stand-in for PrestaShop's Db on an in-memory SQLite database, so that the
 * module's real queries run in the tests. It mirrors what matters about the
 * real class: insert() and update() quote but do not escape, and a failed query
 * returns false, or throws in debug mode.
 */

class PrestaShopDatabaseException extends Exception
{
}

class Db
{
    private static ?Db $instance = null;

    /** @var string[] kinds of statements that fail: create, select, insert, update, delete */
    public static array $failing = [];
    public static bool $throwOnFailure = false;
    /** @var string[] CREATE TABLE statements as the module wrote them */
    public static array $tableDefinitions = [];

    private PDO $pdo;

    private function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public static function getInstance(): Db
    {
        return self::$instance ??= new Db();
    }

    public static function reset(): void
    {
        self::$instance = null;
        self::$failing = [];
        self::$throwOnFailure = false;
        self::$tableDefinitions = [];
    }

    public function execute(string $sql): bool
    {
        if (preg_match('/^\s*CREATE TABLE/i', $sql)) {
            self::$tableDefinitions[] = $sql;

            return $this->run('create', $this->toSqlite($sql)) !== null;
        }

        return $this->run('select', $sql) !== null;
    }

    public function executeS(string $sql, bool $array = true, bool $useCache = true): array
    {
        $statement = $this->run('select', $sql);

        return $statement === null ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRow(string $sql, bool $useCache = true)
    {
        $statement = $this->run('select', $sql . ' LIMIT 1');

        return $statement === null ? false : $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function getValue(string $sql, bool $useCache = true)
    {
        $row = $this->getRow($sql);

        return $row ? reset($row) : false;
    }

    public function insert(string $table, array $data, bool $nullValues = false): bool
    {
        $values = array_map(
            static fn ($value) => $nullValues && ($value === '' || $value === null) ? 'NULL' : "'{$value}'",
            array_values($data)
        );
        $sql = 'INSERT INTO `' . _DB_PREFIX_ . $table . '` (`' . implode('`, `', array_keys($data)) . '`) VALUES (' . implode(', ', $values) . ')';

        return $this->run('insert', $sql) !== null;
    }

    public function update(string $table, array $data, string $where = ''): bool
    {
        $set = [];
        foreach ($data as $column => $value) {
            $set[] = "`{$column}` = '{$value}'";
        }
        $sql = 'UPDATE `' . _DB_PREFIX_ . $table . '` SET ' . implode(', ', $set) . ($where === '' ? '' : ' WHERE ' . $where);

        return $this->run('update', $sql) !== null;
    }

    public function delete(string $table, string $where = ''): bool
    {
        $sql = 'DELETE FROM `' . _DB_PREFIX_ . $table . '`' . ($where === '' ? '' : ' WHERE ' . $where);

        return $this->run('delete', $sql) !== null;
    }

    public function Insert_ID(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    private function run(string $kind, string $sql): ?PDOStatement
    {
        try {
            if (in_array($kind, self::$failing, true)) {
                throw new RuntimeException('simulated failure');
            }

            return $this->pdo->query($sql);
        } catch (Exception $e) {
            if (self::$throwOnFailure) {
                throw new PrestaShopDatabaseException($e->getMessage());
            }

            return null;
        }
    }

    /** Translates the few MySQL constructs the module's table definition uses. */
    private function toSqlite(string $sql): string
    {
        $sql = preg_replace('/\)\s*ENGINE=.*$/s', ')', $sql);
        $sql = str_replace(' UNSIGNED', '', $sql);
        if (preg_match('/`(\w+)` INT NOT NULL AUTO_INCREMENT,/', $sql, $match)) {
            $sql = str_replace($match[0], "`{$match[1]}` INTEGER PRIMARY KEY AUTOINCREMENT,", $sql);
            $sql = preg_replace('/PRIMARY KEY \(`' . $match[1] . '`\),?/', '', $sql);
        }
        $sql = preg_replace('/^\s*KEY .*$/m', '', $sql);

        return preg_replace('/,(\s*)\)$/', '$1)', rtrim($sql));
    }
}

function pSQL($string, $htmlOK = false)
{
    $string = str_replace("'", "''", (string) $string);

    return $htmlOK || is_numeric($string) ? $string : strip_tags($string);
}
