<?php

use Sapling\Data;
use Sapling\Http\Client\ClientResponse;
use Sapling\Http\Client\HttpClient;
use Sapling\Tests\Fixtures\Filter;

function serverUrl(string $path): string
{
	return 'http://' . httpServer() . $path;
}

/**
 * The body and headers a call on a faked client sends.
 *
 * @param Closure(HttpClient): ClientResponse $call
 * @return array{string|array<string, mixed>, array<string, string>}
 */
function sentBy(Closure $call): array
{
	$sent = [];
	$client = new HttpClient()->fake(function (string $method, string $url, string|array $body, array $headers) use (
		&$sent,
	) {
		$sent = [$body, $headers];

		return new ClientResponse('', 200, []);
	});
	$call($client);

	return $sent;
}

beforeEach(fn() => $this->client = new HttpClient());

test('a fake answers every request instead of curl', function () {
	$sent = [];
	$client = new HttpClient()->fake(function (string $method, string $url) use (&$sent): ClientResponse {
		$sent[] = "{$method} {$url}";

		return new ClientResponse('{"paid":true}', 200, ['Content-Type' => 'application/json']);
	});

	$reply = $client->json('POST', 'https://pay.example/charge', ['amount' => 500]);

	expect($reply->data('paid')->bool())->toBeTrue();
	expect($sent)->toBe(['POST https://pay.example/charge']);
});

test('json() and form() encode the body and set its Content-Type', function (
	Closure $call,
	string $body,
	string $type,
) {
	[$sent, $headers] = sentBy($call);

	expect($sent)->toBe($body);
	expect($headers['content-type'])->toBe($type);
})->with([
	'json' => [fn(HttpClient $http) => $http->json('PUT', '/', [
		'name' => 'Ann',
	]), '{"name":"Ann"}', 'application/json'],
	'form' => [
		fn(HttpClient $http) => $http->form('PUT', '/', ['name' => 'Ann']),
		'name=Ann',
		'application/x-www-form-urlencoded',
	],
]);

test('json() without data sends no body', function () {
	expect(sentBy(fn(HttpClient $http) => $http->json('PUT', '/')))->toBe(['', []]);
});

test('json() keeps an empty array and an empty object apart', function () {
	[$array] = sentBy(fn(HttpClient $http) => $http->json('PUT', '/', []));
	[$object] = sentBy(fn(HttpClient $http) => $http->json('PUT', '/', new stdClass()));

	expect($array)->toBe('[]');
	expect($object)->toBe('{}');
});

test('a Content-Type you pass replaces the default, whatever its case', function () {
	$headers = ['Content-Type' => 'application/merge-patch+json'];
	[, $sent] = sentBy(fn(HttpClient $http) => $http->json('PUT', '/', ['name' => 'Ann'], $headers));

	expect($sent)->toBe(['content-type' => 'application/merge-patch+json']);
});

test('a header can be an int or a backed enum', function () {
	$headers = ['X-Page' => 2, 'X-Filter' => Filter::Open];
	[, $sent] = sentBy(fn(HttpClient $http) => $http->send('GET', '/', headers: $headers));

	expect($sent)->toBe(['x-page' => '2', 'x-filter' => 'open']);
});

test('a multipart body sends a backed enum as its value and a file as it is', function () {
	$file = new CURLFile(__FILE__);
	[$sent] = sentBy(fn(HttpClient $http) => $http->send('POST', '/', ['status' => Filter::Open, 'cover' => $file]));

	expect($sent)->toBe(['status' => 'open', 'cover' => $file]);
});

test('a header with a line break or NUL in it is refused', function (array $headers) {
	expect(fn() => $this->client->send('GET', '/', headers: $headers))->toThrow(InvalidArgumentException::class);
})->with([
	'in the value' => [['X-Id' => "1\r\nX-Injected: yes"]],
	'in the name' => [["X-Id\nX-Injected" => 'yes']],
	'NUL' => [['X-Id' => "1\0"]],
]);

test('a method that is not one uppercase word is refused', function (string $method) {
	expect(fn() => $this->client->send($method, '/'))
		->toThrow(InvalidArgumentException::class, "{$method} isn't a method");
})->with([
	'a line break' => ["GET\r\nX-Injected: yes"],
	'lowercase' => ['get'],
]);

test('send() passes a string body and its Content-Type as they are', function () {
	$headers = ['X-Test' => 'header value', 'Content-Type' => 'application/json'];
	$json = Data::toJson(['name' => 'Ann']);
	$echo = $this->client->send('PUT', serverUrl('/echo/7?q=search'), $json, $headers)->data()->rawArray();

	expect($echo)->toMatchArray([
		'method' => 'PUT',
		'id' => '7',
		'name' => 'Ann',
		'q' => 'search',
		'header' => 'header value',
		'content_type' => 'application/json',
	]);
});

test('a redirect comes back as the reply', function () {
	$reply = $this->client->send('GET', serverUrl('/old-address'));

	expect($reply->status)->toBe(301);
	expect($reply->headers['location'])->toBe('/notes');
});

test('HEAD returns the headers with an empty body', function () {
	$response = $this->client->send('HEAD', serverUrl('/notes'));

	expect([$response->status, $response->body])->toBe([200, '']);
	expect($response->headers['content-type'])->toBe('text/plain; charset=utf-8');
});

test('repeated headers come back as a list', function () {
	expect($this->client->send('GET', serverUrl('/cookies'))->headers['set-cookie'])->toBe([
		'a=1; Path=/',
		'b=2; Path=/',
	]);
});

test('an error status or a failed connection is still a reply', function () {
	$missing = $this->client->send('GET', serverUrl('/nowhere'));
	$down = new HttpClient(timeout: 2)->send('GET', 'http://127.0.0.1:1/');

	expect($missing->status)->toBe(404);
	expect($down->status)->toBe(0);
	expect($down->body)->toStartWith('GET http://127.0.0.1:1/ failed:');
});

test('a PUT without a body sends Content-Length: 0', function () {
	$echo = $this->client->send('PUT', serverUrl('/echo/7'))->data();

	expect($echo->get('content_length')->string())->toBe('0');
});

test('a body without a Content-Type is sent without one', function () {
	$empty = $this->client->json('PUT', serverUrl('/echo/7'))->data();
	$raw = $this->client->send('PUT', serverUrl('/echo/7'), 'plain')->data();

	expect($empty->get('content_type')->raw)->toBeNull();
	expect($raw->get('content_type')->raw)->toBeNull();
	expect($raw->get('body')->string())->toBe('plain');
});

test('only http and https URLs are allowed', function () {
	$reply = $this->client->send('GET', 'file:///etc/hosts');

	expect($reply->status)->toBe(0);
	expect($reply->body)->toStartWith('GET file:///etc/hosts failed:');
});
