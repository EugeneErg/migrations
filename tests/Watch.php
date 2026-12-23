<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/** A clock which stands still. */
final class Watch implements ClockInterface
{
    public function __construct(public DateTimeImmutable $time = new DateTimeImmutable()) {}

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->time;
    }
}
