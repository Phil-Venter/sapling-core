<?php

declare(strict_types=1);

namespace Sapling;

/**
 * Builds each class once, from the types of its constructor parameters.
 */
final class Container
{
	/** @var array<string, object> */
	private array $instances = [];

	/** @var array<string, \Closure(self): object> */
	private array $factories = [];

	/**
	 * The classes being built, to catch two that need each other.
	 *
	 * @var array<string, true>
	 */
	private array $building = [];

	/**
	 * The one shared instance of the class, built the first time.
	 *
	 * @template T of object
	 * @param class-string<T> $id
	 * @return T
	 */
	public function get(string $id): object
	{
		return $this->instances[$id] ??= $this->build($id);
	}

	/**
	 * Registers an object, or a closure that builds it on first use. Throws a LogicException after the first get().
	 */
	public function set(string $id, object $value): void
	{
		if (array_key_exists($id, $this->instances)) {
			throw new \LogicException("Cannot replace {$id} after handing it out");
		}

		if ($value instanceof \Closure) {
			$this->factories[$id] = $value;
			return;
		}

		$this->factories[$id] = fn() => $value;
	}

	/** @param class-string $id */
	private function build(string $id): object
	{
		if (array_key_exists($id, $this->building)) {
			$loop = implode(' -> ', [...array_keys($this->building), $id]);
			throw new \LogicException("Circular dependency: {$loop}");
		}

		$this->building[$id] = true;
		try {
			if (array_key_exists($id, $this->factories)) {
				return $this->factories[$id]($this);
			}

			$arguments = [];
			$reflection = new \ReflectionClass($id);
			foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
				$arguments[] = $this->argument($parameter, $id);
			}

			return new $id(...$arguments);
		} finally {
			unset($this->building[$id]);
		}
	}

	private function argument(\ReflectionParameter $parameter, string $id): mixed
	{
		$attribute = $parameter->getAttributes(Attributes\Config::class)[0] ?? null;
		if ($attribute !== null) {
			$key = $attribute->newInstance()->key;
			if ($parameter->isDefaultValueAvailable()) {
				return $this->get(Config::class)->get($key, $parameter->getDefaultValue());
			}

			return $this->get(Config::class)->get($key);
		}

		$type = $parameter->getType();
		if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
			return $this->get($type->getName());
		}

		if ($parameter->isDefaultValueAvailable()) {
			return $parameter->getDefaultValue();
		}

		throw new \LogicException("Cannot autowire \${$parameter->getName()} in {$id}");
	}
}
