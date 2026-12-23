<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Compiler\CompiledQuery;
use EugeneErg\PreparerPdo\Connection;
use LogicException;

/**
 * Two servers may begin at the same moment: the second waits until the first one ends. The lock goes with the
 * connection, so a dead process holds nobody.
 *
 * @internal
 */
final readonly class Lock
{
    public function __construct(private Connection $connection) {}

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function hold(Closure $work): mixed
    {
        [$lock, $unlock] = $this->connection->family() === 'postgres' ? [
            "SELECT 1 FROM (SELECT pg_advisory_lock(hashtext('migrations'), hashtext(current_schema()))) AS l",
            "SELECT pg_advisory_unlock(hashtext('migrations'), hashtext(current_schema()))",
        ] : [
            "SELECT GET_LOCK(CONCAT('migrations:', MD5(DATABASE())), -1)",
            "SELECT RELEASE_LOCK(CONCAT('migrations:', MD5(DATABASE())))",
        ];

        if ($this->connection->fetchValue(new CompiledQuery($lock)) !== 1) {
            throw new LogicException('The database has not given the lock.');
        }

        try {
            return $work();
        } finally {
            $this->connection->fetchValue(new CompiledQuery($unlock));
        }
    }
}
