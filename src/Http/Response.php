<?php

namespace Sapling\Http;

use Sapling\Data;
use Sapling\Value;

/**
 * An HTTP response.
 */
final class Response
{
	public private(set) ?string $file = null;

	/** @var array<string, string|list<string>> */
	public private(set) array $headers = [];

	/**
	 * Use html(), text(), json(), redirect() or file() for the common cases.
	 *
	 * @param array<string, string|int|float|\Stringable|\BackedEnum|list<string|int|float|\Stringable|\BackedEnum>> $headers
	 */
	public function __construct(
		public private(set) string $body = '',
		public private(set) int $status = 200,
		array $headers = [],
	) {
		if ($status < 100 || $status > 599) {
			throw new \InvalidArgumentException("{$status} isn't a status");
		}

		foreach ($headers as $name => $value) {
			$this->headers[$name] = $this->headerText($name, $value);
		}
	}

	public static function html(string $html, int $status = 200): self
	{
		return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
	}

	public static function text(string $text, int $status = 200): self
	{
		return new self($text, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
	}

	/** @throws \JsonException When the data can't be encoded. */
	public static function json(mixed $data, int $status = 200): self
	{
		return new self(Data::toJson($data), $status, ['Content-Type' => 'application/json']);
	}

	public static function redirect(string $url, int $status = 302): self
	{
		return new self('', $status, ['Location' => $url]);
	}

	/**
	 * A download, named after the file unless $name is given.
	 *
	 * @throws \RuntimeException When the file is missing.
	 */
	public static function file(string $path, ?string $name = null): self
	{
		if (!is_file($path)) {
			throw new \RuntimeException("File not found: {$path}");
		}

		$name ??= basename($path);
		$ascii = (string) preg_replace('/[^A-Za-z0-9._ -]/u', '_', $name);
		$utf8 = rawurlencode($name);

		$response = new self('', 200, [
			'Content-Type' => 'application/octet-stream',
			'Content-Length' => (string) filesize($path),
			'Content-Disposition' => "attachment; filename=\"{$ascii}\"; filename*=UTF-8''{$utf8}",
		]);

		$response->file = $path;
		return $response;
	}

	/**
	 * The name is case-insensitive. Read a list, such as several Set-Cookie values, with rawArray().
	 */
	public function header(string $name): Value
	{
		$headers = array_change_key_case($this->headers);
		return new Value($headers[strtolower($name)] ?? null);
	}

	/**
	 * A copy with the header set, replacing one of the same name in any case.
	 *
	 * @param string|int|float|\Stringable|\BackedEnum|list<string|int|float|\Stringable|\BackedEnum> $value
	 */
	#[\NoDiscard('the original response is unchanged')]
	public function withHeader(string $name, string|int|float|\Stringable|\BackedEnum|array $value): self
	{
		$copy = clone $this;
		$copy->headers = array_filter(
			$copy->headers,
			fn($existing) => strcasecmp($existing, $name) !== 0,
			ARRAY_FILTER_USE_KEY,
		);
		$copy->headers[$name] = $this->headerText($name, $value);
		return $copy;
	}

	/**
	 * The body, decoded as JSON or a form by its Content-Type. Any other body stays a string.
	 *
	 * @throws \JsonException When a JSON body is invalid.
	 */
	public function data(string|int ...$keys): Value
	{
		$contentType = $this->header('content-type')->string();
		return new Value(Data::decode($this->body, $contentType))->get(...$keys);
	}

	/**
	 * PHP leaves out the body for a HEAD request.
	 */
	public function send(): void
	{
		foreach ($this->headers as $name => $values) {
			$replace = strcasecmp($name, 'Set-Cookie') !== 0;
			foreach ((array) $values as $value) {
				header("{$name}: {$value}", $replace);
				$replace = false;
			}
		}

		http_response_code($this->status);
		if ($this->status < 200 || $this->status === 204 || $this->status === 304) {
			return;
		}

		if ($this->file !== null) {
			// readfile() would copy the whole file into an open buffer, which is fatal past memory_limit.
			for ($level = ob_get_level(); $level > 0; $level--) {
				ob_end_flush();
			}

			readfile($this->file);
			return;
		}

		echo $this->body;
	}

	/**
	 * @param string|int|float|\Stringable|\BackedEnum|list<string|int|float|\Stringable|\BackedEnum> $value
	 * @return ($value is array ? list<string> : string)
	 */
	private function headerText(string $name, string|int|float|\Stringable|\BackedEnum|array $value): string|array
	{
		if (is_array($value)) {
			return array_map(fn($item) => $this->headerText($name, $item), $value);
		}

		if ($value instanceof \BackedEnum) {
			$value = $value->value;
		}

		// PHP leaves out a header with a line break in it, with only a warning.
		if (preg_match('/[\r\n\0]/', "{$name}{$value}") === 1) {
			throw new \InvalidArgumentException("Header {$name} has a line break or NUL in it");
		}

		return "{$value}";
	}
}
