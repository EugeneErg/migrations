<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use RuntimeException;

/** A step was begun, and nobody knows whether it is done: a person has to look, and to tell it by {@see Migrator::settle()}. */
final class MigrationInterrupted extends RuntimeException
{
    /** @param int $step its number, from one */
    public function __construct(public readonly string $migration, public readonly int $step)
    {
        parent::__construct("Step {$step} of the migration {$migration} was begun, and it is not known whether it is done. Look into the database, and tell it by settle('{$migration}', done: true) or settle('{$migration}', done: false).");
    }
}
