# Database

- [Introduction](#introduction)
- [Connecting](#connecting)
    - [SQLite](#sqlite)
    - [Other databases](#other-databases)
- [Running queries](#running-queries)
    - [Fetching rows](#fetching-rows)
    - [Fetching a single value](#fetching-a-single-value)
    - [Inserting, updating and deleting](#inserting-updating-and-deleting)
- [Transactions](#transactions)
- [Schema migrations](#schema-migrations)
    - [Creating a migration](#creating-a-migration)
    - [Running migrations](#running-migrations)
    - [Checking what has run](#checking-what-has-run)
    - [Running migrations from code](#running-migrations-from-code)
- [Method reference](#method-reference)
    - [Db](#db)
    - [Migrations](#migrations)

## Introduction

`Sapling\Database\Db` wraps PDO for SQL you write yourself. Each query is one call with `?` placeholders, and rows come back as arrays keyed by column name.

## Connecting

Register the database once in `bootstrap.php`, and any class can then ask for `Db` in its constructor. As a closure, it only connects when something uses it:

```php
$app->container->set(Db::class, fn(): Db => Db::sqlite($config->get('db_file')));
```

### SQLite

`Db::sqlite()` opens a SQLite database file, creating it if needed, and applies these pragmas:

| Pragma | What it does |
| --- | --- |
| `journal_mode = WAL` | Readers don't block the writer |
| `synchronous = NORMAL` | Commits don't wait for the disk. A power cut can lose the last few, but can't corrupt the file |
| `foreign_keys = ON` | Foreign keys are enforced |
| `busy_timeout = 5000` | A locked database is retried for 5 seconds before "database is locked" |
| `journal_size_limit = 67108864` | The WAL file shrinks back to 64 MB after a big write |

To set more pragmas, use `$db->pdo` when you register the database:

```php
$app->container->set(Db::class, function () use ($config): Db {
    $db = Db::sqlite($config->get('db_file'));
    $db->pdo->exec('PRAGMA cache_size = -20000');

    return $db;
});
```

### Other databases

For MySQL, PostgreSQL or anything else PDO supports, create the connection yourself and wrap it in `new Db()`, which sets it to throw on errors and fetch rows by name:

```php
$app->container->set(Db::class, function () use ($config): Db {
    $pdo = new PDO($config->get('db_dsn'), $config->get('db_user'), $config->get('db_password'));

    return new Db($pdo);
});
```

## Running queries

Every method takes the SQL and a list of values for its `?` placeholders:

```php
$sql = <<<SQL
    SELECT id, title, author
    FROM books
    WHERE author = ?
    ORDER BY title
    SQL;

$books = $this->db->all($sql, [$author]);
```

An int or a bool is bound as that type, a backed enum as its value, and anything else as a string. A query that fails throws a `PDOException`, which you can catch to handle a duplicate ISBN.

### Fetching rows

`all()` returns every row as a list, and `one()` returns the first row, or `null` when there isn't one:

```php
$sql = <<<SQL
    SELECT id, title, author
    FROM books
    WHERE isbn = ?
    SQL;

$book = $this->db->one($sql, [$isbn]);
if ($book === null) abort(404, 'That book is not in the catalogue.');
```

### Fetching a single value

For a count or a single field, `value()` returns the first column of the first row as a [`Value`](values.md):

```php
$sql = <<<SQL
    SELECT count(*)
    FROM loans
    WHERE member_id = ?
      AND returned_at IS NULL
    SQL;

$onLoan = $this->db->value($sql, [$memberId])->int();
```

### Inserting, updating and deleting

Statements that change data go through `run()`, which returns how many rows changed. After an insert, `lastId()` returns the new row's id as a string:

```php
$sql = <<<SQL
    INSERT INTO books (isbn, title, author)
    VALUES (?, ?, ?)
    SQL;

$this->db->run($sql, [$isbn, $title, $author]);
$id = $this->db->lastId();
```

## Transactions

`transaction()` runs a closure and commits its writes, or rolls them all back if it throws. It returns the closure's result:

```php
$loanId = $this->db->transaction(function (Db $db) use ($bookId, $memberId): string {
    $sql = <<<SQL
        INSERT INTO loans (book_id, member_id, due_at)
        VALUES (?, ?, date('now', '+21 days'))
        SQL;

    $db->run($sql, [$bookId, $memberId]);
    $loanId = $db->lastId();

    $sql = <<<SQL
        UPDATE books
        SET copies_available = copies_available - 1
        WHERE id = ?
        SQL;

    $db->run($sql, [$bookId]);

    return $loanId;
});
```

> [!WARNING]
> Transactions don't nest. A `transaction()` inside another throws a `PDOException`.

## Schema migrations

Each schema change is a migration, a plain SQL file in `database/migrations/`, and three commands manage them.

### Creating a migration

```sh
php bin/console migrations:new create books
```

This creates an empty `database/migrations/20261012093000-create_books.sql`. The UTC time at the start sorts the files in the order they were made.

### Running migrations

```sh
php bin/console migrations:run
```

This runs the files that haven't run yet, in name order and each in its own transaction, and records them in a `migrations` table. There are no down migrations, and editing a file that has already run changes nothing, so you undo one by writing another. A migration that fails is rolled back and stops the run, which exits with 1.

On SQLite, foreign keys are off while a migration runs, which lets you [rebuild a table](https://www.sqlite.org/lang_altertable.html#otheralter) without deleting the rows that point at it. Every foreign key is checked before the migration commits.

> [!NOTE]
> MySQL commits `CREATE`, `ALTER` and `DROP` immediately, outside the transaction. A migration that fails partway can leave some of its changes behind.

### Checking what has run

`migrations:list` shows when each file ran, or that it's still pending:

```sh
php bin/console migrations:list
```

```text
20261012093000-create_books.sql  ran 2026-10-12 09:31:04 UTC
20261019112938-create_loans.sql  pending
```

### Running migrations from code

`Sapling\Database\Migrations` runs a folder of migrations on any `Db`. Use it for another database, such as one file per branch of the library, or to set up a database in a test:

```php
use Sapling\Database\Db;
use Sapling\Database\Migrations;

$db = Db::sqlite("/data/branches/{$branchId}.db");
$ran = new Migrations($db, $app->path('database/branch-migrations'))->run();
```

`run()` prints nothing and returns the names of the files it ran. A failed file makes it throw a `RuntimeException` that names the file.

## Method reference

### Db

| Method | What it does |
| --- | --- |
| `Db::sqlite($file)` | Opens a SQLite file with the pragmas above |
| `all($sql, $params = [])` | Returns every row, as a list of arrays |
| `one($sql, $params = [])` | Returns the first row, or `null` |
| `value($sql, $params = [])` | Returns the first column of the first row as a [`Value`](values.md) |
| `run($sql, $params = [])` | Runs a statement and returns how many rows it changed |
| `lastId()` | Returns the id of the last inserted row, as a string |
| `transaction($fn)` | Runs `$fn` with the `Db` in a transaction and returns its result. Rolls back if it throws |
| `$db->pdo` | The PDO connection, for anything the methods don't cover |
| `new Db($pdo)` | Wraps any PDO connection, set to throw on errors, fetch rows by name and use real prepared statements |

### Migrations

| Method | What it does |
| --- | --- |
| `$migrations->run()` | Runs the migrations that haven't run yet and returns their file names |
| `$migrations->all()` | Returns each migration's file name with the UTC time it ran, or `null` while it's pending |
| `new Migrations($db, $dir)` | The `.sql` files in `$dir`, to run on `$db` |
