<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use Closure;
use EugeneErg\Migrations\Migration;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Query\Statement;
use Override;

final readonly class Change implements Migration
{
    /** @var list<Closure(Connection): void|Statement> */
    private array $steps;

    /** @param Closure(Connection): void|Statement ...$steps */
    public function __construct(private string $name, Closure|Statement ...$steps)
    {
        $this->steps = array_values($steps);
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function steps(): array
    {
        return $this->steps;
    }
}
