<?php

namespace Sapling\Client;

use Sapling\Data;

/**
 * Sends requests to other HTTP services through curl.
 */
final class HttpClient
{
	/** @var (\Closure(string, string, string|array<string, mixed>, array<string, string>): ClientResponse)|null */
	private ?\Closure $fake = null;

	/**
	 * Requests give up after $timeout seconds.
	 */
	public function __construct(private readonly int $timeout = 30) {}

	/**
	 * A string body goes as it is, so pass its Content-Type. An array goes as multipart form data, which can hold CURLFile uploads. A redirect or an error status is a normal reply, and a connection that fails or times out gives status 0, with the error as the body. A method that isn't one uppercase word, or a header with a line break or NUL in it, throws an InvalidArgumentException.
	 *
	 * @param string|array<string, mixed> $body
	 * @param array<string, string|int|float|\Stringable|\BackedEnum> $headers
	 */
	#[\NoDiscard('a failed request is a reply, not an exception')]
	public function send(string $method, string $url, string|array $body = '', array $headers = []): ClientResponse
	{
		if (preg_match('/^[A-Z]+$/D', $method) !== 1) {
			throw new \InvalidArgumentException("{$method} isn't a method");
		}

		$sent = [];
		foreach (array_change_key_case($headers) as $name => $value) {
			if ($value instanceof \BackedEnum) {
				$value = $value->value;
			}

			// curl sends a header as it's given, so a line break in one would start another.
			if (preg_match('/[\r\n\0]/', "{$name}{$value}") === 1) {
				throw new \InvalidArgumentException("Header {$name} has a line break or NUL in it");
			}

			$sent[$name] = "{$value}";
		}

		if (is_array($body)) {
			$body = Data::toFields($body);
		}

		if ($this->fake !== null) {
			return ($this->fake)($method, $url, $body, $sent);
		}

		$handle = $this->handle($method, $url, $body, $sent);
		$content = (string) curl_exec($handle);
		return $this->response($method, $url, $handle, $content);
	}

	/**
	 * [] sends [] and new stdClass() sends {}. Without $data, there's no body.
	 *
	 * @param array<string, string|int|float|\Stringable|\BackedEnum> $headers
	 * @throws \JsonException When $data can't be encoded.
	 */
	#[\NoDiscard('a failed request is a reply, not an exception')]
	public function json(string $method, string $url, mixed $data = null, array $headers = []): ClientResponse
	{
		if ($data === null) {
			return $this->send($method, $url, '', $headers);
		}

		$json = Data::toJson($data);
		return $this->send($method, $url, $json, ['content-type' => 'application/json', ...$headers]);
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @param array<string, string|int|float|\Stringable|\BackedEnum> $headers
	 */
	#[\NoDiscard('a failed request is a reply, not an exception')]
	public function form(string $method, string $url, array $data, array $headers = []): ClientResponse
	{
		$form = Data::toForm($data);
		return $this->send($method, $url, $form, ['content-type' => 'application/x-www-form-urlencoded', ...$headers]);
	}

	/**
	 * Answers every request with $answer instead of curl, for tests. It gets the method, URL, body and headers, with header names in lowercase.
	 *
	 * @param \Closure(string, string, string|array<string, mixed>, array<string, string>): ClientResponse $answer
	 */
	public function fake(\Closure $answer): self
	{
		$this->fake = $answer;
		return $this;
	}

	/**
	 * @param string|array<string, mixed> $body
	 * @param array<string, string> $headers
	 */
	private function handle(string $method, string $url, string|array $body, array $headers): \CurlHandle
	{
		if (is_string($body) && !array_key_exists('content-type', $headers)) {
			$headers['content-type'] = '';
		}

		$lines = [];

		foreach ($headers as $name => $value) {
			$lines[] = "{$name}: {$value}";
		}

		$handle = curl_init($url);

		curl_setopt_array($handle, [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => $lines,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER => true,
			CURLOPT_TIMEOUT => $this->timeout,
			CURLOPT_ENCODING => '',
			CURLOPT_NOBODY => $method === 'HEAD',
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
		]);

		$hasBody = $body !== '' && $body !== [];

		// Some servers refuse a POST, PUT or PATCH without a Content-Length, so an empty one still sends 0.
		if ($hasBody || in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
			curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
		}

		return $handle;
	}

	private function response(string $method, string $url, \CurlHandle $handle, string $content): ClientResponse
	{
		if (curl_errno($handle) !== 0) {
			$error = "{$method} {$url} failed: " . curl_error($handle);
			return new ClientResponse($error, 0, []);
		}

		$size = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
		$head = trim(substr($content, 0, $size));
		$lastBlock = strrpos($head, "\r\n\r\n");

		if ($lastBlock !== false) {
			$head = substr($head, $lastBlock + 4);
		}

		$received = [];
		foreach (explode("\r\n", $head) as $line) {
			$colon = strpos($line, ':');
			if ($colon === false) {
				continue;
			}

			$name = strtolower(trim(substr($line, 0, $colon)));
			$received[$name][] = trim(substr($line, $colon + 1));
		}

		$headers = array_map(fn(array $values) => count($values) === 1 ? $values[0] : $values, $received);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		return new ClientResponse(substr($content, $size), $status, $headers);
	}
}
