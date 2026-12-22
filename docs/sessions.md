# Sessions

- [Introduction](#introduction)
- [Using the session](#using-the-session)
- [Flash values](#flash-values)
- [Signing in and out](#signing-in-and-out)
- [How long a session lasts](#how-long-a-session-lasts)
- [Method reference](#method-reference)

## Introduction

A session keeps values for one visitor between requests, such as which member is signed in. `Sapling\Http\Session` is PHP's session with flash values added, and with a cookie that's HttpOnly, SameSite=Lax, and Secure over HTTPS. It only starts the first time something uses it, and a request that never touches it sends no cookie.

## Using the session

Any action, middleware or command can ask for `Session` in its constructor:

```php
use Sapling\Attributes\Route;
use Sapling\Http\Session;

#[Route('GET', '/account')]
final class ShowAccount
{
    public function __construct(private Session $session) {}

    // ...
}
```

`set()` stores a value, `get()` reads it back as a [`Value`](values.md), and `forget()` removes it:

```php
$this->session->set('theme', 'dark');

$memberId = $this->session->get('member_id')->int();
$theme = $this->session->get('theme')->string('light');

$this->session->forget('theme');
```

> [!NOTE]
> PHP locks the session from the moment something uses it until the request ends, which makes one visitor's requests run one at a time. A slow request holds up the ones behind it, and a [download](requests.md#serving-large-files) behind a login check holds the lock until it ends.

## Flash values

A flash value is kept for the next request only, for a message that the action sets before redirecting:

```php
use Sapling\Attributes\Route;
use Sapling\Database\Db;
use Sapling\Http\Request;
use Sapling\Http\Response;
use Sapling\Http\Session;

#[Route('POST', '/books')]
final class StoreBook
{
    public function __construct(private Db $db, private Session $session) {}

    public function __invoke(Request $request): Response
    {
        $sql = <<<SQL
            INSERT INTO books (title, author)
            VALUES (?, ?)
            SQL;

        $this->db->run($sql, [$request->data('title')->string(), $request->data('author')->string()]);
        $this->session->setFlash('notice', 'Book added.');

        return Response::redirect('/books');
    }
}
```

The request after the redirect reads it with `getFlash()`, and the one after that no longer sees it:

```php
$notice = $this->session->getFlash('notice')->string();
```

> [!NOTE]
> "The next request" is the first one that uses the session. A background request, such as an htmx poll, can take the flash value before the page does.

## Signing in and out

Give the session a new id when a member signs in, so that an id someone learned beforehand stops working:

```php
$this->session->regenerate();
$this->session->set('member_id', $member['id']);
```

To sign out, `destroy()` clears the data and the cookie:

```php
$this->session->destroy();
```

## How long a session lasts

`session_lifetime` in `config.php` sets how many seconds a visitor can go between requests and stay signed in. A session left idle for longer starts again empty. Without the setting, php.ini decides:

```php
'session_lifetime' => 60 * 60 * 24 * 14,   // two weeks
```

> [!WARNING]
> On Debian and Ubuntu, a scheduled job deletes old sessions by php.ini's `session.gc_maxlifetime`, not by `session_lifetime`. Set it to the same value, or sessions end sooner than you expect.

## Method reference

| Method | What it does |
| --- | --- |
| `get(...$keys)` | Returns a value as a [`Value`](values.md), as in `get('member_id')->int()`. More keys read deeper |
| `set($key, $value)` | Stores a value. Throws `InvalidArgumentException` for a key that's a whole number or has a `\|` in it, which PHP can't save |
| `forget($key)` | Removes a value |
| `getFlash(...$keys)` | Returns a value the previous request stored with `setFlash()`, as a `Value`. More keys read deeper |
| `setFlash($key, $value)` | Stores a value that only the next request can read |
| `regenerate()` | Gives the session a new id and keeps its data |
| `destroy()` | Clears the data and the cookie. The next call starts a new session |
| `new Session($lifetime = 0)` | Takes `session_lifetime`, the seconds the cookie and an idle session last, and 0 leaves both to php.ini. `App::boot()` registers it |
