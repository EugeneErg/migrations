<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use DateTimeImmutable;

/**
 * How far a migration has gone, as the table of the history has it.
 *
 * @internal
 */
final readonly class Progress
{
    public function __construct(public string $name, public int $steps = 0, public bool $begun = false, public ?DateTimeImmutable $doneAt = null) {}
}
