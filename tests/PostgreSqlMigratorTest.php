<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use DomainException;
use EugeneErg\Migrations\State;
use EugeneErg\Migrations\Status;
use EugeneErg\Preparer\Database\QueryException;
use EugeneErg\Preparer\Ddl\CreateDatabase;
use EugeneErg\Preparer\Ddl\DropDatabase;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Migrations')]
final class PostgreSqlMigratorTest extends MigratorCase
{
    public function testADeadProcessLeavesNothing(): void
    {
        $this->die();
        $books = new Change('books', Books::create(), Books::add('Emma'));
        self::assertSame(['books'], $this->migrator($books)->migrate());
        self::assertSame(['Emma'], $this->base->values('SELECT title FROM books'));
    }

    public function testAFailureUndoesTheMigrationWhole(): void
    {
        $books = new Change('books', Books::create(), Books::add('Dune'), static fn() => throw new DomainException());

        try {
            $this->migrator($books)->migrate();
            self::fail('It is done.');
        } catch (DomainException) {
            self::assertEquals([new Status('books', State::Waiting, 0, null)], $this->migrator($books)->status());
        }

        self::assertSame(['applied_migrations'], $this->base->connection->schema()->tables());
    }

    public function testABrokenIndexIsLeftToAPerson(): void
    {
        $books = new Change('books', Books::create(), Books::add('Dune'), Books::add('Dune'), Books::index());

        try {
            $this->migrator($books)->migrate();
            self::fail('It is done.');
        } catch (QueryException) {
            self::assertEquals([new Status('books', State::Interrupted, 3, null)], $this->migrator($books)->status());
        }

        self::assertCount(1, $this->base->connection->schema()->indexes('books'), 'the database keeps it, though it is of no use');
        $this->base->pdo->exec('DROP INDEX books_title');
        $this->base->pdo->exec('DELETE FROM books WHERE id = 1');
        $this->migrator($books)->settle('books', done: false);
        self::assertSame(['books'], $this->migrator($books)->migrate());
    }

    public function testADatabaseIsMadeOutsideOfATransaction(): void
    {
        $name = 'made' . (int) getenv('TEST_TOKEN');
        $steps = [new DropDatabase($name, ifExists: true), new CreateDatabase($name)];
        self::assertSame(['base'], $this->migrator(new Change('base', ...$steps))->migrate());

        try {
            $this->migrator(new Change('again', new CreateDatabase($name)))->migrate();
            self::fail('It is done.');
        } catch (QueryException) {
            self::assertSame(['again' => State::Waiting, 'base' => State::Unknown], $this->states(new Change('again')));
        }

        self::assertSame(['drop'], $this->migrator(new Change('drop', new DropDatabase($name)))->migrate());
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
