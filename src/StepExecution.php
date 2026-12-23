<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Access\AccessStatement;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Query\Statement;
use LogicException;
use Override;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * MySQL cannot undo a change of the structure. So every step is written down before it begins: after a failure the migration goes
 * on from the step that failed, and after the death of the process the step in doubt is known.
 *
 * @internal
 */
final readonly class StepExecution implements Execution
{
    public function __construct(private Connection $connection, private History $history, private ClockInterface $clock) {}

    #[Override]
    public function run(Progress $progress, array $steps): void
    {
        $name = $progress->name;

        foreach (\array_slice($steps, $progress->steps, preserve_keys: true) as $done => $step) {
            $this->history->save(new Progress($name, $done, begun: true));

            if ($step instanceof DdlStatement || $step instanceof AccessStatement) {
                $this->structure($step, $name, $done);
            } else {
                $this->data($step, $name, $done);
            }
        }

        $this->history->save(new Progress($name, \count($steps), doneAt: $this->clock->now()));
    }

    /** @throws Throwable */
    private function structure(Statement $step, string $name, int $done): void
    {
        $compiled = $this->connection->compile($step);

        try {
            $this->connection->execute($compiled);
        } catch (Throwable $exception) {
            if (\count($compiled->statements()) === 1) { // it has left nothing; of several some may be done, and a person has to look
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
    private function data(Closure|Statement $step, string $name, int $done): void
    {
        $isUndone = true;

        try {
            $this->connection->transaction(function () use ($step, $name, $done, &$isUndone): void {
                $step instanceof Closure ? $step($this->connection) : $this->connection->execute($step);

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
