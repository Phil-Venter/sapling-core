# Helpers

- [Introduction](#introduction)
- [Escaping HTML](#escaping-html)
- [Stopping with an error](#stopping-with-an-error)
- [Checking for empty values](#checking-for-empty-values)
- [Dumping values](#dumping-values)
- [Replacing a helper](#replacing-a-helper)
- [Function reference](#function-reference)

## Introduction

Sapling has a few global functions for escaping a value, stopping with an error and other common jobs, and they work without an app.

## Escaping HTML

`e()` escapes a value for HTML, and `attrs()` builds escaped attributes, as [Printing values](templates.md#printing-values) shows. Read a [`Value`](values.md#reading-a-value) as a type first, as in `e($request->query('q')->string())`.

## Stopping with an error

`abort()` stops the request with an [error status](errors.md#errors-the-visitor-causes):

```php
if ($note === null) abort(404, 'That note does not exist.');
```

## Checking for empty values

`blank()` answers whether a value is empty, meaning `null`, a string of only whitespace, or an empty array or `Countable`. Unlike `empty()`, it treats `'0'`, `0` and `false` as real values:

```php
blank('  ');     // true
blank([]);       // true
blank('0');      // false
blank(0);        // false
blank(false);    // false
```

As with `e()`, read a [`Value`](values.md#reading-a-value) as a type first:

```php
$email = $console->arg(0)->string();

if (blank($email)) {
    throw new UsageException('Usage: php bin/console users:add <email>');
}
```

## Dumping values

`dd()` dumps its values and stops:

```php
dd($request, $note);
```

## Replacing a helper

Each helper is skipped when a function with its name already exists, which lets an app replace one by defining its own before `vendor/autoload.php` loads. Sapling's classes never call the helpers, though `attrs()` calls `e()` and `blank()`, and uses your versions of them.

## Function reference

| Function | What it does |
| --- | --- |
| `abort($status, $message = null, $headers = [], $previous = null)` | Throws an `HttpException`, which becomes the response |
| `attrs($attrs)` | Returns escaped HTML attributes. `true` gives a bare attribute, `null`, `false` or an empty value leaves one out, and an array value is joined with spaces. Throws on a name with a space, a slash or an equals sign in it |
| `blank($value)` | Returns whether the value is `null`, a blank string or an empty array or Countable. `'0'`, `0` and `false` aren't blank. Throws on a `Value` |
| `dd($value, ...$more)` | Dumps the values and stops |
| `e($value)` | Escapes a value for HTML. A backed enum prints its value. Throws on a `Value` |
| `value($raw)` | Returns `new Value($raw)`, for [wrapping your own data](values.md#wrapping-your-own-data) |
