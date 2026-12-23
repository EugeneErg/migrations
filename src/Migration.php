<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Query\Statement;

/** One change of the database, done once. */
interface Migration
{
    /** It stays with the migration forever: by it the database knows that the migration is done. */
    public function name(): string;

    /**
     * One change a step. A statement creates or alters a table, or changes data; a closure changes data when one
     * statement is not enough, and does not touch the structure.
     *
     * @return list<Closure(Connection): void|Statement>
     */
    public function steps(): array;
}
