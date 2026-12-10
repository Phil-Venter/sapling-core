<?php

namespace Sapling\Tests\Fixtures\Middleware;

use Closure;
use Sapling\Http\Request;
use Sapling\Http\Response;

final readonly class Label
{
	public function __construct(private string $label) {}

	public function __invoke(Request $request, Closure $next): Response
	{
		return $next($request)->withHeader('X-Label', $this->label);
	}
}
