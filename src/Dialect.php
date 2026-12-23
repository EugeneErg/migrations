<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Query\Statement;

/**
 * What the databases do differently.
 *
 * @internal
 */
interface Dialect
{
    /** A query that waits for the lock of the migrations and gives 1; the lock goes with the connection. */
    public function lock(): string;

    public function unlock(): string;

    /**
     * Whether all the steps may be one transaction, so that a failure undoes the migration whole.
     *
     * @param list<Closure(Connection): void|Statement> $steps
     */
    public function isWhole(array $steps): bool;

    /**
     * Whether the step may be in a transaction.
     *
     * @param Closure(Connection): void|Statement $step
     */
    public function isUndoable(Closure|Statement $step): bool;

    /** Whether one statement, when it fails, may leave something of it in the database. */
    public function leavesTraces(Statement $step): bool;
}
