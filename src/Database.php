<?php

declare(strict_types=1);

namespace EugeneErg\Migrations;

use Closure;
use EugeneErg\Preparer\Compiler\CompiledQuery;
use EugeneErg\Preparer\Database\Connection;
use LogicException;
use Psr\Clock\ClockInterface;

/**
 * What the databases do differently.
 *
 * @internal
 */
final readonly class Database
{
    private bool $isPostgreSql;

    public function __construct(private Connection $connection)
    {
        $version = $connection->fetchValue(new CompiledQuery('SELECT version()'));
        $this->isPostgreSql = \is_string($version) && str_starts_with($version, 'PostgreSQL');
    }

    public function execution(History $history, ClockInterface $clock): Execution
    {
        return $this->isPostgreSql ? new WholeExecution($this->connection, $history, $clock) : new StepExecution($this->connection, $history, $clock);
    }

    /**
     * Two servers may begin at the same moment: the second waits until the first one ends. The lock goes with the
     * connection, so a dead process holds nobody.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function alone(Closure $work): mixed
    {
        if ($this->isPostgreSql) {
            [$lock, $unlock] = ["SELECT 1 FROM (SELECT pg_advisory_lock(hashtext('migrations'), hashtext(current_schema()))) AS l", "SELECT pg_advisory_unlock(hashtext('migrations'), hashtext(current_schema()))"];
        } else {
            [$lock, $unlock] = ["SELECT GET_LOCK(CONCAT('migrations:', MD5(DATABASE())), -1)", "SELECT RELEASE_LOCK(CONCAT('migrations:', MD5(DATABASE())))"];
        }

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
