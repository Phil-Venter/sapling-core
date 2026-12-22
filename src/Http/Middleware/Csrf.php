<?php

namespace Sapling\Http\Middleware;

use Sapling\Http\HttpException;
use Sapling\Http\Request;
use Sapling\Http\Response;

/**
 * Refuses writes a browser sends from another site, going by Sec-Fetch-Site, or Origin in older browsers.
 */
final readonly class Csrf
{
	private const array WRITES = ['POST', 'PUT', 'PATCH', 'DELETE'];

	/**
	 * Other sites that can send writes, such as https://app.example.
	 *
	 * @param list<string> $trustedOrigins
	 */
	public function __construct(private array $trustedOrigins = []) {}

	/**
	 * @param \Closure(Request): Response $next
	 * @throws HttpException 403 for a write from another site.
	 */
	public function __invoke(Request $request, \Closure $next): Response
	{
		if (!in_array($request->method, self::WRITES, true) || $this->allowed($request)) {
			return $next($request);
		}

		throw new HttpException(403, 'Cross-site request refused');
	}

	private function allowed(Request $request): bool
	{
		$origin = $request->header('origin')->string();
		if ($origin !== '' && in_array($origin, $this->trustedOrigins, true)) {
			return true;
		}

		$site = $request->header('sec-fetch-site')->string();
		if ($site !== '') {
			return $site === 'same-origin' || $site === 'none';
		}

		if ($origin === '') {
			return $request->cookie((string) session_name())->raw === null;
		}

		return strcasecmp($this->host($origin), $request->header('host')->string()) === 0;
	}

	private function host(string $origin): string
	{
		$host = parse_url($origin, PHP_URL_HOST);
		if (!is_string($host)) {
			return '';
		}

		$port = parse_url($origin, PHP_URL_PORT);
		if (!is_int($port)) {
			return $host;
		}

		return "{$host}:{$port}";
	}
}
