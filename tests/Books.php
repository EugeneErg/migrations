<?php

declare(strict_types=1);

namespace EugeneErg\Migrations\Tests;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\Preparer\Source\Table;

final class Books
{
    public static function table(): Table
    {
        return new Table('books', columns: ['id' => Column::bigInt()->identity()->primaryKey(), 'title' => Column::varchar(20)]);
    }

    public static function create(): CreateTable
    {
        return new CreateTable(self::table());
    }

    /** Unique, and made without stopping those who write to the table. */
    public static function index(): CreateIndex
    {
        $books = self::table();

        return new CreateIndex('books_title', $books, [$books->getString('title')], unique: true, concurrently: true);
    }

    public static function add(string $title): InsertQuery
    {
        return (new Rows())->insert(self::table(), ['title' => $title]);
    }
}
