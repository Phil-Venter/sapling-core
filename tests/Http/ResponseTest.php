<?php

use Sapling\Http\Response;
use Sapling\Tests\Fixtures\Filter;

test('withHeader() returns a copy', function () {
	$original = Response::text('hi');

	$changed = $original->withHeader('X-Note', 'yes');

	expect($original->headers)->toBe(['Content-Type' => 'text/plain; charset=utf-8']);
	expect($changed->headers['X-Note'])->toBe('yes');
});

test('withHeader() replaces a header whatever the case of its name', function () {
	$response = Response::text('hi')->withHeader('content-type', 'text/csv');

	expect($response->headers)->toBe(['content-type' => 'text/csv']);
});

test('headers are kept as text', function () {
	$link = new class implements Stringable {
		public function __toString(): string
		{
			return '</books>';
		}
	};

	$response = new Response('', 200, ['Retry-After' => 600, 'Link' => $link]);
	$changed = $response->withHeader('X-Filter', ['all', Filter::Open]);

	expect($changed->headers)->toBe(['Retry-After' => '600', 'Link' => '</books>', 'X-Filter' => ['all', 'open']]);
});

test('a header with a line break or NUL in it is refused', function (Closure $build) {
	expect($build)->toThrow(InvalidArgumentException::class, 'has a line break or NUL in it');
})->with([
	'in the constructor' => [fn() => Response::redirect("/books\nX-Injected: yes")],
	'in withHeader()' => [fn() => Response::text('hi')->withHeader('X-Note', "a\r\nb")],
	'in the name' => [fn() => Response::text('hi')->withHeader("X-Note\n", 'a')],
	'in a list' => [fn() => Response::text('hi')->withHeader('Set-Cookie', ['a=1', "b=2\0"])],
]);

test('a status outside 100-599 is refused', function (int $status) {
	expect(fn() => new Response('', $status))->toThrow(InvalidArgumentException::class, "{$status} isn't a status");
})->with([0, 99, 600]);

test('send() skips the body for 1xx, 204 and 304', function (int $status) {
	ob_start();
	new Response('should not appear', $status)->send();

	expect(ob_get_clean())->toBe('');
})->with([101, 204, 304]);

test('HEAD on a GET route sends the headers and no body', function (string $path, string $header, string $value) {
	$response = httpRequest('HEAD', $path);

	expect($response['status'])->toBe(200);
	expect(headerValues($response, $header))->toBe([$value]);
	expect($response['body'])->toBe('');
})->with([
	'text' => ['/notes', 'Content-Type', 'text/plain; charset=utf-8'],
	'a file' => ['/download', 'Content-Length', '18'],
]);

test('a Location header keeps the status it came with', function () {
	$response = httpRequest('POST', '/jobs');

	expect($response['status'])->toBe(202);
	expect(headerValues($response, 'Location'))->toBe(['/jobs/1']);
});

test('several Set-Cookie values each get their own line', function () {
	$response = httpRequest('GET', '/cookies');

	expect(headerValues($response, 'Set-Cookie'))->toBe(['a=1; Path=/', 'b=2; Path=/']);
});

test('file() sends the file as a download, with a name any browser can use', function () {
	$response = httpRequest('GET', '/download');

	expect($response['status'])->toBe(200);
	expect($response['body'])->toBe("hello from a file\n");
	expect(headerValues($response, 'Content-Length'))->toBe(['18']);
	expect(headerValues($response, 'Content-Disposition'))->toBe([
		"attachment; filename=\"h_llo _notes_.txt\"; filename*=UTF-8''h%C3%A9llo%20%22notes%22.txt",
	]);
});

test('file() sends a file larger than memory_limit with output buffering on', function () {
	$file = tempDir() . '/big.bin';
	$handle = fopen($file, 'w');
	ftruncate($handle, 16_000_000);
	fclose($handle);

	$result = runConsole(['send-file', $file], ['output_buffering' => '4096', 'memory_limit' => '8M']);

	expect($result['code'])->toBe(0);
	expect(strlen($result['stdout']))->toBe(16_000_000);
});

test('file() refuses a file that does not exist', function () {
	expect(fn() => Response::file('/no/such/file.txt'))
		->toThrow(RuntimeException::class, 'File not found: /no/such/file.txt');
});

test('data() reads one field, or the whole body without a name', function () {
	$response = Response::json(['title' => 'Notes', 'count' => 2]);

	expect($response->data('title')->string())->toBe('Notes');
	expect($response->data()->rawArray())->toBe(['title' => 'Notes', 'count' => 2]);
});

test('header() finds a header whatever the case of its name', function () {
	$response = new Response('', 200, ['content-type' => 'text/plain', 'set-cookie' => ['a=1', 'b=2']]);

	expect($response->header('Content-Type')->string())->toBe('text/plain');
	expect($response->header('Set-Cookie')->rawArray())->toBe(['a=1', 'b=2']);
	expect($response->header('X-Missing')->raw)->toBeNull();
});
