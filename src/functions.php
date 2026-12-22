<?php

if (!function_exists('abort')) {
	/**
	 * Stops the request with an HTTP error, as in abort(404).
	 *
	 * @param array<string, string|int|float|Stringable|BackedEnum> $headers
	 * @throws Sapling\Http\HttpException Always.
	 */
	function abort(int $status, ?string $message = null, array $headers = [], ?Throwable $previous = null): never
	{
		throw new Sapling\Http\HttpException($status, $message, $headers, $previous);
	}
}

if (!function_exists('attrs')) {
	/**
	 * Escaped HTML attributes. attrs(['class' => ['note', 'pinned']]) gives class="note pinned".
	 *
	 * true gives a bare attribute, and null, false or an empty value leaves it out.
	 *
	 * @param array<string, scalar|Stringable|BackedEnum|list<scalar|Stringable|BackedEnum|null>|null> $attrs
	 */
	function attrs(array $attrs): string
	{
		$parts = [];
		foreach ($attrs as $key => $value) {
			// Escaping can't stop a name such as "x onclick" from writing a second attribute.
			if ($key === '' || preg_match('#[\s/=]#', $key) === 1) {
				throw new InvalidArgumentException("{$key} isn't an attribute name");
			}

			if (is_array($value)) {
				$items = array_map(fn($item) => $item instanceof BackedEnum ? $item->value : $item, $value);
				$value = implode(' ', array_filter($items, fn($item) => !blank($item)));
			}

			if (blank($value) || $value === false) {
				continue;
			}

			if ($value === true) {
				$parts[] = e($key);
				continue;
			}

			$parts[] = sprintf('%s="%s"', e($key), e($value));
		}

		return implode(' ', $parts);
	}
}

if (!function_exists('blank')) {
	/**
	 * Whether the value is null, a blank string, or an empty array or Countable. '0', 0 and false aren't blank.
	 *
	 * Read a Value first, as in blank($value->string()).
	 */
	function blank(mixed $value): bool
	{
		if ($value instanceof Sapling\Value) {
			throw new LogicException('blank() was given a Value');
		}

		return match (true) {
			is_string($value), $value instanceof Stringable => trim((string) $value) === '',
			is_countable($value) => count($value) === 0,
			default => $value === null,
		};
	}
}

if (!function_exists('dd')) {
	/**
	 * Dumps the values and stops.
	 */
	function dd(mixed $value, mixed ...$more): never
	{
		var_dump($value, ...$more);
		exit(1);
	}
}

if (!function_exists('e')) {
	/**
	 * Escapes a value for HTML. Read a Value first, as in e($value->string()).
	 */
	function e(mixed $value): string
	{
		if ($value instanceof BackedEnum) {
			$value = $value->value;
		}

		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if (!function_exists('value')) {
	/**
	 * Short for new Sapling\Value($raw).
	 */
	function value(mixed $raw): Sapling\Value
	{
		return new Sapling\Value($raw);
	}
}
