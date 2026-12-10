# Talking to other services

- [Introduction](#introduction)
- [Making requests](#making-requests)
    - [Sending data](#sending-data)
    - [Headers](#headers)
    - [Uploading files](#uploading-files)
- [Reading the reply](#reading-the-reply)
    - [Errors](#errors)
- [Retrying and caching](#retrying-and-caching)
- [Timeouts, redirects and TLS](#timeouts-redirects-and-tls)
- [Method reference](#method-reference)
    - [HttpClient](#httpclient)
    - [ClientResponse](#clientresponse)

## Introduction

`Sapling\Client\HttpClient` calls other services through curl. Each reply is a `Sapling\Client\ClientResponse`.

## Making requests

Ask for `HttpClient` in a constructor. `send()` takes the method and URL, sends the request and returns the reply:

```php
$status = $this->http->send('GET', 'https://api.example.com/status');
```

### Sending data

`json()` and `form()` encode the data and set its `Content-Type`:

```php
$user = $this->http->json('POST', 'https://api.example.com/users', ['name' => 'Ann']);
$login = $this->http->form('POST', 'https://api.example.com/login', ['user' => 'ann', 'password' => $password]);
```

`json()` without data sends no body and no `Content-Type`, while `[]` sends `[]` and `new stdClass()` sends `{}`. For plain text, XML or another format, pass the body and its `Content-Type` to `send()`:

```php
$note = $this->http->send('PUT', 'https://api.example.com/notes/7/body', 'Buy milk', ['Content-Type' => 'text/plain; charset=utf-8']);
```

### Headers

Headers are the last argument of `send()`, `json()` and `form()`, and one you pass replaces the default of the same name, whatever its case:

```php
$me = $this->http->send('GET', 'https://api.example.com/me', headers: ['Authorization' => "Bearer {$token}"]);

$updated = $this->http->json('PATCH', 'https://api.example.com/users/7', $changes, ['Content-Type' => 'application/merge-patch+json']);
```

A backed enum is sent as its value. A header whose name or value has a line break or a NUL byte in it throws an `InvalidArgumentException`, and so does a method that isn't one uppercase word, such as `get`.

### Uploading files

An array body is sent as multipart form data, with files as `CURLFile`:

```php
$body = [
    'title' => 'Report',
    'file' => new CURLFile($path, 'application/pdf'),
];

$reply = $this->http->send('POST', 'https://api.example.com/uploads', $body);
```

## Reading the reply

A reply has its `status`, `headers` and `body`. `data()` decodes the body by its `Content-Type` and returns a [`Value`](values.md), and more keys read deeper:

```php
$name = $reply->data('profile', 'name')->string(); // 'bob' from {"profile": {"name": "bob"}}
```

A cut-off reply or other JSON body that doesn't decode makes `data()` throw a `JsonException`, which is a crash. An XML body stays a string, which you can [read with SimpleXML](data.md#xml).

A reply's header names are lowercase, and a header the service sent more than once is a list, read with `rawArray()`. The name you pass to `header()` is case-insensitive:

```php
$retryAfter = $reply->header('Retry-After')->int(60);
```

### Errors

A 404 or a 500 from the other service is still a normal reply. So is a connection that fails or times out, with status 0 and the error as its body. Check the status before using the data:

```php
if ($reply->status !== 200) {
    error_log("Weather API answered {$reply->status}");

    return Response::text('The forecast is unavailable.', 503);
}
```

> [!WARNING]
> On PHP 8.5 and newer, calling `send()`, `json()` or `form()` without using the reply is a warning, which Sapling turns into a crash before the request goes out. Cast a call whose reply you don't need to `(void)`, as in `(void) $this->http->json('POST', $hook, $event);`.

## Retrying and caching

`HttpClient` sends each request once and keeps no replies. Retry only requests that change nothing, such as a GET. This function tries one up to 3 times, waiting 1 second and then 2, while the connection fails or the service answers 429, 502, 503 or 504:

```php
use Sapling\Client\ClientResponse;
use Sapling\Client\HttpClient;

function fetch(HttpClient $http, string $url, int $tries = 3): ClientResponse
{
    $delay = 1;

    for ($try = 1; $try < $tries; $try++) {
        $reply = $http->send('GET', $url);

        if (!in_array($reply->status, [0, 429, 502, 503, 504], true)) {
            return $reply;
        }

        sleep($delay);
        $delay *= 2;
    }

    return $http->send('GET', $url);
}
```

The last try returns its reply, whatever its status. The waits hold up a visitor, which makes it a better fit for commands than for actions.

To cache a reply, store its body with its `Content-Type`. A reply rebuilt from both with `new ClientResponse()` decodes with `data()` as the original did.

## Timeouts, redirects and TLS

A request gives up after 30 seconds. When a visitor waits on it, register a client with a shorter timeout in `bootstrap.php`:

```php
use Sapling\Client\HttpClient;

$app->container->set(HttpClient::class, fn(): HttpClient => new HttpClient(timeout: 5));
```

A redirect comes back as the reply, as an error status does. To follow one, send a new request to its `Location` header, which can also be a path on the same host. Only `http` and `https` URLs are allowed, TLS certificates are always checked, and compressed replies are unpacked.

> [!WARNING]
> A webhook or preview URL from a visitor can still reach services on your own network, such as `localhost` or a cloud server's metadata at `169.254.169.254`. Check its host before sending it, and again for each redirect you follow.

## Method reference

### HttpClient

| Method | What it does |
| --- | --- |
| `send($method, $url, $body = '', $headers = [])` | Sends a request and returns the reply as a `ClientResponse`. A string body goes as it is, and an array as multipart form data. A failed connection comes back as status 0, with the error as its body. Throws `InvalidArgumentException` for a method that isn't one uppercase word, or a header with a line break or NUL in it |
| `json($method, $url, $data = null, $headers = [])` | Sends `$data` as JSON, or no body without data. Throws `JsonException` when `$data` can't be encoded |
| `form($method, $url, $data, $headers = [])` | Sends `$data` as a URL-encoded form |
| `fake($answer)` | Answers every request with the closure `$answer` instead of curl, for [tests](testing.md#faking-other-services). Returns the client |
| `new HttpClient($timeout = 30)` | A client whose requests give up after `$timeout` seconds |

### ClientResponse

| Method | What it does |
| --- | --- |
| `$reply->header($name)` | Returns a header as a `Value`. The name is case-insensitive, and a header sent more than once is a list, read with `rawArray()` |
| `$reply->data(...$keys)` | Returns a field from the reply's body, decoded as JSON or a form, as a [`Value`](values.md). No key gives the whole body. Throws `JsonException` when a JSON body is invalid |
| `$reply->status`, `$reply->headers`, `$reply->body` | The reply. Header names are lowercase |
| `new ClientResponse($body, $status, $headers)` | A reply built by hand, for tests or from a cache |
