# When things go wrong

- [Introduction](#introduction)
- [Errors the visitor causes](#errors-the-visitor-causes)
- [Showing your own error page](#showing-your-own-error-page)
- [Crashes](#crashes)
    - [Debug mode](#debug-mode)
    - [Warnings and notices](#warnings-and-notices)
- [Logging](#logging)
- [Method reference](#method-reference)

## Introduction

Sapling sorts what goes wrong into two kinds. An error is an `HttpException` for something the visitor caused, such as asking for a book that isn't in the catalogue, and becomes a response with its status. A crash is anything else thrown, usually a bug, and is logged and answered with a 500.

## Errors the visitor causes

`abort()` stops the request with an error status from anywhere in the app:

```php
if ($book === null) abort(404, 'That book is not in the catalogue.');

if ($loan['member_id'] !== $memberId) abort(403);
```

Without a message, the response uses the standard phrase for the status, such as Forbidden. The router throws the same kind of error for a 404 or a 405. Either way, the error passes back out through the middleware [as a response](middleware.md#answering-early).

> [!WARNING]
> The message is shown to the visitor.

Headers go in the third argument, such as `Retry-After` for a 503:

```php
abort(503, 'The catalogue is being rebuilt.', ['Retry-After' => 600]);
```

## Showing your own error page

By default the error goes back as plain text. `onError()` sets what answers it instead, as a class, an object or a closure that takes the exception and the request:

```php
use Sapling\Http\HttpException;
use Sapling\Http\Request;
use Sapling\Http\Response;
use Sapling\Template;

$app->onError(function (HttpException $e, Request $request) use ($app): Response {
    if (str_starts_with($request->path, '/api/')) {
        return Response::json(['error' => $e->getMessage()], $e->status);
    }

    $view = $app->container->get(Template::class);
    $html = $view->render('error', ['status' => $e->status, 'message' => $e->getMessage()]);

    return Response::html($html, $e->status);
});
```

The exception's headers, such as `Allow` on a 405, are added to the handler's response.

## Crashes

Any other exception is a crash. It's logged, and your error handler answers it as an `HttpException` with status 500, whose `getPrevious()` returns the crash. When the handler itself crashes, the visitor gets a plain-text "Internal Server Error".

### Debug mode

While you're working, set `debug` to true in [`config.php`](config.md), as the skeleton does when `.env` has `APP_ENV=dev`. In debug mode, a crash skips your error handler and answers with the error and its stack trace as plain text.

### Warnings and notices

Inside a request or a command, PHP's warnings and notices throw an `ErrorException` and crash like any other bug. Reading an undefined array key crashes, for example, and a missing file makes `file_get_contents()` throw before a `=== false` check can run, so check with `is_file()` first. Deprecations don't throw.

## Logging

Sapling logs each crash or 5xx `HttpException` with PHP's `error_log()`, starting with the request and the error, followed by its stack trace:

```text
GET /books/7/ebook failed: RuntimeException: File not found: /srv/app/ebooks/7.epub in /srv/app/vendor/sapling/core/src/Http/Response.php:55
#0 /srv/app/app/Books/DownloadEbook.php(21): Sapling\Http\Response::file('/srv/app/ebooks...')
#1 /srv/app/vendor/sapling/core/src/App.php(287): App\Books\DownloadEbook->__invoke(Object(Sapling\Http\Request))
...
```

An exception passed as `$previous`, as in `abort(503, 'The catalogue is down.', previous: $e)`, follows after `Caused by` with its own trace.

By default, PHP writes to the web server's log, and a command [prints a crash](commands.md#exit-codes-and-errors) to standard error. For a file per day, set `error_log` in `bootstrap.php`:

```php
ini_set('error_log', __DIR__ . '/logs/app-' . gmdate('Y-m-d') . '.log');
```

## Method reference

| Method | What it does |
| --- | --- |
| `abort($status, $message = null, $headers = [], $previous = null)` | Throws an `HttpException`, which becomes the response |
| `$e->status`, `$e->headers` | The status, and the headers Sapling adds to the response |
| `$app->onError($handler)` | Sets what turns an `HttpException`, or a crash outside debug mode, into a response |
| `new HttpException($status, $message = null, $headers = [], $previous = null)` | An error status. Without a message, it uses the standard phrase, or Error for a status it doesn't know. Throws `InvalidArgumentException` for one outside 100-599 |
