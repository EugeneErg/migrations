<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Ddl\CreateDatabase;
use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\DropDatabase;
use EugeneErg\Preparer\Query\Statement;
use Override;

/**
 * Undoes a change of the structure as any other, but for the few it does not do in a transaction.
 *
 * @internal
 */
final readonly class PostgreSql implements Dialect
{
    #[Override]
    public function lock(): string
    {
        return "SELECT 1 FROM (SELECT pg_advisory_lock(hashtext('migrations'), hashtext(current_schema()))) AS l";
    }

    #[Override]
    public function unlock(): string
    {
        return "SELECT pg_advisory_unlock(hashtext('migrations'), hashtext(current_schema()))";
    }

    #[Override]
    public function isWhole(array $steps): bool
    {
        return array_filter($steps, fn(Closure|Statement $step): bool => !$this->isUndoable($step)) === [];
    }

    #[Override]
    public function isUndoable(Closure|Statement $step): bool
    {
        return !$step instanceof CreateDatabase && !$step instanceof DropDatabase && !self::isConcurrent($step);
    }

    #[Override]
    public function leavesTraces(Statement $step): bool
    {
        return self::isConcurrent($step); // a broken index of that name
    }

    /** @param Closure(Connection): void|Statement $step */
    private static function isConcurrent(Closure|Statement $step): bool
    {
        return $step instanceof CreateIndex && $step->concurrently;
    }
}
