<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use EugeneErg\Preparer\Database\Connection;
use PDO;

/** The database of the tests. */
final readonly class Base
{
    public PDO $pdo;
    public Connection $connection;
    private string $schema;

    public function __construct(private Driver $driver)
    {
        $this->pdo = new PDO($driver->setting(), $driver->setting('_USER'), $driver->setting('_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->schema = 'migrations' . (int) getenv('TEST_TOKEN'); // the mutation tests go in several processes
        $this->connection = new Connection($this->pdo);
        $this->use();
    }

    public function reset(): void
    {
        $this->pdo->exec($this->driver === Driver::MySql ? "DROP DATABASE IF EXISTS {$this->schema}" : "DROP SCHEMA IF EXISTS {$this->schema} CASCADE");
        $this->use();
    }

    /** @return list<mixed> the first column */
    public function values(string $query): array
    {
        $statement = $this->pdo->query($query);

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function use(): void
    {
        if ($this->driver === Driver::MySql) {
            $this->pdo->exec("CREATE DATABASE IF NOT EXISTS {$this->schema}");
            $this->pdo->exec("USE {$this->schema}");
        } else {
            $this->pdo->exec("CREATE SCHEMA IF NOT EXISTS {$this->schema}");
            $this->pdo->exec("SET search_path TO {$this->schema}");
        }
    }
}
