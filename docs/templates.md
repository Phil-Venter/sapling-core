# Templates

- [Introduction](#introduction)
- [Rendering a template](#rendering-a-template)
- [Printing values](#printing-values)
    - [Plain text](#plain-text)
- [Partials](#partials)
- [Components](#components)
    - [Named slots](#named-slots)
- [Layouts](#layouts)
- [Sharing data with every template](#sharing-data-with-every-template)
- [Method reference](#method-reference)

## Introduction

Sapling's templates are plain PHP files in `views/`, rendered by `Sapling\Template`, which adds partials, components and layouts. Inside a template, `$this` is the `Template`.

## Rendering a template

An action asks for `Template` in its constructor, renders a template with the variables it needs, and returns the HTML:

```php
use Sapling\Attributes\Route;
use Sapling\Database\Db;
use Sapling\Http\Response;
use Sapling\Template;

#[Route('GET', '/books')]
final class ListBooks
{
    public function __construct(private Db $db, private Template $view) {}

    public function __invoke(): Response
    {
        $sql = <<<SQL
            SELECT id, title, author
            FROM books
            ORDER BY title
            SQL;

        $books = $this->db->all($sql);
        $html = $this->view->render('books', ['books' => $books]);

        return Response::html($html);
    }
}
```

`render('books')` runs `views/books.tmpl.php` with each array key as a variable, and `render('books/show')` looks in a subfolder. A missing template throws a `RuntimeException`. To use another suffix, such as plain `.php`, [register `Template` yourself](container.md#replacing-saplings-services) with `new Template(__DIR__ . '/views', suffix: 'php')`.

## Printing values

Print values with `<?= ?>` and escape every one with `e()`:

```php
<?php foreach ($books as $book): ?>
    <p><?= e($book['title']) ?> by <?= e($book['author']) ?></p>
<?php endforeach ?>
```

For attributes, `attrs()` builds the escaped list from an array. `true` gives a bare attribute, `null`, `false` and empty values leave the attribute out, and an array is joined with spaces:

```php
<li <?= attrs(['class' => ['book', 'overdue'], 'data-id' => $book['id'], 'hidden' => true, 'title' => null]) ?>>

// <li class="book overdue" data-id="7" hidden>
```

> [!WARNING]
> Nothing is escaped automatically. A value printed without `e()` or `attrs()` can put a visitor's HTML, and their scripts, on your page.

To review the prints that use neither, list them:

```sh
grep -rnoE '<\?= *[^ ]+' views | grep -vF -e '<?= e(' -e '<?= attrs(' -e '<?= $this->'
```

### Plain text

A template can render plain text, for a command's output or the text part of an email. Leave out `e()` there, or `O'Brien` prints as `O&#039;Brien`.

PHP drops the newline straight after a closing `?>`, which runs two lines of plain text together. A line that prints a value needs its newline inside the tag:

```php
<?php foreach ($books as $book): ?>
<?= $book['title'], "\n" ?>
<?php endforeach ?>
Total: <?= count($books), "\n" ?>
```

## Partials

Pieces that several pages share, such as a navigation bar, go in their own file, named with a leading `_` by convention. Inside a template, print one with `render()`:

```php
<?= $this->render('_nav', ['active' => 'books']) ?>
```

A partial sees the variables you pass it and the [shared](#sharing-data-with-every-template) ones, but not the page's.

## Components

A component is a partial that wraps content, such as a card or a dialog. Everything printed between `component()` and `end()` becomes the component's default slot:

```php
<?php $this->component('_card', ['title' => 'New arrivals']) ?>
    <p>Anything here is the slot.</p>
<?php $this->end() ?>
```

The component template prints the default slot with `yield()`, which is HTML the page has already escaped:

```php
<article class="card">
    <h2><?= e($title) ?></h2>
    <?= $this->yield() ?>
</article>
```

An unclosed component, or an `end()` with nothing open, throws a `LogicException`.

### Named slots

`slot()` with only a name captures everything printed until its `end()`, and the component prints it with `yield()` and the name:

```php
<?php $this->component('_card', ['title' => 'New arrivals']) ?>
    <p>The body.</p>

    <?php $this->slot('footer') ?>
        <a href="/books">The whole catalogue</a>
    <?php $this->end() ?>
<?php $this->end() ?>
```

```php
<footer><?= $this->yield('footer') ?></footer>
```

`slot()` with a value sets the slot to that value, unescaped, and the component escapes it with `e()` when it prints it. `yield()` takes a default for a slot that wasn't set:

```php
<?php $this->slot('scripts', ['/books.js']) ?>
```

```php
<?php foreach ($this->yield('scripts', []) as $src): ?>
    <script src="<?= e($src) ?>"></script>
<?php endforeach ?>
```

## Layouts

A layout is a component that wraps the whole page, and a page opens it on its first line and closes it on its last:

```php
<?php $this->component('layout') ?>
<?php $this->slot('title', 'Books') ?>

<?php foreach ($books as $book): ?>
    <p><?= e($book['title']) ?></p>
<?php endforeach ?>

<?php $this->end() ?>
```

```php
<!doctype html>
<title><?= e($this->yield('title', 'Library')) ?></title>
<main><?= $this->yield() ?></main>
```

A staff layout can wrap itself in the main one the same way, and passes on the slots the outer layout needs, as in `slot('title', $this->yield('title'))`.

## Sharing data with every template

`share()` makes a value available to every template rendered after it. Share it in `bootstrap.php` to reach the whole app:

```php
$view = $app->container->get(Template::class);
$view->share('libraryName', 'Riverside Library');
```

Share helpers as closures, which only run when a template calls them, so a page that never shows a flash message never starts the session:

```php
use Sapling\Http\Session;

$view->share('flash', function (string $key) use ($app): string {
    $session = $app->container->get(Session::class);

    return $session->getFlash($key)->string();
});
```

```php
<?php $notice = $flash('notice') ?>

<?php if ($notice !== ''): ?>
    <p class="notice"><?= e($notice) ?></p>
<?php endif ?>
```

A variable passed to `render()` wins over a shared one of the same name.

## Method reference

| Method | What it does |
| --- | --- |
| `render($template, $data = [])` | Renders `views/{$template}.tmpl.php` with `$data` as its variables. Inside a template, it renders a partial |
| `component($template, $data = [])` and `end()` | Print a partial, such as a layout, with everything printed between them as its default slot |
| `slot($name)` and `end()` | Capture everything printed between them as a named slot |
| `slot($name, $content)` | Sets a named slot of the component it's in |
| `yield()` | Inside a component, returns its default slot |
| `yield($name, $default = null)` | Inside a component, returns a named slot, or `$default` when it wasn't set or captured only whitespace |
| `share($key, $value)` | Makes a value available to every template rendered after this |
| `new Template($dir, $suffix = 'tmpl.php')` | Finds templates in `$dir` ending in `.{$suffix}`. `App` registers one for `views/` |
