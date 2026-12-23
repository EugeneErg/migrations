<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Migrations')]
final class PostgreSqlMigratorTest extends MigratorCase
{
    public function testADeadProcessLeavesNothing(): void
    {
        $this->die();
        $books = new Change('books', Books::create(), Books::add('Emma'));
        self::assertSame(['books'], $this->migrator($books)->migrate());
        self::assertSame(['Emma'], $this->base->values('SELECT title FROM books'));
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
