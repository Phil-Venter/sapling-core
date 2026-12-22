<?php

namespace Sapling;

/**
 * A value from outside the app, read as the type you need. When it's missing or doesn't fit, you get the default.
 */
final readonly class Value
{
	public mixed $raw;

	/**
	 * Null means the value is missing. A Value passed in is unwrapped.
	 */
	public function __construct(mixed $raw)
	{
		$this->raw = $raw instanceof self ? $raw->raw : $raw;
	}

	/**
	 * Casts numbers, Stringable objects and backed enums. A boolean gives the default.
	 *
	 * @return ($default is null ? string|null : string)
	 */
	public function string(?string $default = ''): ?string
	{
		return $this->text() ?? $default;
	}

	/**
	 * '12' and 12.0 are 12, while '12abc' and '1.5' give the default.
	 *
	 * @return ($default is null ? int|null : int)
	 */
	public function int(?int $default = 0): ?int
	{
		// From 1e14 up, a float casts to text such as 1.0E+14, which filter_var() refuses.
		if (is_float($this->raw) && $this->raw === floor($this->raw) && abs($this->raw) < PHP_INT_MAX) {
			return (int) $this->raw;
		}

		$int = $this->filter(FILTER_VALIDATE_INT);
		return is_int($int) ? $int : $default;
	}

	/**
	 * @return ($default is null ? float|null : float)
	 */
	public function float(?float $default = 0.0): ?float
	{
		// Casting a float to a string for filter_var() would round it.
		if (is_float($this->raw) && is_finite($this->raw)) {
			return $this->raw;
		}

		$float = $this->filter(FILTER_VALIDATE_FLOAT);
		return is_float($float) ? $float : $default;
	}

	/**
	 * '1', 'true', 'on' and 'yes' are true, and '0', 'false', 'off', 'no' and '' are false.
	 *
	 * @return ($default is null ? bool|null : bool)
	 */
	public function bool(?bool $default = false): ?bool
	{
		if (is_bool($this->raw)) {
			return $this->raw;
		}

		$bool = $this->filter(FILTER_VALIDATE_BOOL);
		return is_bool($bool) ? $bool : $default;
	}

	/**
	 * The default picks the enum, so enum(Sort::Newest) reads 'oldest' as Sort::Oldest and the rest as Sort::Newest.
	 *
	 * @template T of \BackedEnum
	 * @param T $default
	 * @return T
	 */
	public function enum(\BackedEnum $default): \BackedEnum
	{
		$value = $this->string((string) $default->value);
		if (is_int($default->value)) {
			$value = $this->int($default->value);
		}

		/** @var T|null $case */
		$case = $default::tryFrom($value);
		return $case ?? $default;
	}

	/**
	 * Each item as a Value, under its key. Anything that isn't an array gives [].
	 *
	 * @return array<array-key, self>
	 */
	public function items(): array
	{
		return array_map(fn($item) => new self($item), $this->rawArray());
	}

	/**
	 * Each item as the closure reads it, without the nulls, as in map(fn(Value $id) => $id->int(null)).
	 *
	 * @template T
	 * @param \Closure(self): (T|null) $fn
	 * @return list<T>
	 */
	public function map(\Closure $fn): array
	{
		$read = array_map($fn, $this->items());
		return array_values(array_filter($read, fn($item) => $item !== null));
	}

	/**
	 * An array key or public property. More keys read deeper, and a missing one gives an empty Value.
	 */
	public function get(string|int ...$keys): self
	{
		$value = $this->raw;
		foreach ($keys as $key) {
			if (is_object($value)) {
				$value = get_object_vars($value);
			}

			if (!is_array($value)) {
				return new self(null);
			}

			$value = $value[$key] ?? null;
		}

		return new self($value);
	}

	/**
	 * The array as it arrived, with its items unchecked, or the default when it isn't one.
	 *
	 * @param array<array-key, mixed> $default
	 * @return array<array-key, mixed>
	 */
	public function rawArray(array $default = []): array
	{
		return is_array($this->raw) ? $this->raw : $default;
	}

	private function text(): ?string
	{
		if ($this->raw instanceof \BackedEnum) {
			return (string) $this->raw->value;
		}

		if (is_string($this->raw) || is_int($this->raw) || is_float($this->raw) || $this->raw instanceof \Stringable) {
			return (string) $this->raw;
		}

		return null;
	}

	private function filter(int $filter): int|float|bool|null
	{
		$text = $this->text();
		if ($text === null) {
			return null;
		}

		return filter_var($text, $filter, FILTER_NULL_ON_FAILURE);
	}
}
