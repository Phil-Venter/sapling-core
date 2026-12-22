<?php

use Sapling\Data;
use Sapling\Tests\Fixtures\Filter;

test('JSON round-trips with slashes and Unicode as they are', function () {
	$data = ['name' => 'Ann', 'tags' => ['a', 'b'], 'url' => 'https://example.com/ä'];

	expect(Data::toJson($data))->toBe('{"name":"Ann","tags":["a","b"],"url":"https://example.com/ä"}');
	expect(Data::fromJson(Data::toJson($data)))->toBe($data);
});

test('toJson() replaces bytes that aren\'t UTF-8', function () {
	expect(Data::toJson(['q' => "a\xFFb"]))->toBe("{\"q\":\"a\u{FFFD}b\"}");
});

test('broken JSON throws', function () {
	expect(fn() => Data::fromJson('{nope'))->toThrow(JsonException::class);
});

test('toForm() sends a value as its text, at any depth', function (mixed $value, string $text) {
	expect(Data::toForm(['a' => $value, 'b' => ['c' => $value]]))->toBe("a={$text}&b%5Bc%5D={$text}");
})->with([
	'a backed enum' => [Filter::Open, 'open'],
	'a float with more than 14 digits' => [1_234_567_890.123_456, '1234567890.123456'],
	'a whole float' => [2.0, '2'],
	'a Stringable' => [
		new class('b-7') implements Stringable {
			public function __construct(private string $id) {}

			public function __toString(): string
			{
				return $this->id;
			}
		},
		'b-7',
	],
]);

test('decode() picks the format by Content-Type', function (string $type, string $body, mixed $data) {
	expect(Data::decode($body, $type))->toBe($data);
})->with([
	'json' => ['application/json; charset=utf-8', '{"a":1}', ['a' => 1]],
	'case and spacing' => ['Application/JSON ; charset=utf-8', '{"a":1}', ['a' => 1]],
	'json suffix' => ['application/problem+json', '{"title":"x"}', ['title' => 'x']],
	'form' => ['application/x-www-form-urlencoded', 'a=1&b%5B%5D=2', ['a' => '1', 'b' => ['2']]],
	'empty' => ['application/json', '', null],
	'text' => ['text/plain', 'hello', 'hello'],
	'xml' => ['application/xml', '<r><a>1</a></r>', '<r><a>1</a></r>'],
	'no type' => ['', 'raw', 'raw'],
]);
