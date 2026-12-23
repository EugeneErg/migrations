<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Compiler\CompiledQuery;
use EugeneErg\Preparer\Database\Connection;
use LogicException;

/**
 * Two servers may begin at the same moment: the second waits until the first one ends. The lock goes with the
 * connection, so a dead process holds nobody.
 *
 * @internal
 */
final readonly class Lock
{
    public function __construct(private Connection $connection, private Dialect $dialect) {}

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function hold(Closure $work): mixed
    {
        if ($this->connection->fetchValue(new CompiledQuery($this->dialect->lock())) !== 1) {
            throw new LogicException('The database has not given the lock.');
        }

        try {
            return $work();
        } finally {
            $this->connection->fetchValue(new CompiledQuery($this->dialect->unlock()));
        }
    }
}
