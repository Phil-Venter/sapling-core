<?php

use Sapling\Http\Session;

beforeEach(function () {
	$this->server = $_SERVER;

	if (session_status() === PHP_SESSION_ACTIVE) {
		session_destroy();
	}

	session_id('');
	$_SESSION = [];
});

afterEach(function () {
	$_SERVER = $this->server;

	if (session_status() === PHP_SESSION_ACTIVE) {
		session_destroy();
	}
});

function nextRequest(int $lifetime = 0): Session
{
	session_write_close();
	$_SESSION = [];

	return new Session($lifetime);
}

test('the cookie is HttpOnly, SameSite=Lax and Secure over HTTPS', function (array $server, bool $secure) {
	unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
	$_SERVER = [...$_SERVER, ...$server];
	new Session()->get('anything');
	$cookie = session_get_cookie_params();

	expect($cookie['httponly'])->toBeTrue();
	expect($cookie['samesite'])->toBe('Lax');
	expect($cookie['secure'])->toBe($secure);
})->with([
	'HTTPS' => [['HTTPS' => 'on'], true],
	'behind a TLS proxy' => [['HTTP_X_FORWARDED_PROTO' => 'https'], true],
	'behind two TLS proxies' => [['HTTP_X_FORWARDED_PROTO' => 'https, http'], true],
	'plain HTTP to the first of two proxies' => [['HTTP_X_FORWARDED_PROTO' => 'http,https'], false],
	'HTTPS off' => [['HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'http'], false],
	'HTTPS empty' => [['HTTPS' => '', 'HTTP_X_FORWARDED_PROTO' => 'http'], false],
	'plain HTTP' => [['HTTP_X_FORWARDED_PROTO' => 'http'], false],
]);

test('the session runs in strict mode', function () {
	new Session()->get('anything');

	expect(ini_get('session.use_strict_mode'))->toBe('1');
});

test('get() and getFlash() take a path of keys, as Value::get() does', function () {
	$session = new Session();
	$session->set('user', ['id' => 7]);
	$session->setFlash('errors', ['email' => 'Required']);

	$next = nextRequest();

	expect($next->get('user', 'id')->int())->toBe(7);
	expect($next->getFlash('errors', 'email')->string())->toBe('Required');
});

test('set() refuses a key PHP can\'t save', function (string $key) {
	expect(fn() => new Session()->set($key, 'x'))
		->toThrow(InvalidArgumentException::class, "{$key} can't be a session key");
})->with(['42', '-5', 'cart|7']);

test('flash data is readable during the next request only', function () {
	$first = new Session();
	$first->setFlash('notice', 'Saved.');
	expect($first->getFlash('notice')->raw)->toBeNull();

	$second = nextRequest();
	expect($second->getFlash('notice')->string())->toBe('Saved.');
	expect($second->getFlash('notice')->string())->toBe('Saved.');

	expect(nextRequest()->getFlash('notice')->string('gone'))->toBe('gone');
});

test('destroy() leaves a new, empty session for the next use', function () {
	$session = new Session();
	$session->set('user', 'ann');
	$before = session_id();

	$session->destroy();

	expect(session_status())->toBe(PHP_SESSION_NONE);
	expect($session->get('user')->raw)->toBeNull();
	expect(session_id())->not->toBe($before);
});

test('with a lifetime, every visit renews the cookie', function () {
	$first = httpRequest('GET', '/visit');
	$cookie = explode(';', headerValues($first, 'Set-Cookie')[0])[0];

	$second = httpRequest('GET', '/visit', ['Cookie' => $cookie]);

	expect($second['body'])->toBe('2');
	expect(headerValues($second, 'Set-Cookie')[0] ?? '')->toStartWith("{$cookie}; expires=");
});

test('a session idle for longer than its lifetime starts empty', function () {
	$session = new Session(3600);
	$session->set('user_id', 7);
	$_SESSION['sapling.seen'] = time() - 3601;
	$idle = session_id();

	$next = nextRequest(3600);

	expect($next->get('user_id')->raw)->toBeNull();
	expect(session_id())->not->toBe($idle);
});

test('a stale session id gets one new cookie', function () {
	$response = httpRequest('GET', '/visit', ['Cookie' => 'PHPSESSID=stale0000000000000000000000000000']);

	expect($response['body'])->toBe('1');
	expect(headerValues($response, 'Set-Cookie'))->toHaveCount(1);
});

test('a second Session uses the session already started', function () {
	new Session()->set('user', 7);

	expect(new Session()->get('user')->int())->toBe(7);
});
