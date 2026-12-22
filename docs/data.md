# Converting data

- [Introduction](#introduction)
- [JSON](#json)
- [Forms and query strings](#forms-and-query-strings)
- [XML](#xml)
- [Decoding by content type](#decoding-by-content-type)
- [Method reference](#method-reference)

## Introduction

`Sapling\Data` converts arrays to and from JSON and form strings, with a pair of static methods for each format that work without an app.

## JSON

`toJson()` and `fromJson()` turn arrays into JSON and back:

```php
$json = Data::toJson(['title' => 'Dune', 'author' => 'Frank Herbert']);
$book = Data::fromJson($json);
```

`fromJson()` decodes objects as arrays, and both throw a `JsonException` when the data can't be encoded or decoded.

> [!NOTE]
> Because objects become arrays, `{}` decodes to `[]`, which encodes as a list. Use `new stdClass()` where another service needs `{}`.

## Forms and query strings

A URL-encoded form body and a query string are the same format, and one pair of methods covers both:

```php
$query = Data::toForm(['q' => 'dune', 'page' => 2]);  // q=dune&page=2
$fields = Data::fromForm('a=1&b[]=2&b[]=3');          // ['a' => '1', 'b' => ['2', '3']]
```

`toForm()` sends a backed enum as its value and a `Stringable` object as its text.

## XML

`Data` leaves XML to PHP's SimpleXML. `simplexml_load_string()` reads it into objects, and `(string)` turns an element into its text:

```php
$feed = simplexml_load_string($reply->body);

$titles = [];
foreach ($feed->channel->item as $item) {
    $titles[] = (string) $item->title;
}
```

Broken XML raises a warning, which Sapling turns into a crash in an action or a command.

## Decoding by content type

When a body could be JSON or a form, `decode()` picks the right one from its `Content-Type`. An empty body gives `null`, and any other type gives the body back as it is:

```php
$data = Data::decode($body, 'application/json; charset=utf-8');
```

`data()` on requests, responses and replies decodes the same way and returns a `Value`. For data you decode yourself, [wrap it in a `Value`](values.md#wrapping-your-own-data) to read nested keys safely.

## Method reference

| Method | What it does |
| --- | --- |
| `toJson($data)` | Returns JSON, with slashes and Unicode as they are. Throws `JsonException` when it can't |
| `fromJson($json)` | Decodes JSON, with objects as arrays. Throws `JsonException` when it's invalid |
| `toForm($data)` | Returns a URL-encoded form body, the same format as a query string |
| `fromForm($form)` | Decodes a URL-encoded form body |
| `toFields($data)` | Returns the array with backed enums as their values, and `Stringable` objects and floats as strings, as `toForm()` and a multipart body send them |
| `decode($body, $contentType)` | Decodes JSON or a form by its `Content-Type`. Any other type gives the body as it is |
