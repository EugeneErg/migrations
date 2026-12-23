<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use EugeneErg\Migrations\MigrationInterrupted;
use EugeneErg\Migrations\Migrator;
use EugeneErg\Migrations\State;
use EugeneErg\Migrations\Status;
use DateTimeImmutable;
use DomainException;
use EugeneErg\Preparer\Exception\PlacementException;
use EugeneErg\Preparer\Exception\QueryException;
use EugeneErg\Preparer\Ddl\RawDdl;
use EugeneErg\Preparer\Ddl\TruncateTable;
use EugeneErg\Preparer\Source\Table;
use LogicException;
use Psr\Clock\ClockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Migrations')]
final class MySqlMigratorTest extends MigratorCase
{
    /** @param list<string> $titles */
    #[TestWith([true, ['Dune']])]
    #[TestWith([false, ['Emma', 'Dune']])]
    public function testADeadProcessLeavesAStepInDoubt(bool $done, array $titles): void
    {
        $this->die();
        $books = new Change('books', Books::create(), Books::add('Emma'), Books::add('Dune'));
        $migrator = $this->migrator(new Change('before', Books::add('Before')), $books);
        self::assertSame(['before' => State::Waiting, 'books' => State::Interrupted], $this->states(new Change('before'), $books));
        self::assertSame(['books' => State::Interrupted], $this->states());

        try {
            $migrator->migrate();
            self::fail('It is done.');
        } catch (MigrationInterrupted $exception) {
            self::assertSame(['books', 2], [$exception->migration, $exception->step]);
            self::assertStringContainsString("Step 2 of the migration books was begun, and it is not known whether it is done. Look into the database, and tell it by settle('books', done: true)", $exception->getMessage());
        }

        self::assertSame([], $this->base->values('SELECT title FROM books'), 'nothing is done till then');
        $migrator->settle('books', $done);
        self::assertSame(['books'], $this->migrator($books)->migrate());
        self::assertSame($titles, $this->base->values('SELECT title FROM books ORDER BY id'));
    }

    /** The process may die between a change of data and the next record: the step is not in doubt then. */
    public function testAChangeOfDataIsWrittenDownTogetherWithIt(): void
    {
        $books = new Change('books', Books::create(), Books::add('Dune'));
        $broken = new class implements ClockInterface {
            #[Override]
            public function now(): DateTimeImmutable
            {
                throw new DomainException('dead');
            }
        };

        try {
            (new Migrator($this->base->connection, $broken, [$books]))->migrate();
            self::fail('It is done.');
        } catch (DomainException) {
            self::assertEquals([new Status('books', State::Waiting, 2, null)], $this->migrator($books)->status());
        }

        self::assertSame(['books'], $this->migrator($books)->migrate());
        self::assertSame(['Dune'], $this->base->values('SELECT title FROM books'));
    }

    /** Two tables are emptied there by two statements, and the first of them is done. */
    public function testAStepOfSeveralStatementsIsLeftToAPerson(): void
    {
        $books = new Change('books', Books::create(), Books::add('Dune'), new TruncateTable([Books::table(), new Table('nothing')]));

        try {
            $this->migrator($books)->migrate();
            self::fail('It is done.');
        } catch (QueryException) {
            self::assertSame(['books' => State::Interrupted], $this->states($books));
        }

        self::assertSame([], $this->base->values('SELECT title FROM books'));
    }

    public function testAStepWrittenForAnotherDatabaseIsNotInDoubt(): void
    {
        $books = new Change('books', Books::create(), new RawDdl('VACUUM', 'postgres'));

        try {
            $this->migrator($books)->migrate();
            self::fail('It is done.');
        } catch (PlacementException) {
            self::assertEquals([new Status('books', State::Waiting, 1, null)], $this->migrator($books)->status());
        }
    }

    public function testAClosureMustNotChangeTheStructure(): void
    {
        $books = new Change('books', function (): void {
            $this->base->pdo->exec('CREATE TABLE a (id int)');
        });

        try {
            $this->migrator($books)->migrate();
            self::fail('It is done.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('Step 1 of the migration books has changed the structure from a closure', $exception->getMessage());
        }

        self::assertSame(['books' => State::Interrupted], $this->states($books));
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::MySql;
    }
}
