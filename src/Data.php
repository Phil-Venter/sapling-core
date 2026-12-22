<?php

namespace Sapling;

/**
 * Converts PHP arrays to and from JSON and forms.
 */
final class Data
{
	/**
	 * JSON, with slashes and Unicode left as they are. Bytes that aren't UTF-8 become U+FFFD.
	 *
	 * @throws \JsonException When the data can't be encoded.
	 */
	public static function toJson(mixed $data): string
	{
		$flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
		return json_encode($data, $flags);
	}

	/**
	 * Objects become arrays.
	 *
	 * @throws \JsonException When the JSON is invalid.
	 */
	public static function fromJson(string $json): mixed
	{
		return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
	}

	/** @param array<array-key, mixed> $data */
	public static function toForm(array $data): string
	{
		return http_build_query(self::toFields($data));
	}

	/** @return array<array-key, mixed> */
	public static function fromForm(string $form): array
	{
		$data = [];
		parse_str($form, $data);
		return $data;
	}

	/**
	 * The fields with each backed enum as its value, and each Stringable and float as a string, at any depth. toForm() and a multipart body send them this way.
	 *
	 * @template K of array-key
	 * @param array<K, mixed> $data
	 * @return array<K, mixed>
	 */
	public static function toFields(array $data): array
	{
		return array_map(
			fn(mixed $value) => match (true) {
				is_array($value) => self::toFields($value),
				$value instanceof \BackedEnum => $value->value,
				$value instanceof \Stringable => (string) $value,
				// PHP's own cast rounds to the 14 digits of php.ini's precision.
				is_float($value) => sprintf('%.*H', -1, $value),
				default => $value,
			},
			$data,
		);
	}

	/**
	 * Decodes a body by its Content-Type, as JSON or a form. An empty body gives null, and any other type gives the body as it is.
	 *
	 * @throws \JsonException When a JSON body is invalid.
	 */
	public static function decode(string $body, string $contentType): mixed
	{
		if (trim($body) === '') {
			return null;
		}

		$mime = strtolower(trim(explode(';', $contentType)[0]));
		$format = preg_replace('#^.*[/+]#', '', $mime);

		return match ($format) {
			'json' => self::fromJson($body),
			'x-www-form-urlencoded' => self::fromForm($body),
			default => $body,
		};
	}
}
