<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use DateTimeImmutable;
use DomainException;
use EugeneErg\Migrations\Migrator;
use EugeneErg\Migrations\State;
use EugeneErg\Migrations\Status;
use EugeneErg\Preparer\Ddl\AlterTable;
use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateSequence;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Exception\PlacementException;
use EugeneErg\Preparer\Range;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Schema\ColumnType;
use EugeneErg\Preparer\Schema\Sequence;
use EugeneErg\Preparer\Source\Table;
use EugeneErg\Preparer\Type\StringType;
use InvalidArgumentException;
use LogicException;
use Override;
use PHPUnit\Framework\TestCase;
use EugeneErg\Preparer\Exception\QueryException;

abstract class MigratorCase extends TestCase
{
    protected Base $base;
    protected Watch $watch;

    #[Override]
    protected function setUp(): void
    {
        $this->base = new Base($this->driver());
        $this->base->reset();
        $this->watch = new Watch(new DateTimeImmutable('2026-01-01 12:00:00+00'));
    }

    abstract protected function driver(): Driver;

    final public function testEachIsDoneOnceInTheOrderOfTheList(): void
    {
        $first = new Change('books', Books::create(), Books::add('Dune'));
        $second = new Change('years', new AlterTable(Books::table(), ['year' => Column::integer()->nullable()]), static function ($connection): void {
            $connection->execute(Books::add('Emma'));
        });
        self::assertSame(['books' => State::Waiting], $this->states($first));
        self::assertSame([], $this->base->connection->schema()->tables(), 'to ask is not to change');

        self::assertSame(['books'], $this->migrator($first)->migrate());
        self::assertSame(['books' => State::Done, 'years' => State::Waiting], $this->states($first, $second));

        $told = [];
        self::assertSame(['years', 'nothing'], $this->migrator($first, $second, new Change('nothing'))->migrate(static function (string $name) use (&$told): void {
            $told[] = $name;
        }));
        self::assertSame(['years', 'nothing'], $told);
        self::assertSame([], $this->migrator($first, $second, new Change('nothing'))->migrate());
        self::assertSame(['Dune', 'Emma'], $this->base->values('SELECT title FROM books ORDER BY id'));
        self::assertSame([null, null], $this->base->values('SELECT year FROM books'));
    }

    final public function testStatus(): void
    {
        $this->migrator(new Change('2', Books::create(), Books::add('Dune')), new Change('1'))->migrate();
        $done = new DateTimeImmutable('2026-01-01 12:00:00+00');

        self::assertEquals([new Status('3', State::Waiting, 0, null), new Status('1', State::Done, 0, $done), new Status('2', State::Unknown, 2, $done)], $this->migrator(new Change('3'), new Change('1'))->status());
    }

    final public function testAFailureStopsAndTheNextRunGoesOn(): void
    {
        $fails = true;
        $books = new Change('books', Books::create(), Books::add('Dune'), static function ($connection) use (&$fails): void {
            $connection->execute(Books::add('Emma'));

            if ($fails) { // @phpstan-ignore if.alwaysTrue (it is changed below)
                throw new DomainException('no disk');
            }
        });
        $next = new Change('next', Books::add('Next'));

        try {
            $this->migrator($books, $next)->migrate();
            self::fail('It is done.');
        } catch (DomainException $exception) {
            self::assertSame('no disk', $exception->getMessage());
        }

        self::assertSame(['books' => State::Waiting, 'next' => State::Waiting], $this->states($books, $next));
        self::assertFalse($this->base->connection->inTransaction());
        $fails = false;
        self::assertSame(['books', 'next'], $this->migrator($books, $next)->migrate());
        self::assertSame(['Dune', 'Emma', 'Next'], $this->base->values('SELECT title FROM books ORDER BY id'));
    }

    final public function testAWrongChangeOfTheStructureIsBegunAgain(): void
    {
        $wrong = new AlterTable(Books::table(), ['nothing' => Column::drop()]);

        for ($times = 0; $times < 2; ++$times) {
            try {
                $this->migrator(new Change('books', Books::create(), $wrong))->migrate();
                self::fail('It is done.');
            } catch (QueryException) {
                self::assertSame(['books' => State::Waiting], $this->states(new Change('books')));
            }
        }

        $right = new AlterTable(Books::table(), ['title' => Column::drop()]);
        self::assertSame(['books'], $this->migrator(new Change('books', Books::create(), $right))->migrate());
    }

    final public function testAChangeOfTypeThatFailsIsBegunAgain(): void
    {
        $years = new AlterTable(Books::table(), ['title' => Column::integer()->change(using: static fn(StringType $title) => $title->toInteger())]);
        $books = new Change('books', Books::create(), Books::add('Dune'), $years);

        for ($times = 0; $times < 2; ++$times) {
            try {
                $this->migrator($books)->migrate();
                self::fail('It is done.');
            } catch (QueryException) {
                self::assertSame(['books' => State::Waiting], $this->states($books), 'not interrupted: nothing of it is there');
            }
        }
    }

    final public function testWhatTheStructureHasBesidesColumns(): void
    {
        $days = static fn(): Table => (new Table('days', columns: ['day' => Column::date()->primaryKey()]))
            ->partitionByRange('day', ['y2025' => Range::of('2025-01-01', '2026-01-01')])
        ;
        $numbers = new Sequence('numbers', start: 5);

        $this->migrator(
            new Change('made', new CreateSequence($numbers), new CreateTable($days())),
            new Change('changed', new AlterTable($days(), ['day' => Column::keep()->comment('Of work')], partitions: ['y2026' => Range::of('2026-01-01', '2027-01-01')])),
        )->migrate();

        $schema = $this->base->connection->schema();
        self::assertSame(['numbers'], array_map(static fn(Sequence $sequence): string => $sequence->name, $schema->sequences()));
        self::assertSame(['y2025', 'y2026'], array_keys($schema->table('days')?->getPartitioning()->parts ?? []));
        self::assertSame('Of work', ($schema->table('days')?->getColumns()['day'] ?? null)?->comment);
    }

    final public function testChangesOfColumns(): void
    {
        $this->migrator(new Change('books', Books::create(), Books::add('Dune')), new Change('columns', new AlterTable(Books::table(), [
            'title' => Column::rename('name')->type(ColumnType::varchar(50)),
            'year' => Column::integer()->default(1965),
        ]), new AlterTable(new Table('books'), ['year' => Column::keep()->nullable()])))->migrate();

        self::assertSame(['Dune'], $this->base->values('SELECT name FROM books'));
        $columns = $this->base->connection->schema()->table('books')?->getColumns() ?? [];
        self::assertSame(['id', 'name', 'year'], array_keys($columns));
        self::assertSame(50, ($columns['name'] ?? null)?->type->length);
        self::assertTrue(($columns['year'] ?? null)?->nullable);
    }

    final public function testAnIndexMadeWithoutStoppingOthers(): void
    {
        $steps = [Books::create(), Books::add('Dune'), Books::index()];
        self::assertSame(['books'], $this->migrator(new Change('books', ...$steps))->migrate());
        self::assertSame(['books' => State::Done], $this->states(new Change('books', ...$steps)));

        try {
            $this->migrator(new Change('books', ...$steps), new Change('fails', Books::add('Emma'), static fn() => throw new DomainException(), Books::index()))->migrate();
            self::fail('It is done.');
        } catch (DomainException) {
            self::assertSame(1, $this->migrator(new Change('fails'))->status()[0]->steps ?? null, 'the first step is not repeated');
        }

        $this->expectException(QueryException::class); // the index is there
        $this->base->connection->execute(Books::add('Dune'));
    }

    final public function testAnIndexThatFailsLeavesNothing(): void
    {
        $books = new Change('books', Books::create(), Books::add('Dune'), Books::add('Dune'), Books::index());

        for ($times = 0; $times < 2; ++$times) {
            try {
                $this->migrator($books)->migrate();
                self::fail('It is done.');
            } catch (QueryException) {
                self::assertEquals([new Status('books', State::Waiting, 3, null)], $this->migrator($books)->status());
            }
        }

        $this->base->pdo->exec('DELETE FROM books WHERE id = 1');
        self::assertSame(['books'], $this->migrator($books)->migrate());
    }

    final public function testAStepThatIsNoSqlIsNotInDoubt(): void
    {
        $index = new CreateIndex('books_title', Books::table(), [Books::table()->getString('title')], concurrently: true); // the column is of another object

        try {
            $this->migrator(new Change('books', Books::create(), $index))->migrate();
            self::fail('It is done.');
        } catch (PlacementException) {
            self::assertEquals([new Status('books', State::Waiting, 1, null)], $this->migrator(new Change('books'))->status());
        }
    }

    final public function testADatabaseMadeBefore(): void
    {
        $this->base->connection->execute(Books::create());
        $books = new Change('books', Books::create());
        $this->migrator($books, new Change('next'))->assume('books');

        self::assertSame(['next'], $this->migrator($books, new Change('next'))->migrate());
        self::assertSame(1, $this->migrator($books)->status()[0]->steps ?? null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The migration books was begun or done already.');
        $this->migrator($books)->assume('books');
    }

    final public function testAssumesOnlyWhatItHas(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('There is no migration boks.');
        $this->migrator(new Change('books'))->assume('boks');
    }

    final public function testSettlesOnlyWhatIsInterrupted(): void
    {
        $this->migrator(new Change('books'))->migrate();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The migration books is not interrupted.');
        $this->migrator(new Change('books'))->settle('books', true);
    }

    final public function testOthersMayMigrateAfterASuccessAndAfterAFailure(): void
    {
        $this->migrator(new Change('one'))->migrate();
        $other = new Migrator((new Base($this->driver()))->connection, $this->watch, [new Change('one'), new Change('two')]);
        self::assertSame(['two'], $other->migrate(), 'it would wait forever');

        try {
            $this->migrator(new Change('three', static fn() => throw new DomainException()))->migrate();
            self::fail('It is done.');
        } catch (DomainException) {
            self::assertSame([], $other->migrate());
        }
    }

    final public function testTheLongestName(): void
    {
        $name = str_repeat('я', 255);
        self::assertSame([$name], $this->migrator(new Change($name))->migrate());

        $this->expectException(QueryException::class);
        $this->migrator(new Change("{$name}я", Books::create()))->migrate();
    }

    final public function testNothingToSettle(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The migration books is not interrupted.');
        $this->migrator()->settle('books', true);
    }

    final public function testTwoOfOneName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Both ' . Change::class . ' and ' . Change::class . ' are named books.');
        $this->migrator(new Change('books'), new Change('books'));
    }

    final public function testATransactionIsNotOpen(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('end the one that is open');
        $this->base->connection->transaction(fn() => $this->migrator()->migrate());
    }

    final public function testATableOfSomethingElse(): void
    {
        $this->base->pdo->exec('CREATE TABLE migrations (id int, migration varchar(255), batch int)');
        self::assertSame([], $this->migrator()->migrate(), 'it has a name of its own');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The table migrations is of something else');
        (new Migrator($this->base->connection, $this->watch, [], 'migrations'))->migrate();
    }

    final public function testTwoServersAtOnce(): void
    {
        $servers = [$this->server(300), $this->server(300)];

        foreach ($servers as [, , $output]) {
            self::assertSame("ready\n", fgets($output));
        }

        foreach ($servers as [, $input]) {
            fwrite($input, "\n");
        }

        $answers = array_map(static fn(array $server): string => (string) stream_get_contents($server[2]), $servers);
        sort($answers);
        self::assertSame(["[]\n", "begun\n[\"books\"]\n"], $answers);
        self::assertSame(['Dune'], $this->base->values('SELECT title FROM books'));
    }

    protected function migrator(Change ...$changes): Migrator
    {
        return new Migrator($this->base->connection, $this->watch, $changes);
    }

    /** @return array<string, State> */
    protected function states(Change ...$changes): array
    {
        return array_column(array_map(static fn(Status $status): array => [$status->name, $status->state], $this->migrator(...$changes)->status()), 1, 0);
    }

    /** @return array{resource, resource, resource} the process, its input and its output */
    protected function server(int $slowly): array
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/worker.php'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes, null, ['DRIVER' => $this->driver()->value, 'SLOWLY' => (string) $slowly] + getenv());
        self::assertIsResource($process);

        return [$process, $pipes[0] ?? self::fail(), $pipes[1] ?? self::fail()];
    }

    /** The process dies in the middle of the second step. */
    protected function die(): void
    {
        [$process, $input, $output] = $this->server(60_000);
        fgets($output);
        fwrite($input, "\n");
        self::assertSame("begun\n", fgets($output));
        proc_terminate($process, 9);
        proc_close($process);
    }
}
