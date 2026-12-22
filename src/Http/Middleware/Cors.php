<?php

namespace Sapling\Http\Middleware;

use Sapling\Http\Request;
use Sapling\Http\Response;

/**
 * Lets the sites you list call the app from a browser.
 */
final readonly class Cors
{
	private bool $anyOrigin;

	/**
	 * Origins are exact, such as https://app.example, or ['*'] for any site.
	 *
	 * @param list<string> $origins
	 */
	public function __construct(private array $origins, private bool $allowCredentials = false)
	{
		$this->anyOrigin = in_array('*', $origins, true);
		if ($this->anyOrigin && $allowCredentials) {
			throw new \InvalidArgumentException('Cannot use cors_credentials with cors_origins *');
		}

		foreach ($origins as $origin) {
			if ($origin === '*') {
				continue;
			}

			if (preg_match('#^https?://([a-z0-9.-]+|\[[0-9a-f:]+\])(:[0-9]{1,5})?$#D', $origin) === 1) {
				continue;
			}

			throw new \InvalidArgumentException("cors_origins needs scheme://host[:port] in lowercase, got {$origin}");
		}
	}

	/** @param \Closure(Request): Response $next */
	public function __invoke(Request $request, \Closure $next): Response
	{
		$origin = $request->header('origin')->string();
		$allowed = $this->allowedOrigin($origin);
		$response = $this->preflight($request, $origin, $allowed) ?? $next($request);
		return $this->withCors($response, $allowed);
	}

	private function preflight(Request $request, string $origin, ?string $allowed): ?Response
	{
		$method = $request->header('access-control-request-method')->string();
		if ($origin === '' || $request->method !== 'OPTIONS' || $method === '') {
			return null;
		}

		$vary = 'Access-Control-Request-Method, Access-Control-Request-Headers';
		if ($allowed === null) {
			return new Response('', 403, ['Vary' => $vary]);
		}

		$headers = [
			'Access-Control-Allow-Methods' => $method,
			'Access-Control-Max-Age' => '7200',
			'Vary' => $vary,
		];

		$requested = $request->header('access-control-request-headers')->string();
		if ($requested !== '') {
			$headers['Access-Control-Allow-Headers'] = $requested;
		}

		return new Response('', 204, $headers);
	}

	private function allowedOrigin(string $origin): ?string
	{
		if ($this->anyOrigin) {
			return '*';
		}

		if (in_array($origin, $this->origins, true)) {
			return $origin;
		}

		return null;
	}

	private function withCors(Response $response, ?string $allowed): Response
	{
		if (!$this->anyOrigin) {
			/** @var string|list<string> $vary */
			$vary = $response->header('Vary')->raw ?? [];
			$response = $response->withHeader('Vary', implode(', ', [...((array) $vary), 'Origin']));
		}

		if ($allowed === null) {
			return $response;
		}

		$response = $response->withHeader('Access-Control-Allow-Origin', $allowed);
		if ($this->allowCredentials) {
			$response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
		}

		return $response;
	}
}
