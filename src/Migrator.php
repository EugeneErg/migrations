<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Compiler\CompiledQuery;
use EugeneErg\Preparer\Database\Connection;
use InvalidArgumentException;
use LogicException;
use Psr\Clock\ClockInterface;

/**
 * Does the migrations that are not done yet, in the order of the list, each once.
 *
 *     $migrator = new Migrator($connection, $clock, [new CreateBooks(), new AddAuthors()]);
 *     $migrator->migrate();
 */
final readonly class Migrator
{
    /** @var array<string, Migration> by the names */
    private array $migrations;

    private History $history;

    /**
     * @param array<Migration> $migrations all of them, the old ones too
     * @param string           $table      where the database keeps what is done
     *
     * @throws InvalidArgumentException when two have one name
     */
    public function __construct(private Connection $connection, private ClockInterface $clock, array $migrations, string $table = 'applied_migrations')
    {
        $named = [];

        foreach ($migrations as $migration) {
            $name = $migration->name();

            if (isset($named[$name])) {
                throw new InvalidArgumentException('Both ' . $named[$name]::class . ' and ' . $migration::class . " are named {$name}.");
            }

            $named[$name] = $migration;
        }

        $this->migrations = $named;
        $this->history = new History($connection, $table);
    }

    /**
     * @param null|Closure(string): void $told is called with the name of every migration before it begins
     *
     * @return list<string> the names of those done now
     *
     * @throws MigrationInterrupted when a step of an earlier run is in doubt; nothing is done then
     */
    public function migrate(?Closure $told = null): array
    {
        return $this->alone(function (Dialect $dialect) use ($told): array {
            $known = $this->history->all();

            foreach ($known as $progress) {
                if ($progress->begun) {
                    throw new MigrationInterrupted($progress->name, $progress->steps + 1);
                }
            }

            $execution = new Execution($this->connection, $dialect, $this->history, $this->clock);
            $names = [];

            foreach ($this->migrations as $name => $migration) {
                $name = (string) $name;
                $progress = $known[$name] ?? new Progress($name);

                if ($progress->doneAt === null) {
                    if ($told !== null) {
                        $told($name);
                    }

                    $execution->run($progress, $migration->steps());
                    $names[] = $name;
                }
            }

            return $names;
        });
    }

    /** @return list<Status> of the migrations of the list in its order, then of those the list does not have */
    public function status(): array
    {
        $known = $this->history->all();
        $statuses = [];

        foreach ($this->migrations as $name => $migration) {
            $statuses[] = self::statusOf($known[$name] ?? new Progress((string) $name));
        }

        foreach (array_diff_key($known, $this->migrations) as $progress) {
            $statuses[] = $progress->doneAt === null ? self::statusOf($progress) : new Status($progress->name, State::Unknown, $progress->steps, $progress->doneAt);
        }

        return $statuses;
    }

    /**
     * Writes down as done what the database has already, and does nothing of it: to begin with a database that was made
     * without this library.
     */
    public function assume(string ...$names): void
    {
        $this->alone(function () use ($names): void {
            $known = $this->history->all();

            foreach ($names as $name) {
                $migration = $this->migrations[$name] ?? throw new LogicException("There is no migration {$name}.");

                if (isset($known[$name])) {
                    throw new LogicException("The migration {$name} was begun or done already.");
                }

                $this->history->save(new Progress($name, \count($migration->steps()), doneAt: $this->clock->now()));
            }
        });
    }

    /**
     * Tells about the step in doubt of an interrupted migration.
     *
     * @param bool $done true: it is done, go on from the next one; false: nothing of it is done, do it again
     */
    public function settle(string $name, bool $done): void
    {
        $this->alone(function () use ($name, $done): void {
            $progress = $this->history->all()[$name] ?? null;

            if ($progress?->begun !== true) {
                throw new LogicException("The migration {$name} is not interrupted.");
            }

            $this->history->save(new Progress($name, $progress->steps + ($done ? 1 : 0)));
        });
    }

    private static function statusOf(Progress $progress): Status
    {
        return new Status($progress->name, match (true) {
            $progress->begun => State::Interrupted,
            $progress->doneAt !== null => State::Done,
            default => State::Waiting,
        }, $progress->steps, $progress->doneAt);
    }

    /**
     * @template T
     *
     * @param Closure(Dialect): T $work
     *
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        if ($this->connection->inTransaction()) {
            throw new LogicException('A migration begins its transactions by itself: end the one that is open.');
        }

        $version = $this->connection->fetchValue(new CompiledQuery('SELECT version()'));
        $dialect = \is_string($version) && str_starts_with($version, 'PostgreSQL') ? new PostgreSql() : new MySql();

        return (new Lock($this->connection, $dialect))->hold(function () use ($work, $dialect): mixed {
            $this->history->create();

            return $work($dialect);
        });
    }
}
