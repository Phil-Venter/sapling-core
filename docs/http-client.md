# Talking to other services

- [Introduction](#introduction)
- [Making requests](#making-requests)
    - [Sending data](#sending-data)
    - [Headers](#headers)
    - [Uploading files](#uploading-files)
- [Reading the reply](#reading-the-reply)
    - [Errors](#errors)
- [Retrying requests](#retrying-requests)
- [Timeouts, redirects and TLS](#timeouts-redirects-and-tls)
- [Method reference](#method-reference)
    - [HttpClient](#httpclient)
    - [ClientResponse](#clientresponse)

## Introduction

`Sapling\Http\Client\HttpClient` calls other services through curl. Each reply is a `Sapling\Http\Client\ClientResponse`.

## Making requests

Ask for `HttpClient` in a constructor. `send()` takes the method and URL, sends the request and returns the reply:

```php
$reply = $this->http->send('GET', "https://catalogue.example/isbn/{$isbn}");
```

### Sending data

`json()` and `form()` encode the data and set its `Content-Type`:

```php
$hold = $this->http->json('POST', 'https://catalogue.example/holds', ['isbn' => $isbn, 'branch' => 'riverside']);
$login = $this->http->form('POST', 'https://catalogue.example/login', ['user' => 'riverside', 'password' => $password]);
```

For plain text, XML or another format, pass the body and its `Content-Type` to `send()`:

```php
$reply = $this->http->send('PUT', "https://catalogue.example/books/{$isbn}/summary", $summary, ['Content-Type' => 'text/plain; charset=utf-8']);
```

### Headers

Headers are the last argument of `send()`, `json()` and `form()`, and one you pass replaces the default of the same name:

```php
$reply = $this->http->send('GET', 'https://catalogue.example/me', headers: ['Authorization' => "Bearer {$token}"]);
```

A header with a line break or a NUL byte in it throws an `InvalidArgumentException`.

### Uploading files

An array body is sent as multipart form data, with files as `CURLFile` and backed enums as their values:

```php
$body = [
    'isbn' => $isbn,
    'cover' => new CURLFile($path, 'image/jpeg'),
];

$reply = $this->http->send('POST', 'https://catalogue.example/covers', $body);
```

## Reading the reply

A reply has its `status`, `headers` and `body`. `data()` decodes the body by its `Content-Type` and returns a [`Value`](values.md), and more keys read deeper:

```php
$name = $reply->data('author', 'name')->string(); // 'Ursula K. Le Guin' from {"author": {"name": "Ursula K. Le Guin"}}
```

A JSON body that doesn't decode makes `data()` throw a `JsonException`, which is a crash. An XML body stays a string, which you can [read with SimpleXML](data.md#xml).

`header()` reads a header by any case, and a header the service sent more than once is a list, read with `rawArray()`:

```php
$retryAfter = $reply->header('Retry-After')->int(60);
```

### Errors

A 404 or a 500 from the other service is still a normal reply. So is a connection that fails or times out, with status 0 and the error as its body. Check the status before using the data:

```php
if ($reply->status !== 200) {
    error_log("Covers API answered {$reply->status}");

    return Response::text('Covers are unavailable.', 503);
}
```

> [!WARNING]
> On PHP 8.5 and newer, calling `send()`, `json()` or `form()` without using the reply is a warning, which Sapling turns into a crash before the request goes out. Cast a call whose reply you don't need to `(void)`, as in `(void) $this->http->json('POST', $hook, $event);`.

## Retrying requests

`HttpClient` sends each request once. Retry only requests that change nothing, such as a GET. This function tries one up to 3 times, waiting 1 second and then 2, while the connection fails or the service answers 429, 502, 503 or 504:

```php
use Sapling\Http\Client\ClientResponse;
use Sapling\Http\Client\HttpClient;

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

The waits hold up a visitor, which makes it a better fit for commands than for actions.

## Timeouts, redirects and TLS

A request gives up after 30 seconds. When a visitor waits on it, register a client with a shorter timeout in `bootstrap.php`:

```php
use Sapling\Http\Client\HttpClient;

$app->container->set(HttpClient::class, fn(): HttpClient => new HttpClient(timeout: 5));
```

A redirect comes back as the reply, and you follow one by sending a new request to its `Location` header. Only `http` and `https` URLs are allowed, and TLS certificates are always checked.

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
