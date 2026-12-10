# Middleware

- [Introduction](#introduction)
- [Writing middleware](#writing-middleware)
    - [Answering early](#answering-early)
    - [Passing data to the action](#passing-data-to-the-action)
- [Registering middleware](#registering-middleware)
    - [For part of the site](#for-part-of-the-site)
- [Built-in middleware](#built-in-middleware)
    - [Security headers](#security-headers)
    - [Cross-site request protection](#cross-site-request-protection)
    - [CORS](#cors)
    - [Recommended order](#recommended-order)
- [Method reference](#method-reference)

## Introduction

Middleware runs around your actions, seeing the request on the way in and the response on the way out, and it can answer without calling the action at all. A login check or a header every response needs goes here instead of in each action.

## Writing middleware

Middleware is a class whose `__invoke()` takes the request and `$next`, a closure that runs the rest of the app and returns its response. This one adds a header to every response it sees:

```php
use Closure;
use Sapling\Http\Request;
use Sapling\Http\Response;

final class NoIndex
{
    public function __invoke(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $response->withHeader('X-Robots-Tag', 'noindex');
    }
}
```

Like an action, middleware gets its constructor arguments from the [container](container.md).

### Answering early

Middleware doesn't have to call `$next`. Returning its own response stops the request there, as this login check does for a visitor who isn't signed in:

```php
use Closure;
use Sapling\Container;
use Sapling\Http\Request;
use Sapling\Http\Response;
use Sapling\Http\Session;

final class RequireLogin
{
    public function __construct(
        private Session $session,
        private Container $container,
    ) {}

    public function __invoke(Request $request, Closure $next): Response
    {
        $id = $this->session->get('member_id')->int();

        if ($id === 0) {
            return Response::redirect('/login');
        }

        $this->container->set(CurrentMember::class, new CurrentMember($id));

        return $next($request);
    }
}
```

Calling `abort()` stops the request too, and the middleware around it sees the `HttpException` as a response rather than an exception. A crash arrives the same way, as a 500.

### Passing data to the action

An action is built after its middleware has run, so middleware can put an object in the container with `set()`, as `RequireLogin` does above. `CurrentMember` is a class of your own:

```php
final readonly class CurrentMember
{
    public function __construct(public int $id) {}
}
```

An action behind `RequireLogin` gets it with `__construct(private CurrentMember $member)`.

## Registering middleware

Add middleware in `bootstrap.php` with `$app->middleware()`, which takes a class name, an object or a closure. The first one added is outermost, and an action's [`#[Middleware]`](routing.md#route-middleware) runs inside all of it:

```php
use Sapling\Http\Middleware\Cors;
use Sapling\Http\Request;
use Sapling\Http\Response;

$app->middleware(NoIndex::class);

$app->middleware(new Cors(['https://catalogue.example']));

$app->middleware(function (Request $request, Closure $next): Response {
    return $next($request)->withHeader('Cache-Control', 'no-store');
});
```

### For part of the site

A `prefix` limits middleware to a path and the paths below it. `/staff` covers `/staff/members` but not `/staffroom`:

```php
$app->middleware(RequireLogin::class, prefix: '/staff');
```

## Built-in middleware

Sapling comes with three, in `Sapling\Http\Middleware`. A new app's `bootstrap.php` already adds `SecurityHeaders` and `Csrf`, while `Cors` is only needed when other sites call your app.

| Middleware | What it does | Settings |
| --- | --- | --- |
| `SecurityHeaders` | Sets the browser security headers and a content policy | `content_policy` |
| `Csrf` | Refuses writes that a browser sent from another site | `cors_origins`, whose sites listed by name can also write |
| `Cors` | Lets sites on other domains call the app from a browser | `cors_origins`, `cors_credentials` |

### Security headers

`SecurityHeaders` sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` and a content policy. The policy only lets scripts come from files on your own site, while styles, images and fonts can also come from any HTTPS site.

> [!WARNING]
> Inline scripts are blocked, and browsers only report it in the console. The policy stops `<script>` blocks, `onclick` attributes, and libraries such as Alpine.js that evaluate strings.

To loosen the policy, set `content_policy` in `config.php`. Each directive replaces the default of the same name:

```php
'content_policy' => ['script-src' => "'self' https://unpkg.com"],
```

An action that sets one of these headers itself keeps it.

### Cross-site request protection

`Csrf` answers with a 403 when a browser sends a POST, PUT, PATCH or DELETE from another site. Browsers say where a request comes from in the `Sec-Fetch-Site` header, so your forms need no token. Scripts and servers send no such header, and their requests pass unless they carry the session cookie.

> [!NOTE]
> Only the same origin can write. A form on a subdomain is same-site but not same-origin, and needs the subdomain listed in `cors_origins`.

### CORS

`Cors` lets the sites in `cors_origins` call your app from a browser:

```php
// config.php
'cors_origins' => ['https://catalogue.example'],
'cors_credentials' => true,
```

Write each site as browsers send it, in lowercase and without a trailing slash, or use `*` for any site, which can then only read. `cors_credentials` lets the listed sites send cookies, though browsers only send the [session cookie](sessions.md#introduction) from a subdomain of your own.

### Recommended order

Used together, the built-in middleware goes first, then your own:

```php
$app->middleware(SecurityHeaders::class);                 // headers on every response, refusals included
$app->middleware(Cors::class, prefix: '/api');            // answers preflights before anything refuses them
$app->middleware(Csrf::class);                            // refuses cross-site writes before your code runs
$app->middleware(RequireLogin::class, prefix: '/staff');  // then your own
```

> [!WARNING]
> Put login checks after `Cors`. A preflight carries no cookie or token, so a login check in front of `Cors` refuses it, and the browser then blocks the real request.

## Method reference

| Method | What it does |
| --- | --- |
| `$app->middleware($middleware, $prefix = '')` | Adds middleware around every request, or every request under `$prefix`. Takes a class name, an object or a closure |
| `#[Middleware($middleware)]` | Runs middleware around one class's routes. Takes a class name or an object. Repeat it for more, first outermost |
| `SecurityHeaders::POLICY` | The default content policy |
| `new SecurityHeaders($policy = [])` | Sets the security headers and a content policy. Each directive in `$policy` replaces the default of the same name. `App::boot()` registers it with `content_policy` |
| `new Csrf($trustedOrigins = [])` | Refuses cross-site writes, except from the sites listed. `App::boot()` registers it with `cors_origins` |
| `new Cors($origins, $allowCredentials = false)` | Lets the sites listed call the app from a browser. `App::boot()` registers it with `cors_origins` and `cors_credentials` |
