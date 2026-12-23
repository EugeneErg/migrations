<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use DateTimeImmutable;

/** What the database knows of a migration. */
final readonly class Status
{
    /** @param int $steps how many of its steps are done */
    public function __construct(public string $name, public State $state, public int $steps, public ?DateTimeImmutable $doneAt) {}
}
