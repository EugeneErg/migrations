<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use EugeneErg\Preparer\Query\Statement;
use Closure;
use EugeneErg\Preparer\Database\Connection;

/**
 * How the steps of a migration are done, so that a failure leaves the database in a state that is known.
 *
 * @internal
 */
interface Execution
{
    /** @param list<Closure(Connection): void|Statement> $steps all the steps of the migration, those done too */
    public function run(Progress $progress, array $steps): void;
}
