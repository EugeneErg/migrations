<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

enum State
{
    /** It is to be done by the next migrate(). */
    case Waiting;

    case Done;

    /** The process died in the middle of a step, and nobody knows whether the step is done: {@see Migrator::settle()}. */
    case Interrupted;

    /** It is done, but not in the list: the code is older than the database, or the migration was thrown away. */
    case Unknown;
}
