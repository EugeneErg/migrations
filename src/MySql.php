<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Access\AccessStatement;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Query\Statement;
use Override;

/**
 * Ends the transaction at every change of the structure, and cannot undo it.
 *
 * @internal
 */
final readonly class MySql implements Dialect
{
    #[Override]
    public function lock(): string
    {
        return "SELECT GET_LOCK(CONCAT('migrations:', MD5(DATABASE())), -1)";
    }

    #[Override]
    public function unlock(): string
    {
        return "SELECT RELEASE_LOCK(CONCAT('migrations:', MD5(DATABASE())))";
    }

    #[Override]
    public function isWhole(array $steps): bool
    {
        return false; // a closure may change the structure against the rule, and that has to be known by the step
    }

    #[Override]
    public function isUndoable(Closure|Statement $step): bool
    {
        return !$step instanceof DdlStatement && !$step instanceof AccessStatement;
    }

    #[Override]
    public function leavesTraces(Statement $step): bool
    {
        return false;
    }
}
