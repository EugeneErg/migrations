<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

/** Every test goes on both: the variables DATABASE_PGSQL and DATABASE_MYSQL tell where they are. */
enum Driver: string
{
    case PostgreSql = 'PGSQL';
    case MySql = 'MYSQL';

    public function setting(string $suffix = ''): string
    {
        return (string) getenv("DATABASE_{$this->value}{$suffix}");
    }
}
