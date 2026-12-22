# Commands

- [Introduction](#introduction)
- [Writing a command](#writing-a-command)
- [Running commands](#running-commands)
- [Input](#input)
    - [Arguments](#arguments)
    - [Options and flags](#options-and-flags)
- [Output](#output)
- [Exit codes and errors](#exit-codes-and-errors)
- [Adding commands in code](#adding-commands-in-code)
- [Built-in commands](#built-in-commands)
- [Method reference](#method-reference)

## Introduction

A command is a class you run from the terminal, such as `php bin/console loans:prune`, for jobs that don't belong behind a URL. It gets its dependencies from the same container as your actions.

## Writing a command

A command is a class in `app/` with a `#[Command]` attribute, whose `__invoke()` takes a `Console` and returns an exit code:

```php
namespace App\Loans;

use Sapling\Attributes\Command;
use Sapling\Cli\Console;
use Sapling\Database\Db;

#[Command('loans:prune', 'Delete loans returned more than --days=365 ago', ['days'])]
final class PruneLoans
{
    public function __construct(private Db $db) {}

    public function __invoke(Console $console): int
    {
        $days = $console->option('days')->int(365);

        if ($days < 1) {
            $console->error('--days must be a whole number of at least 1.');

            return Console::FAILURE;
        }

        $sql = <<<SQL
            DELETE FROM loans
            WHERE returned_at < datetime('now', ?)
            SQL;

        $deleted = $this->db->run($sql, ["-{$days} days"]);
        $console->line("Deleted {$deleted} loans.");

        return Console::SUCCESS;
    }
}
```

`#[Command]` takes the command's name, a description for `commands:list`, and the names of the [options and flags](#options-and-flags) the command takes.

## Running commands

```sh
php bin/console loans:prune --days=90
```

Run without a name, `bin/console` lists every command. With `--help` after its name, a command prints its description and doesn't run.

Commands that should run regularly go in the server's crontab:

```sh
0 3 * * * php /path/to/app/bin/console loans:prune
```

> [!WARNING]
> php-fpm's `env[NAME]` variables only reach web requests. A command started from cron or a shell gets the defaults in `config.php` and an empty `app_key`, unless you set the same variables for it, which a crontab can do at the top.

## Input

`Console` reads the words after the command name in three ways. `--name=value` is an option, `--name` on its own is a flag, and any other word is an argument. Every word after `--` is an argument.

### Arguments

Arguments are read by their position after the command name, counting from 0, and `arg()` returns a [`Value`](values.md):

```php
// php bin/console members:add ann@example.com
$email = $console->arg(0)->string();        // ann@example.com
$type = $console->arg(1)->string('adult');  // adult
```

`$console->args` holds every argument as a list of strings:

```php
// php bin/console books:find The Hobbit
$title = implode(' ', $console->args); // The Hobbit
```

### Options and flags

`option()` returns a `Value`, while `flag()` says whether the flag was given:

```php
// php bin/console loans:prune --days=90 --dry-run
$days = $console->option('days')->int(365); // 90
$dryRun = $console->flag('dry-run');         // true
```

A command takes only the options and flags its `#[Command]` names, here `['days', 'dry-run']`. Any other, such as a misspelt `--dry-rnu`, prints `Unknown option: --dry-rnu` and exits with 1 before the command runs.

> [!WARNING]
> Options need `=`. For `--days 90`, `option('days')` throws a `UsageException`.

## Output

`line()` prints to standard output and `error()` to standard error:

```php
$console->line("Deleted {$deleted} loans.");
$console->error('No such member.');
```

`table()` prints rows as lined-up columns:

```php
$console->table([
    ['The Hobbit', 'due 2026-11-02'],
    ['Dune', 'due 2026-11-09'],
]);
```

## Exit codes and errors

A command returns `Console::SUCCESS` (0) or `Console::FAILURE` (1), which becomes its exit code.

For a usage mistake, throw a `Sapling\Cli\UsageException`. It prints only its message and exits with 1:

```php
if (blank($email)) {
    throw new UsageException('Usage: php bin/console members:add <email>');
}
```

Any other exception is a crash. It prints the error with its trace and exits with 1, and is also logged when `error_log` is set.

## Adding commands in code

For [one-file apps](app.md#one-file-apps), `$app->commands->add()` takes the name, a class name, an object or a closure, the description and the names of its options and flags:

```php
use Sapling\Cli\Console;

$app->commands->add('greet', function (Console $console): int {
    $console->line("Hello {$console->arg(0)->string('world')}");

    return Console::SUCCESS;
}, 'Say hello');
```

## Built-in commands

| Command | What it does |
| --- | --- |
| `commands:list` | Lists every command, grouped by the part of the name before the colon |
| `routes:list` | Lists every route and the class that answers it |
| `migrations:run` | [Runs new migrations](database.md#running-migrations) |
| `migrations:list` | [Lists every migration](database.md#checking-what-has-run) and when it ran |
| `migrations:new <name>` | [Creates an empty migration](database.md#creating-a-migration) named by the UTC time |

## Method reference

| Method | What it does |
| --- | --- |
| `#[Command($name, $description = '', $options = [])]` | Makes the class a command. `commands:list` shows the description, and `$options` names the options and flags it takes |
| `arg($index)` | Returns the argument at `$index` after the command name, counting from 0, as a `Value` |
| `option($name)` | Returns the value of `--name=value`, as a `Value` |
| `flag($name)` | Returns whether `--name` was given |
| `line($text = '')` | Prints a line to standard output |
| `error($text)` | Prints a line to standard error |
| `table($rows)` | Prints a list of rows as lined-up columns. An empty row prints a blank line |
| `Console::SUCCESS`, `Console::FAILURE` | The exit codes 0 and 1 |
| `$console->command` | The command name |
| `$console->args` | Every argument after the command name, as a list of strings |
| `$console->options`, `$console->flags` | Every option with its value, and every flag, by name |
| `$app->commands->add($name, $action, $description = '', $options = [])` | Adds a command in code |
| `$app->commands->find($name)` | Returns a command's action, description and options, or `null` |
| `$app->commands->all()` | Returns every command by name, sorted, with its action, description and options |
| `throw new UsageException($message)` | Stops the command for a usage mistake, printing only the message and exiting with 1 |
| `new Console($argv)` | A command's input, read from `$argv` |
