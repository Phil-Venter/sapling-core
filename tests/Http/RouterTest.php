<?php

use Sapling\App;
use Sapling\Http\HttpException;
use Sapling\Http\Request;
use Sapling\Http\Router;
use Sapling\Tests\Fixtures\Broken\DuplicateA;
use Sapling\Tests\Fixtures\Broken\DuplicateB;

test('a request reaches the action its path matches, or gets a 404', function (
	string $method,
	string $path,
	int $status,
	string $body,
) {
	$response = scannedApp()->handle(new Request($method, $path));

	expect([$response->status, $response->body])->toBe([$status, $body]);
})->with([
	'a static route, over a param route scanned before it' => ['GET', '/notes/new', 200, 'new note form'],
	'the param route' => ['GET', '/notes/7', 200, 'note 7'],
	'a URL-decoded param' => ['GET', '/notes/hello%20world', 200, 'note hello world'],
	'a trailing slash' => ['GET', '/notes/', 200, 'notes'],
	'HEAD, answered by the GET action' => ['HEAD', '/notes', 200, 'notes'],
	'an unknown path' => ['GET', '/nowhere', 404, 'Not Found'],
	'a slash in a param' => ['GET', '/notes/a/b', 404, 'Not Found'],
	'an encoded slash in a param' => ['GET', '/notes/a%2Fb', 404, 'Not Found'],
	'a lowercase encoded slash in a param' => ['GET', '/notes/a%2fb', 404, 'Not Found'],
]);

test('a wrong method is a 405 whose Allow header includes HEAD', function () {
	$response = scannedApp()->handle(new Request('PATCH', '/notes/7'));

	expect($response->status)->toBe(405);
	expect($response->body)->toBe('Method Not Allowed');
	expect($response->headers['Allow'])->toBe('DELETE, GET, HEAD');
});

test('the first fixed segment wins, whatever order routes were added in', function (array $order) {
	$router = new Router();

	foreach ($order as [$path, $action]) {
		$router->add('GET', $path, $action);
	}

	expect($router->match('GET', '/notes/edit')['action'])->toBe('ShowNote');
	expect($router->match('GET', '/notes/new')['action'])->toBe('NewNote');
	expect($router->match('GET', '/pages/edit')['action'])->toBe('EditSection');
	expect($router->match('GET', '/notes/7')['action'])->toBe('ShowNote');
})->with([
	'catch-all first' => [[
		['/:section/edit', 'EditSection'],
		['/notes/:id',     'ShowNote'],
		['/notes/new',     'NewNote'],
	]],
	'catch-all last' => [[
		['/notes/new',     'NewNote'],
		['/notes/:id',     'ShowNote'],
		['/:section/edit', 'EditSection'],
	]],
]);

test('a method only a :param route has still reaches it past a fixed route', function () {
	$router = new Router();
	$router->add('GET', '/notes/new', 'NewNote');
	$router->add('DELETE', '/notes/:id', 'DeleteNote');

	expect($router->match('DELETE', '/notes/new'))->toMatchArray([
		'action' => 'DeleteNote',
		'params' => ['id' => 'new'],
	]);
	expect(fn() => $router->match('PATCH', '/notes/new'))->toThrow(HttpException::class, 'Method Not Allowed');
});

test('a 405 lists each method once, from every route that fits', function () {
	$router = new Router();
	$router->add('GET', '/notes/new', 'NewNote');
	$router->add('POST', '/notes/new', 'CreateNote');
	$router->add('GET', '/notes/:id', 'ShowNote');
	$router->add('DELETE', '/notes/:id', 'DeleteNote');

	expect(fn() => $router->match('PATCH', '/notes/new'))->toThrow(function (HttpException $e) {
		expect($e->headers['Allow'])->toBe('GET, POST, DELETE, HEAD');
	});
});

test('a path with two params gives each its value', function () {
	$router = new Router();
	$router->add('GET', '/users/:user/notes/:note', 'ShowNote');

	expect($router->match('GET', '/users/3/notes/7')['params'])->toBe(['user' => '3', 'note' => '7']);
});

test('a route path loses its repeated slashes, as a request path does', function () {
	$router = new Router();
	$router->add('GET', '/notes//:id', 'ShowNote');

	expect($router->match('GET', '/notes/7')['params'])->toBe(['id' => '7']);
});

test('a fixed segment matches the path decoded', function (string $route, string $path) {
	$router = new Router();
	$router->add('GET', $route, 'Page');

	expect($router->match('GET', $path)['action'])->toBe('Page');
})->with([
	'a route with UTF-8' => ['/café', '/caf%C3%A9'],
	'a route with lowercase hex' => ['/caf%c3%a9', '/caf%C3%A9'],
	'a path built by hand' => ['/caf%C3%A9', '/café'],
	'a letter encoded for no reason' => ['/notes/new', '/notes/%6Eew'],
]);

test('an encoded colon starts a fixed segment, not a param', function () {
	$router = new Router();
	$router->add('GET', '/%3A', 'Colon');
	$router->add('GET', '/:id', 'ShowNote');

	expect($router->match('GET', '/:')['action'])->toBe('Colon');
	expect($router->match('GET', '/7')['action'])->toBe('ShowNote');
});

test('two spellings of one path are a duplicate route', function () {
	$router = new Router();
	$router->add('GET', '/café', 'First');

	expect(fn() => $router->add('GET', '/caf%C3%A9', 'Second'))
		->toThrow(LogicException::class, 'Duplicate route GET /caf%C3%A9: First and Second');
});

test('a param never matches an empty segment', function () {
	$router = new Router();
	$router->add('GET', '/:slug', 'Page');

	expect(fn() => $router->match('GET', '/'))->toThrow(HttpException::class, 'Not Found');
});

test('a second class on the same method and path throws, naming both', function () {
	$app = new App(FIXTURES);
	$app->add(DuplicateA::class);

	expect(fn() => $app->add(DuplicateB::class))
		->toThrow(
			LogicException::class,
			'Duplicate route GET /dup/:slug: ' . DuplicateA::class . ' and ' . DuplicateB::class,
		);
});

test('all() lists every route with its own :param names', function () {
	$router = new Router();
	$router->add('GET', '/', 'Home');
	$router->add('GET', '/notes/:id', 'ShowNote');
	$router->add('DELETE', '/notes/:note', 'DeleteNote');
	$router->add('GET', '/notes/new', 'NewNote');
	$router->add('GET', '/notes/:id/files/:name', 'ShowFile');
	$router->add('GET', '/ping', fn() => null);

	expect($router->all())->toBe([
		['method' => 'GET', 'path' => '/', 'action' => 'Home'],
		['method' => 'GET', 'path' => '/ping', 'action' => 'Closure'],
		['method' => 'GET', 'path' => '/notes/new', 'action' => 'NewNote'],
		['method' => 'GET', 'path' => '/notes/:id', 'action' => 'ShowNote'],
		['method' => 'DELETE', 'path' => '/notes/:note', 'action' => 'DeleteNote'],
		['method' => 'GET', 'path' => '/notes/:id/files/:name', 'action' => 'ShowFile'],
	]);
});

test('a method that is not one word throws', function () {
	$router = new Router();

	expect(fn() => $router->add('GET|POST', '/notes', 'Handler'))
		->toThrow(LogicException::class, "Route GET|POST /notes: GET|POST isn't a method");
});

test('a parameter name used twice, or one that is not a plain name, throws', function (string $path, string $message) {
	$router = new Router();

	expect(fn() => $router->add('GET', $path, 'Handler'))->toThrow(LogicException::class, $message);
})->with([
	'used twice' => ['/a/:id/b/:id', 'Route GET /a/:id/b/:id uses :id twice'],
	'not a plain name' => ['/files/:name.:ext', "Route GET /files/:name.:ext: :name.:ext isn't a parameter name"],
	'a trailing newline' => ["/a/:id\n", "isn't a parameter name"],
]);
