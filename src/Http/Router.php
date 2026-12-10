<?php

namespace Sapling\Http;

/**
 * Matches a method and path to a route. Among the routes for a method, a fixed segment wins over a :param at the same level, so /notes/new matches before /notes/:id.
 */
final class Router
{
	private const string FIXED = '0';

	private const string PARAM = '1';

	/**
	 * Routes by the shape of their path, with fixed segments decoded and each :param as null. A key starts with FIXED or PARAM for each segment, and FIXED sorts before PARAM, so ksort() tries fixed segments first.
	 *
	 * @var array<string, array{
	 *     segments: list<string|null>,
	 *     methods: array<string, array{
	 *         action: class-string|object,
	 *         middleware: list<class-string|object>,
	 *         params: list<string>,
	 *         path: string,
	 *     }>,
	 * }>
	 */
	private array $routes = [];

	/**
	 * Throws a LogicException when the method and path are already taken, the method isn't one word, or a :param name is used twice or isn't a plain name.
	 *
	 * @param class-string|object $action
	 * @param list<class-string|object> $middleware
	 */
	public function add(string $method, string $path, string|object $action, array $middleware = []): void
	{
		$method = strtoupper($method);
		$tidy = (string) preg_replace('#/+#', '/', $path);
		$segments = explode('/', trim($tidy, '/'));
		$path = '/' . implode('/', $segments);
		$rank = '';
		$shape = [];
		$params = [];

		if (preg_match('/^[A-Z]+$/D', $method) !== 1) {
			throw new \LogicException("Route {$method} {$path}: {$method} isn't a method");
		}

		foreach ($segments as $segment) {
			if (!str_starts_with($segment, ':')) {
				$rank .= self::FIXED;
				$shape[] = rawurldecode($segment);
				continue;
			}

			$rank .= self::PARAM;
			$shape[] = null;
			$param = substr($segment, 1);

			if (in_array($param, $params, true)) {
				throw new \LogicException("Route {$method} {$path} uses :{$param} twice");
			}

			if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $param) !== 1) {
				throw new \LogicException("Route {$method} {$path}: {$segment} isn't a parameter name");
			}

			$params[] = $param;
		}

		$key = $rank . ' ' . implode('/', $shape);
		$taken = $this->routes[$key]['methods'][$method]['action'] ?? null;
		if ($taken !== null) {
			$first = is_object($taken) ? $taken::class : $taken;
			$second = is_object($action) ? $action::class : $action;
			throw new \LogicException("Duplicate route {$method} {$path}: {$first} and {$second}");
		}

		$this->routes[$key]['segments'] = $shape;
		$this->routes[$key]['methods'][$method] = [
			'action' => $action,
			'middleware' => $middleware,
			'params' => $params,
			'path' => $path,
		];

		ksort($this->routes, SORT_STRING);
	}

	/**
	 * @return array{action: class-string|object, middleware: list<class-string|object>, params: array<string, string>}
	 * @throws HttpException 404 for an unknown path, or 405 with an Allow header for the wrong method.
	 */
	public function match(string $method, string $path): array
	{
		$allowed = [];
		$segments = explode('/', trim($path, '/'));
		foreach ($this->routes as $group) {
			$values = $this->values($group['segments'], $segments);
			if ($values === null) {
				continue;
			}

			$route = $group['methods'][$method] ?? null;
			if ($route === null && $method === 'HEAD') {
				$route = $group['methods']['GET'] ?? null;
			}

			if ($route !== null) {
				$params = array_combine($route['params'], $values);
				return ['action' => $route['action'], 'middleware' => $route['middleware'], 'params' => $params];
			}

			$allowed = [...$allowed, ...array_keys($group['methods'])];
		}

		if ($allowed === []) {
			throw new HttpException(404);
		}

		if (in_array('GET', $allowed, true)) {
			$allowed[] = 'HEAD';
		}

		$allow = implode(', ', array_unique($allowed));
		throw new HttpException(405, headers: ['Allow' => $allow]);
	}

	/**
	 * Each action is given as its class name.
	 *
	 * @return list<array{method: string, path: string, action: string}>
	 */
	public function all(): array
	{
		$all = [];
		foreach ($this->routes as $group) {
			foreach ($group['methods'] as $method => $route) {
				$action = is_object($route['action']) ? $route['action']::class : $route['action'];
				$all[] = ['method' => $method, 'path' => $route['path'], 'action' => $action];
			}
		}

		return $all;
	}

	/**
	 * @param list<string|null> $shape
	 * @param list<string> $segments
	 * @return list<string>|null
	 */
	private function values(array $shape, array $segments): ?array
	{
		$values = [];
		foreach ($shape as $expected) {
			$segment = array_shift($segments);
			if ($segment === null) {
				return null;
			}

			$value = rawurldecode($segment);
			if ($expected === null) {
				if ($value === '' || str_contains($value, '/')) {
					return null;
				}

				$values[] = $value;
				continue;
			}

			if ($expected !== $value) {
				return null;
			}
		}

		if ($segments !== []) {
			return null;
		}

		return $values;
	}
}
