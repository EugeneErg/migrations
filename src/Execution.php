<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Query\Statement;
use LogicException;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Does the steps of a migration so that a failure leaves the database in a state that is known.
 *
 * @internal
 */
final readonly class Execution
{
    public function __construct(private Connection $connection, private History $history, private ClockInterface $clock) {}

    /** @param list<Closure(Connection): void|Statement> $steps all the steps of the migration, those done too */
    public function run(Progress $progress, array $steps): void
    {
        if ($progress->steps === 0 && $this->isWhole($steps)) {
            $this->connection->transaction(function () use ($progress, $steps): void {
                foreach ($steps as $step) {
                    $this->do($step);
                }

                $this->finish($progress->name, $steps);
            });

            return;
        }

        // every step is written down before it begins: after a failure the migration goes on from the step that failed,
        // and after the death of the process the step in doubt is known
        foreach (\array_slice($steps, $progress->steps, preserve_keys: true) as $done => $step) {
            $this->history->save(new Progress($progress->name, $done, begun: true));

            if ($step instanceof Statement && !$this->connection->isTransactional($step)) {
                $this->alone($step, $progress->name, $done);
            } else {
                $this->undoable($step, $progress->name, $done);
            }
        }

        $this->finish($progress->name, $steps);
    }

    /**
     * Whether all the steps may be one transaction, so that a failure undoes the migration whole. MySQL ends a transaction
     * when a closure changes the structure against the rule, and then it has to be known which step it was.
     *
     * @param list<Closure(Connection): void|Statement> $steps
     */
    private function isWhole(array $steps): bool
    {
        $isPostgreSql = $this->connection->family() === 'postgres';

        foreach ($steps as $step) {
            if (!($step instanceof Closure ? $isPostgreSql : $this->connection->isTransactional($step))) {
                return false;
            }
        }

        return true;
    }

    /** @param Closure(Connection): void|Statement $step */
    private function do(Closure|Statement $step): void
    {
        $step instanceof Closure ? $step($this->connection) : $this->connection->execute($step);
    }

    /** @param list<Closure(Connection): void|Statement> $steps */
    private function finish(string $name, array $steps): void
    {
        $this->history->save(new Progress($name, \count($steps), doneAt: $this->clock->now()));
    }

    /** @throws Throwable */
    private function alone(Statement $step, string $name, int $done): void
    {
        $isAtomic = true;

        try {
            $isAtomic = $step instanceof CreateIndex || $this->connection->isAtomic($step); // a broken index is dropped by Preparer itself, while the connection is there
            $this->connection->execute($step);
        } catch (Throwable $exception) {
            if ($isAtomic) { // else a part of it may be there, and a person has to look
                $this->history->save(new Progress($name, $done));
            }

            throw $exception;
        }
    }

    /**
     * @param Closure(Connection): void|Statement $step
     *
     * @throws Throwable
     */
    private function undoable(Closure|Statement $step, string $name, int $done): void
    {
        $isUndone = true;

        try {
            $this->connection->transaction(function () use ($step, $name, $done, &$isUndone): void {
                $this->do($step);

                if (!$this->connection->inTransaction()) {
                    $isUndone = false;

                    throw new LogicException('Step ' . ($done + 1) . " of the migration {$name} has changed the structure from a closure, and MySQL has ended the transaction: give the change of the structure as a statement, a step of its own.");
                }

                $this->history->save(new Progress($name, $done + 1));
            });
        } catch (Throwable $exception) {
            if ($isUndone) {
                $this->history->save(new Progress($name, $done));
            }

            throw $exception;
        }
    }
}
