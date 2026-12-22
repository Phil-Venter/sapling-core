<?php

namespace Sapling\Attributes;

/**
 * Runs middleware around this class's routes. Repeat it for more, outermost first.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Middleware
{
	/**
	 * A class name the container builds, or an object you build, as in #[Middleware(new CacheFor(300))].
	 *
	 * @param class-string|object $middleware
	 */
	public function __construct(public string|object $middleware) {}
}
