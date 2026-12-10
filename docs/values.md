# Values

- [Introduction](#introduction)
- [Where values come from](#where-values-come-from)
- [Reading a value](#reading-a-value)
    - [Strings](#strings)
    - [Numbers](#numbers)
    - [Booleans](#booleans)
    - [Arrays](#arrays)
    - [Enums](#enums)
- [Nested data](#nested-data)
- [Missing and required values](#missing-and-required-values)
- [Wrapping your own data](#wrapping-your-own-data)
- [Method reference](#method-reference)

## Introduction

`Sapling\Value` wraps data from outside the app and reads it as the type you ask for. A value that's missing, or of the wrong type, gives a default instead of an error.

## Where values come from

Everything in Sapling that hands you outside data returns a `Value`:

| Method | What it holds |
| --- | --- |
| [`$request->param()`](requests.md#retrieving-input), `query()`, `data()`, `header()`, `cookie()` | A route parameter, query string value, body field, header or cookie |
| [`$console->arg()`](commands.md#input), `option()` | A command-line argument or option |
| [`$session->get()`](sessions.md#using-the-session), `getFlash()` | A session value, or one stored for the next request |
| [`$db->value()`](database.md#fetching-a-single-value) | The first column of the first row |
| [`$response->data()`](requests.md#reading-a-response), `header()` | A response's decoded body or a header |
| [`$reply->data()`](http-client.md#reading-the-reply), `header()` | A reply's decoded body or a header, from another service |
| [`value($data)`](#wrapping-your-own-data), `new Value($data)` | Anything else, such as a decoded file |

## Reading a value

Call the method for the type you need, right where you read the value. Each one takes a default of that type, or [`null`](#missing-and-required-values), and nothing throws:

```php
$id = $request->param('id')->int();
$page = $request->query('page')->int(1);
$theme = $request->cookie('theme')->string('light');
$days = $console->option('days')->int(365);
$onLoan = $db->value($sql)->int();
```

> [!WARNING]
> A `Value` isn't a string. `e($request->data('q'))` and `"Hello {$request->param('name')}"` throw an `Error`, and `$request->query('sort') === 'title'` is always false. Call `string()` first.

### Strings

`string()` returns strings as they are and casts numbers, `Stringable` objects and backed enums. Booleans, arrays and other objects give the default.

### Numbers

`int()` and `float()` read numbers, allowing spaces around them but not trailing text:

```php
new Value('12')->int();      // 12
new Value(' 12 ')->int();    // 12
new Value('12abc')->int();   // 0
new Value('1.5')->int();     // 0
new Value('1.5')->float();   // 1.5
```

Codes with leading zeros, such as an ISBN that starts with 0, need `string()`.

### Booleans

`bool()` reads `'1'`, `'true'`, `'on'` and `'yes'` as `true`, and `'0'`, `'false'`, `'off'`, `'no'` and `''` as `false`. Anything else gives the default. An unticked checkbox sends nothing, which reads as `false`:

```php
$available = $request->data('available')->bool();
```

### Arrays

`map()` reads each item of an array with a closure that's given the item as a `Value`, and returns a list of what it reads, leaving out `null`. Give the reader `null` as its default and an item that can't be read drops out, as `abc` does when `ids[]=3&ids[]=abc&ids[]=7` becomes `[3, 7]`. Anything that isn't an array gives `[]`:

```php
use Sapling\Value;

$ids = $request->data('ids')->map(fn(Value $id) => $id->int(null));
$genres = $request->query('genre')->map(fn(Value $genre) => Genre::tryFrom($genre->string()));
```

`items()` returns the items as `Value`s without reading them, for a loop that reads several keys from each, as in [Nested data](#nested-data).

`rawArray()` returns the array as it arrived, or the default for anything else. Its items aren't checked, so use it only to pass an array on whole, as when [keeping the filters](requests.md#the-query-string) in a link to the next page.

### Enums

`enum()` reads a case of a backed enum. Pass the case to fall back on, and a value that matches no case gives it:

```php
$sort = $request->query('sort')->enum(Sort::Title);
$genre = $request->query('genre')->enum(Genre::Fiction);
```

## Nested data

`get()` reads an array key or a public property as another `Value`, and more keys read deeper. The readers that hand you a `Value`, such as `data()`, `query()` and `$session->get()`, take the same path of keys:

```php
$name = $value->get('author', 'name')->string();
$isbn = $request->data('books', 0, 'isbn')->string();
```

A missing key at any level gives an empty `Value`, and no key at all gives the whole thing. Together with [`items()`](#arrays), `get()` reads a list of records:

```php
foreach ($reply->data('books')->items() as $book) {
    $isbns[] = $book->get('isbn')->string();
}
```

## Missing and required values

A default can't tell you whether a value was sent, since `string()` gives `''` for an empty field and a missing one alike. When the difference matters, pass `null` as the default:

```php
$id = $request->param('id')->int(null);
```

`$value->raw` holds the value as it arrived, and is `null` only when it's missing:

```php
$editing = $request->param('id')->raw !== null;
```

Sapling has no validation layer, and you check required fields yourself after reading them:

```php
$title = $request->data('title')->string();

if (blank($title)) {
    return Response::text('A book needs a title.', 422);
}
```

## Wrapping your own data

Wrap any loosely typed data in a `Value` with the [`value()`](helpers.md#function-reference) helper:

```php
$json = file_get_contents(__DIR__ . '/settings.json');
$settings = value(Data::fromJson($json));
$loanDays = $settings->get('loans', 'days')->int(21);
```

## Method reference

| Method | What it returns |
| --- | --- |
| `string($default = '')` | A string. Numbers, `Stringable` objects and backed enums are cast, and a boolean gives the default |
| `int($default = 0)` | A whole number. `'12'` is 12, while `'12abc'` and `'1.5'` give the default |
| `float($default = 0.0)` | A number, such as 1.5 from `'1.5'` |
| `bool($default = false)` | `true` for `'1'`, `'true'`, `'on'` and `'yes'`, and `false` for `'0'`, `'false'`, `'off'`, `'no'` and `''` |
| `enum($default)` | The case of the default's enum with this value, or the default when no case has it |
| `items()` | Each item of an array as a `Value`, under its key, or `[]` when it isn't an array |
| `map($fn)` | A list of what the closure reads from each item of an array, without `null`, or `[]` when it isn't an array |
| `get(...$keys)` | An array key or public property, as a `Value`. More keys read deeper, and no key gives the same value |
| `rawArray($default = [])` | The array as it arrived, with its items unchecked, or the default for anything else |
| `$value->raw` | The value as it arrived, or `null` when it's missing. Read-only |
| `new Value($raw)` | Wraps `$raw`, where `null` means missing. A `Value` passed in is unwrapped |
