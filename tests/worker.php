<?php

declare(strict_types=1);

use EugeneErg\Migrations\Migrator;
use EugeneErg\Migrations\Tests\Base;
use EugeneErg\Migrations\Tests\Books;
use EugeneErg\Migrations\Tests\Change;
use EugeneErg\Migrations\Tests\Driver;
use EugeneErg\Migrations\Tests\Watch;

// A server that migrates: the second step says that it is begun, and lasts as long as it is told.
require __DIR__ . '/../vendor/autoload.php';

$base = new Base(Driver::from((string) getenv('DRIVER')));
$migrator = new Migrator($base->connection, new Watch(), [new Change('books', Books::create(), static function (): void {
    echo "begun\n";
    usleep((int) getenv('SLOWLY') * 1000);
}, Books::add('Dune'))]);
echo "ready\n";
fgets(STDIN);
echo json_encode($migrator->migrate()), "\n";
