# Testing

- [Introduction](#introduction)
- [An app for each test](#an-app-for-each-test)
- [Sending a request](#sending-a-request)
    - [Signing in](#signing-in)
    - [Checking a flash value](#checking-a-flash-value)
- [Faking other services](#faking-other-services)
- [Running a command](#running-a-command)
- [Method reference](#method-reference)

## Introduction

Your tests load `bootstrap.php`, as the web server and `bin/console` do, and send requests and commands straight through the app. The examples use [Pest](https://pestphp.com), which comes with the skeleton along with a `composer test` script.

## An app for each test

In the skeleton's `tests/Pest.php`, the `testApp()` helper empties the session, loads the app, and gives it an in-memory SQLite database with the migrations run:

```php
use Sapling\App;
use Sapling\Database\Db;
use Sapling\Database\Migrations;

pest()->beforeEach(function () {
    error_reporting(E_ALL);
});

function testApp(): App
{
    $_SESSION = [];

    $app = require __DIR__ . '/../bootstrap.php';
    $db = Db::sqlite(':memory:');
    new Migrations($db, $app->path('database/migrations'))->run();
    $app->container->set(Db::class, $db);

    return $app;
}
```

> [!NOTE]
> PHPUnit lowers `error_reporting()` while a test runs, which hides the [warnings](errors.md#warnings-and-notices) Sapling turns into crashes.

## Sending a request

`handle()` answers a `Request` and returns the response instead of sending it:

```php
use Sapling\Http\Request;

test('a new book goes back to the catalogue', function () {
    $response = testApp()->handle(new Request('POST', '/books', input: ['title' => 'Dune', 'author' => 'Frank Herbert']));

    expect($response->status)->toBe(302);
    expect($response->header('Location')->string())->toBe('/books');
});
```

`header()` and `data()` read the response as a [`Value`](values.md), and `data()` decodes a JSON body:

```php
use Sapling\Http\Request;

test('the API answers a new book with its id', function () {
    $response = testApp()->handle(new Request('POST', '/api/books', input: ['title' => 'Dune', 'author' => 'Frank Herbert']));

    expect($response->status)->toBe(201);
    expect($response->data('id')->int())->toBe(1);
});
```

`handle()` never throws. A 404, a crash or any other error comes back as the response a visitor would get.

> [!NOTE]
> Send one request per app, as the server does. A second request through the same app shares the first one's objects, so a [`set()` in middleware](container.md#registering-services) can throw.

### Signing in

To act as a signed-in member, set the session before the request:

```php
use Sapling\Http\Request;
use Sapling\Http\Session;

$app = testApp();
$app->container->get(Session::class)->set('member_id', 7);

$response = $app->handle(new Request('GET', '/account'));
```

### Checking a flash value

To check what an action flashed, read it from a new app, as the next request would. Load `bootstrap.php` directly, since `testApp()` would empty the session:

```php
use Sapling\Http\Request;
use Sapling\Http\Session;

$app = testApp();
$app->handle(new Request('POST', '/books', input: ['title' => 'Dune', 'author' => 'Frank Herbert']));

$next = require __DIR__ . '/../bootstrap.php';

expect($next->container->get(Session::class)->getFlash('notice')->string())->toBe('Book added.');
```

## Faking other services

`fake()` makes the app's [HTTP client](http-client.md) answer every request with a closure instead of curl. The closure gets each request's method, URL, body and headers, and can leave out the ones it doesn't need:

```php
use Sapling\Http\Client\ClientResponse;
use Sapling\Http\Client\HttpClient;
use Sapling\Http\Request;

$app = testApp();

$app->container->get(HttpClient::class)->fake(function (string $method, string $url): ClientResponse {
    return new ClientResponse('{"cover":"https://covers.example/dune.jpg"}', 200, ['Content-Type' => 'application/json']);
});

$response = $app->handle(new Request('GET', '/books/7'));
```

## Running a command

`runCommand()` runs a [command](commands.md) and returns its exit code. `ob_start()` catches what `line()` prints:

```php
use Sapling\Cli\Console;
use Sapling\Database\Db;

test('loans:prune deletes old loans', function () {
    $app = testApp();
    $db = $app->container->get(Db::class);
    $sql = <<<SQL
        INSERT INTO loans (book_id, member_id, returned_at)
        VALUES (?, ?, datetime('now', '-400 days'))
        SQL;

    $db->run($sql, [1, 7]);
    $db->run($sql, [2, 7]);

    ob_start();
    $code = $app->runCommand(new Console(['bin/console', 'loans:prune']));
    $output = ob_get_clean();

    expect($code)->toBe(Console::SUCCESS);
    expect($output)->toContain('Deleted 2 loans.');
});
```

## Method reference

| Method | What it does |
| --- | --- |
| `$app->handle($request)` | Returns the `Response` for a `Request`, even for an error or a crash. It never throws |
| `$app->runCommand($console)` | Runs a command and returns its exit code |
| `$client->fake($answer)` | Answers every request with the closure `$answer` instead of curl. Returns the client |
| `new Request($method, $path, ...)` | A request built by hand, with named arguments for `query`, `input`, `headers`, `cookies`, `files`, `body` and `ip` |
| `new Console($argv)` | A command's input, read from `$argv` |
| `new ClientResponse($body, $status, $headers)` | A reply built by hand, for a fake to return |
