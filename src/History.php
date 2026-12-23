<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use DateTimeImmutable;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;
use LogicException;

/**
 * The table where the database keeps what was done to it.
 *
 * @internal
 */
final readonly class History
{
    private Table $table;

    public function __construct(private Connection $connection, string $table)
    {
        $this->table = new Table($table, columns: [
            'name' => Column::varchar(255)->primaryKey(),
            'steps' => Column::integer(),
            'begun' => Column::boolean(),
            'done_at' => Column::timestampTz()->nullable(),
        ]);
    }

    public function create(): void
    {
        if (!$this->exists()) {
            $this->connection->execute(new CreateTable($this->table));
        }
    }

    /** @return array<string, Progress> by the names, in the order they were done */
    public function all(): array
    {
        if (!$this->exists()) {
            return [];
        }

        $table = $this->table;

        /** @var list<array{name: string, steps: int, begun: bool, done_at: null|DateTimeImmutable}> $rows by the types of the columns */
        $rows = $this->connection->fetchAll((new SelectQuery())
            ->from($table)
            ->orderBy($table->getDateTime('done_at'))
            ->orderBy($table->getString('name'))
            ->select(['name' => $table->getString('name'), 'steps' => $table->getInteger('steps'), 'begun' => $table->getBoolean('begun'), 'done_at' => $table->getDateTime('done_at')]));
        $all = [];

        foreach ($rows as $row) {
            $all[$row['name']] = new Progress($row['name'], $row['steps'], $row['begun'], $row['done_at']);
        }

        return $all;
    }

    public function save(Progress $progress): void
    {
        $values = ['steps' => $progress->steps, 'begun' => $progress->begun, 'done_at' => $progress->doneAt];
        $this->connection->execute((new InsertQuery($this->table))->set(['name' => $progress->name, ...$values])->onConflictUpdate(['name'], $values));
    }

    private function exists(): bool
    {
        $name = $this->table->getName();
        $found = $this->connection->schema()->table($name);

        if ($found !== null && array_diff_key($this->table->getColumns(), $found->getColumns()) !== []) {
            throw new LogicException("The table {$name} is of something else: name another one for the migrations.");
        }

        return $found !== null;
    }
}
