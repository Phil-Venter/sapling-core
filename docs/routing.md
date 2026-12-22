# Routing and actions

- [Introduction](#introduction)
- [Writing an action](#writing-an-action)
- [Route parameters](#route-parameters)
- [More than one route per action](#more-than-one-route-per-action)
- [Route middleware](#route-middleware)
- [Adding routes in code](#adding-routes-in-code)
- [How routes match](#how-routes-match)
- [Method reference](#method-reference)

## Introduction

An action is the class that answers a request, what other frameworks call a controller. Its `#[Route]` says which method and path it answers, and its `__invoke()` takes the `Request` and returns a `Response`.

## Writing an action

An action lives in `app/`, where the [scan](app.md#scanning-a-folder) finds it. This one shows a book from the [database](database.md), with [`abort()`](errors.md#errors-the-visitor-causes) for a missing one:

```php
namespace App\Books;

use Sapling\Attributes\Route;
use Sapling\Database\Db;
use Sapling\Http\Request;
use Sapling\Http\Response;

#[Route('GET', '/books/:id')]
final class ShowBook
{
    public function __construct(private Db $db) {}

    public function __invoke(Request $request): Response
    {
        $sql = <<<SQL
            SELECT title, author
            FROM books
            WHERE id = ?
            SQL;

        $book = $this->db->one($sql, [$request->param('id')->int()]);
        if ($book === null) abort(404, 'That book is not in the catalogue.');

        return Response::text("{$book['title']} by {$book['author']}");
    }
}
```

The [container](container.md) builds the constructor's arguments, and an action that doesn't read the request can leave the `Request` parameter out.

## Route parameters

A part of the path that starts with a colon is a parameter. It matches any one part of the URL, arrives URL-decoded, and is read with `param()`, which returns a [`Value`](values.md):

```php
#[Route('GET', '/members/:member/loans/:loan')]
```

```php
$memberId = $request->param('member')->int();
$loanId = $request->param('loan')->int();
```

A parameter name is letters, digits and underscores, and doesn't start with a digit. A name such as `:loan-id`, or one used twice in a path, throws a `LogicException`.

> [!WARNING]
> A parameter can still be `..`, or hold a backslash, which Windows reads as a folder separator. Match it against the names you allow before using it in a file path.

## More than one route per action

Routes have no optional parts. When one action should answer two paths, such as a form that both adds and edits a book, repeat `#[Route]`:

```php
#[Route('GET', '/books/form')]
#[Route('GET', '/books/form/:id')]
final class BookForm
```

The action tells them apart by `raw`, which is `null` when the parameter isn't there:

```php
$editing = $request->param('id')->raw !== null;
```

## Route middleware

Most [middleware](middleware.md) is added for every request, but `#[Middleware]` runs it around one class's routes only:

```php
#[Route('GET', '/staff/members')]
#[Middleware(RequireLogin::class)]
#[Middleware(RequireLibrarian::class)]
final class ListMembers
```

The first one is outermost, so the login check runs before the librarian check. Middleware added with `$app->middleware()` runs before both.

For middleware with its own arguments, pass an object. It's built when the class is registered rather than by the [container](container.md), so its constructor can't ask for services such as `Session`:

```php
#[Route('GET', '/reports/:month')]
#[Middleware(new CacheFor(300))]
final class ShowLoanReport
```

## Adding routes in code

For [one-file apps](app.md#one-file-apps) and tests, `$app->router->add()` adds a route with a class name, an object or a closure as its action, and an optional list of middleware:

```php
use Sapling\Http\Request;
use Sapling\Http\Response;

$app->router->add('GET', '/hello/:name', function (Request $request): Response {
    return Response::text("Hello {$request->param('name')->string()}");
});
```

## How routes match

A route matches a path one part at a time, where a part is the text between two slashes. Slashes at either end and repeated slashes don't matter, so `books/:id/` and `/books/:id` are the same route.

When more than one route fits, the most specific wins, whatever order the routes were added in. `/books/new` beats `/books/:id`, which beats `/:section/edit`. Only routes for the request's method count. Two classes on the same method and path stop the app with a `LogicException` that names both.

A HEAD request is answered by the GET route for the same path, which runs in full and sends back only its headers. A path that no route fits is a 404, and a known path with the wrong method is a 405 with an `Allow` header. Both reach your [error handler](errors.md#showing-your-own-error-page).

## Method reference

| Method | What it does |
| --- | --- |
| `#[Route($method, $path)]` | Makes the class answer that method and path. Slashes at either end don't matter |
| `#[Middleware($middleware)]` | Runs middleware around the class's routes. Takes a class name or an object. Repeat it for more, first outermost |
| `$app->router->add($method, $path, $action, $middleware = [])` | Adds a route in code |
| `$app->router->match($method, $path)` | Returns the route and its parameters. Throws a 404 or 405 `HttpException` |
| `$app->router->all()` | Returns every route with its action's class name |
