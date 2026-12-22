<?php

use Sapling\Http\HttpException;
use Sapling\Tests\Fixtures\Filter;
use Sapling\Tests\Fixtures\Priority;
use Sapling\Value;

test('e() escapes HTML, quotes included', function () {
	expect(e('<a href="x">O\'Reilly & Co</a>'))->toBe('&lt;a href=&quot;x&quot;&gt;O&#039;Reilly &amp; Co&lt;/a&gt;');
});

test('e() prints a backed enum as its value', function () {
	expect(e(Priority::High))->toBe('1');
});

test('e() refuses a Value', function () {
	expect(fn() => e(new Value('<b>')))->toThrow(Error::class);
});

test('abort() throws an HttpException with its status and headers', function () {
	$abort = fn() => abort(404, 'gone', ['X-Why' => 'deleted']);

	expect($abort)->toThrow(function (HttpException $e) {
		expect($e->status)->toBe(404);
		expect($e->headers)->toBe(['X-Why' => 'deleted']);
	});
});

test('abort() without a message uses the standard phrase', function (int $status, string $phrase) {
	expect(fn() => abort($status))->toThrow(function (HttpException $e) use ($phrase) {
		expect($e->getMessage())->toBe($phrase);
	});
})->with([
	'a known status' => [404, 'Not Found'],
	'an unknown status' => [599, 'Error'],
]);

test('attrs() writes an escaped attribute, or nothing for an empty value', function (
	string $key,
	mixed $value,
	string $expected,
) {
	expect(attrs([$key => $value]))->toBe($expected);
})->with([
	'a value to escape' => ['title', '"><script>', 'title="&quot;&gt;&lt;script&gt;"'],
	'a list, without its empty items' => ['class', ['col', '0', '', null], 'class="col 0"'],
	'a backed enum in a list' => ['class', ['col', Filter::Open], 'class="col open"'],
	'a list of only empty items' => ['class', ['', null], ''],
	'0' => ['tabindex', 0, 'tabindex="0"'],
	'true, as a bare attribute' => ['required', true, 'required'],
	'false' => ['hidden', false, ''],
	'null' => ['id', null, ''],
	'an empty string' => ['id', '', ''],
]);

test('attrs() joins the attributes, leaving out empty ones', function () {
	expect(attrs(['class' => 'note', 'hidden' => false, 'data-id' => 7, 'open' => true]))
		->toBe('class="note" data-id="7" open');
});

test('attrs() refuses a name that would write a second attribute', function (string $name) {
	expect(fn() => attrs([$name => 'x']))->toThrow(InvalidArgumentException::class, "isn't an attribute name");
})->with([
	'a space' => 'title onclick',
	'an equals sign' => 'title=',
	'a slash' => 'title/onclick',
	'a line break' => "title\n",
	'empty' => '',
]);

test('blank() tells empty values from falsy ones', function (mixed $value, bool $blank) {
	expect(blank($value))->toBe($blank);
})->with([
	'null' => [null, true],
	'whitespace' => [" \n", true],
	'empty array' => [[], true],
	'empty Countable' => [new ArrayObject(), true],
	'a Stringable that prints whitespace' => [
		new class implements Stringable {
			public function __toString(): string
			{
				return ' ';
			}
		},
		true,
	],
	'"0"' => ['0', false],
	'0' => [0, false],
	'false' => [false, false],
	'an object' => [new stdClass(), false],
]);

test('blank() refuses a Value', function () {
	expect(fn() => blank(new Value('')))->toThrow(LogicException::class, 'was given a Value');
});
