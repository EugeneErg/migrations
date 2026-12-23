# eugene-erg/migrations

Migrations for PostgreSQL and MySQL by [eugeneerg/preparer](https://github.com/EugeneErg/Preparer): written once for both, each done once, and never left half done in silence.

```bash
composer require eugene-erg/migrations
```

PHP 8.3+, no framework.

## A migration

```php
use EugeneErg\Migrations\Migration;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Ddl\{AlterTable, CreateTable};
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

final readonly class CreateBooks implements Migration
{
    public function name(): string
    {
        return 'create books';   // stays forever: the database knows the migration by it
    }

    public function steps(): array
    {
        $books = new Table('books', columns: [
            'id' => Column::bigInt()->identity()->primaryKey(),
            'title' => Column::varchar(200),
        ]);

        return [
            new CreateTable($books),
            new AlterTable($books, ['year' => Column::integer()->nullable()]),
            static function (Connection $database): void {
                // a change of data one statement is not enough for
            },
        ];
    }
}
```

Describe the tables in a migration as they were at its time, and not by the class your code uses now: that one will change.

## To migrate

```php
$migrator = new Migrator($connection, $clock, [new CreateBooks(), new AddAuthors()]);
$migrator->migrate();   // the names of those done now
```

- **The list tells the order**, and holds the old migrations too. Nothing is found by scanning folders. A library may give its migrations as a list: put them into yours.
- **Two servers at once are no trouble**: the second waits until the first one ends.
- **There is no way back.** A dropped column does not return with its data: a mistake is mended by the next migration.
- `status()` tells of each migration: `Waiting`, `Done`, `Interrupted`, or `Unknown`, which is done but not in the list.
- `assume('create books')` writes down as done what a database made before has already.

The database keeps what is done in the table `applied_migrations`; the last argument of `Migrator` names another.

## When a migration fails

**PostgreSQL** undoes the whole migration. A few statements it does only outside of a transaction: `CreateIndex` with `concurrently: true`, `CreateDatabase`, `DropDatabase`. A migration with one of them is done step by step, as in MySQL.

**MySQL** cannot undo a change of the structure. So the steps are written down one by one, and the next `migrate()` goes on from the step that failed: mend it and run again. The steps before it are not repeated, so do not change those.

Sometimes nobody knows what is left of a step:

- the process has died in the middle of it;
- an index made `concurrently` has failed, and PostgreSQL has kept a broken one: drop it;
- a step of MySQL was of several statements, as to rename a column and to change its type at once.

The next `migrate()` does nothing then and throws `MigrationInterrupted`, which names the step. Look into the database and tell it:

```php
$migrator->settle('create books', done: true);    // it is done: go on from the next one
$migrator->settle('create books', done: false);   // it is not: do it again
```

A closure is for data only. If it changes the structure, MySQL ends the transaction, and the migration stops as interrupted.

## Development

```bash
composer check   # code style, PHPStan at the highest level, tests, mutation tests
```

The tests need both PostgreSQL and MySQL: the variables `DATABASE_PGSQL` and `DATABASE_MYSQL`, with `_USER` and `_PASSWORD`, tell where they are (see `phpunit.dist.xml`).
