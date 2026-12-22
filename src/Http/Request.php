<?php

namespace Sapling\Http;

use Sapling\Data;
use Sapling\Value;

/**
 * An HTTP request.
 */
final class Request
{
	/** @var array<string, string> */
	public array $params = [];

	public readonly string $path;

	/**
	 * A request built by hand, for tests. Use fromGlobals() for the current one.
	 *
	 * @param array<array-key, mixed> $query
	 * @param array<array-key, mixed> $input
	 * @param array<string, string> $headers
	 * @param array<array-key, mixed> $cookies
	 * @param array<array-key, mixed> $files
	 */
	public function __construct(
		public readonly string $method,
		string                 $path,
		private readonly array $query = [],
		private readonly array $input = [],
		private array          $headers = [],
		private readonly array $cookies = [],
		public readonly array  $files = [],
		public readonly string $body = '',
		public readonly string $ip = '',
	) {
		$path = (string) preg_replace('#/+#', '/', $path);
		$this->path = '/' . trim($path, '/');
		$this->headers = array_change_key_case($headers);
	}

	/**
	 * Behind one of $trustedProxies, or any with ['*'], the ip comes from X-Forwarded-For.
	 *
	 * Needs a web server, such as php -S. A script run in a terminal has no getallheaders().
	 *
	 * @param list<string> $trustedProxies
	 */
	public static function fromGlobals(array $trustedProxies = []): self
	{
		[$input, $files] = self::readForm();

		return new self(
			method: self::readMethod(),
			path: explode('?', $_SERVER['REQUEST_URI'], 2)[0],
			query: $_GET,
			input: $input,
			headers: getallheaders(),
			cookies: $_COOKIE,
			files: $files,
			body: (string) file_get_contents('php://input'),
			ip: self::readIp($trustedProxies),
		);
	}

	/** @return array{array<array-key, mixed>, array<array-key, mixed>} */
	private static function readForm(): array
	{
		$type = $_SERVER['CONTENT_TYPE'] ?? '';
		if ($_SERVER['REQUEST_METHOD'] === 'POST' || !str_starts_with(strtolower($type), 'multipart/form-data')) {
			return [$_POST, $_FILES];
		}

		// PHP reads multipart only for a POST, where a body it can't read gives empty arrays too.
		try {
			return request_parse_body();
		} catch (\RequestParseBodyException) {
			return [[], []];
		}
	}

	private static function readMethod(): string
	{
		// HTML forms can only send GET and POST.
		$field = new Value($_POST)->get('_method')->string();
		$override = strtoupper($field);

		if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
			return $override;
		}

		return $_SERVER['REQUEST_METHOD'];
	}

	/** @param list<string> $trusted */
	private static function readIp(array $trusted): string
	{
		$remote = $_SERVER['REMOTE_ADDR'];
		$forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
		$fromProxy = in_array('*', $trusted, true) || in_array($remote, $trusted, true);

		if (!is_string($forwarded) || !$fromProxy) {
			return $remote;
		}

		$hops = array_map(trim(...), explode(',', $forwarded));
		foreach (array_reverse($hops) as $hop) {
			if (!in_array($hop, $trusted, true)) {
				return $hop;
			}
		}

		return $hops[0];
	}

	/**
	 * A :name parameter from the route path. Without a name, every parameter.
	 */
	public function param(string|int ...$keys): Value
	{
		return new Value($this->params)->get(...$keys);
	}

	public function query(string|int ...$keys): Value
	{
		return new Value($this->query)->get(...$keys);
	}

	public function cookie(string|int ...$keys): Value
	{
		return new Value($this->cookies)->get(...$keys);
	}

	/**
	 * The name is case-insensitive.
	 */
	public function header(string $name): Value
	{
		return new Value($this->headers[strtolower($name)] ?? null);
	}

	/**
	 * The body, decoded as JSON or a form by its Content-Type. Any other body stays a string.
	 *
	 * @throws HttpException 400 when the body doesn't decode.
	 */
	public function data(string|int ...$keys): Value
	{
		if ($this->input !== []) {
			return new Value($this->input)->get(...$keys);
		}

		$contentType = $this->headers['content-type'] ?? '';

		// parse_str() warns past max_input_vars fields, and handle() throws the warning as an ErrorException.
		try {
			return new Value(Data::decode($this->body, $contentType))->get(...$keys);
		} catch (\JsonException|\ErrorException $e) {
			throw new HttpException(400, 'The request body is invalid', previous: $e);
		}
	}
}
