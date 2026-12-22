<?php

use Sapling\Http\HttpException;
use Sapling\Http\Request;

test('the ip comes from X-Forwarded-For only behind a trusted proxy', function (array $trusted, string $expected) {
	$query = http_build_query(['trusted' => $trusted]);
	$headers = ['X-Forwarded-For' => '198.51.100.7, 203.0.113.9, 10.0.0.1'];

	expect(httpRequest('GET', "/request.php?{$query}", $headers)['body'])->toBe("GET from {$expected}");
})->with([
	'no trusted proxies' => [[], '127.0.0.1'],
	'an untrusted proxy' => [['10.0.0.9'], '127.0.0.1'],
	'trusted proxies, closest first' => [['127.0.0.1', '10.0.0.1'], '203.0.113.9'],
	'any proxy, trusting only the one that connected' => [['*'], '10.0.0.1'],
	'any proxy, and the listed ones' => [['*', '10.0.0.1'], '203.0.113.9'],
]);

test('the readers take a path of keys, as Value::get() does', function () {
	$request = new Request(
		'GET',
		'/notes',
		query: ['filter' => ['status' => 'open']],
		input: ['address' => ['city' => 'Cape Town']],
		cookies: ['prefs' => ['theme' => 'dark']],
	);
	$request->params = ['id' => '7'];

	expect($request->query('filter', 'status')->string())->toBe('open');
	expect($request->data('address', 'city')->string())->toBe('Cape Town');
	expect($request->cookie('prefs', 'theme')->string())->toBe('dark');
	expect($request->param()->rawArray())->toBe(['id' => '7']);
	expect($request->query()->rawArray())->toBe(['filter' => ['status' => 'open']]);
});

test('POST _method can switch only to PUT, PATCH or DELETE', function (string $body, string $expected) {
	$headers = ['Content-Type' => 'application/x-www-form-urlencoded'];

	expect(httpRequest('POST', '/request.php', $headers, $body)['body'])->toBe("{$expected} from 127.0.0.1");
})->with([
	['_method=delete', 'DELETE'],
	['_method=PUT', 'PUT'],
	['_method=patch', 'PATCH'],
	['_method=GET', 'POST'],
	['_method=OPTIONS', 'POST'],
	'an array' => ['_method[]=DELETE', 'POST'],
]);

test('a link with _method in its query string stays a GET', function () {
	expect(httpRequest('GET', '/request.php?_method=DELETE')['body'])->toBe('GET from 127.0.0.1');
});

test('a JSON request through php -S reaches the action intact', function () {
	$body = '{"name":"Ann"}';
	$response = httpRequest(
		'PUT',
		'//echo//7/?q=search',
		[
			'Content-Type' => 'application/json; charset=utf-8',
			'X-Test' => 'header value',
			'Cookie' => 'c=cookie value',
		],
		$body,
	);

	expect(json_decode($response['body'], true))->toMatchArray([
		'method' => 'PUT',
		'path' => '/echo/7',
		'id' => '7',
		'name' => 'Ann',
		'q' => 'search',
		'header' => 'header value',
		'cookie' => 'cookie value',
		'body' => $body,
		'ip' => '127.0.0.1',
		'content_type' => 'application/json; charset=utf-8',
		'content_length' => '14',
	]);
});

test('a multipart PUT through php -S brings its fields and files', function () {
	$body = implode("\r\n", [
		'--x',
		'Content-Disposition: form-data; name="name"',
		'',
		'Ann',
		'--x',
		'Content-Disposition: form-data; name="upload"; filename="a.txt"',
		'Content-Type: text/plain',
		'',
		'hello',
		'--x--',
		'',
	]);

	$response = httpRequest('PUT', '/echo/7', ['Content-Type' => 'multipart/form-data; boundary=x'], $body);

	expect(json_decode($response['body'], true))->toMatchArray([
		'method' => 'PUT',
		'name' => 'Ann',
		'upload' => 'a.txt',
	]);
});

test('data() reads JSON, plain text and posted form fields', function () {
	$json = new Request('PUT', '/x', headers: ['Content-Type' => 'application/json'], body: '[1,2]');
	$text = new Request('PUT', '/x', headers: ['Content-Type' => 'text/plain'], body: 'hello');
	$posted = new Request('POST', '/x', input: ['a' => '1'], headers: ['Content-Type' => 'multipart/form-data']);

	expect($json->data()->rawArray())->toBe([1, 2]);
	expect($text->data()->string())->toBe('hello');
	expect($posted->data()->rawArray())->toBe(['a' => '1']);
});

test('a broken body is a 400 when an action reads a field', function (string $type, string $body) {
	$response = httpRequest('PUT', '/echo/1', ['Content-Type' => $type], $body);

	expect([$response['status'], $response['body']])->toBe([400, 'The request body is invalid']);
})->with([
	'broken JSON' => ['application/json', '{not json'],
	'a form with more fields than max_input_vars' => [
		'application/x-www-form-urlencoded',
		str_repeat('tags[]=1&', (int) ini_get('max_input_vars')) . 'name=Ann',
	],
]);

test('a broken body throws only once a field is read', function () {
	$request = new Request('PUT', '/echo/1', headers: ['Content-Type' => 'application/json'], body: '{not json');

	expect($request->header('content-type')->string())->toBe('application/json');
	expect(fn() => $request->data('name'))->toThrow(HttpException::class, 'The request body is invalid');
});
