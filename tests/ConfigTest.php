<?php

use Sapling\Config;

const CONFIG_FIXTURES = FIXTURES . '/config';

beforeEach(function () {
	$this->env = $_ENV;
	$this->server = $_SERVER;
	putenv('SAPLING_TEST_SERVER_ONLY=from the server');
});

afterEach(function () {
	putenv('SAPLING_TEST_SERVER_ONLY');
	$_ENV = $this->env;
	$_SERVER = $this->server;
});

test('load() passes .env values to config.php as strings', function () {
	$config = Config::load(CONFIG_FIXTURES . '/config.php', CONFIG_FIXTURES . '/test.env');

	expect($config->get('env'))->toMatchArray([
		'APP_ENV' => 'dev',
		'DOUBLE' => 'double quoted',
		'SINGLE' => 'single quoted',
		'EMPTY' => '',
		'SPACED' => 'padded value',
		'EQUALS' => 'a=b=c',
		'HASH' => 'not#a#comment',
		'LEADING_HASH' => '#secret',
		'INLINE' => 'value',
		'QUOTED_HASH' => 'keeps # this',
		'ONLY_COMMENT' => '',
		'MISMATCHED' => '"half',
	]);
	expect($config->get('included'))->toBe('dev');
});

test('a line in the env file that is not KEY=value throws', function (string $line) {
	$file = tempDir() . '/.env';
	file_put_contents($file, "APP_ENV=dev\n{$line}\n");

	expect(fn() => Config::load(CONFIG_FIXTURES . '/config.php', $file))
		->toThrow(RuntimeException::class, "Expected KEY=value in {$file} on line 2");
})->with([
	'no equals sign' => ['NOT A SETTING'],
	'an export prefix' => ['export APP_ENV=dev'],
	'no key' => ['=dev'],
	'a key starting with a digit' => ['1KEY=dev'],
]);

test('real environment variables win over the env file', function () {
	putenv('APP_ENV=production');
	$config = Config::load(CONFIG_FIXTURES . '/config.php', CONFIG_FIXTURES . '/test.env');
	putenv('APP_ENV');

	expect($config->get('env')['APP_ENV'])->toBe('production');
	expect($config->get('env')['SAPLING_TEST_SERVER_ONLY'])->toBe('from the server');
	expect($config->get('env')['SINGLE'])->toBe('single quoted');
});

test('the env file is optional', function () {
	$config = Config::load(CONFIG_FIXTURES . '/config.php', CONFIG_FIXTURES . '/missing.env');

	expect($config->get('env')['SAPLING_TEST_SERVER_ONLY'])->toBe('from the server');
});

test('env file values never leak into getenv(), $_ENV or $_SERVER', function () {
	Config::load(CONFIG_FIXTURES . '/config.php', CONFIG_FIXTURES . '/test.env');

	expect(getenv('DOUBLE'))->toBeFalse();
	expect($_ENV)->not->toHaveKey('DOUBLE');
	expect($_SERVER)->not->toHaveKey('DOUBLE');
	expect(getenv('SAPLING_TEST_SERVER_ONLY'))->toBe('from the server');
});

test('get() tells a null setting from a missing one', function () {
	$config = new Config(['debug' => true, 'nothing' => null]);

	expect($config->get('debug', false))->toBeTrue();
	expect($config->get('nothing', 'fallback'))->toBeNull();
	expect($config->get('db_file', null))->toBeNull();
	expect(fn() => $config->get('db_file'))->toThrow(LogicException::class, 'Missing config key: db_file');
});
