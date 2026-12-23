<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use EugeneErg\Preparer\Database\Connection;
use Closure;
use Override;
use Psr\Clock\ClockInterface;

/**
 * PostgreSQL undoes a change of the structure as any other, so a migration is done whole or not at all.
 *
 * @internal
 */
final readonly class WholeExecution implements Execution
{
    public function __construct(private Connection $connection, private History $history, private ClockInterface $clock) {}

    #[Override]
    public function run(Progress $progress, array $steps): void
    {
        $this->connection->transaction(function () use ($progress, $steps): void {
            foreach ($steps as $step) {
                $step instanceof Closure ? $step($this->connection) : $this->connection->execute($step);
            }

            $this->history->save(new Progress($progress->name, \count($steps), doneAt: $this->clock->now()));
        });
    }
}
