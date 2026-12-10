<?php

namespace Sapling\Attributes;

/**
 * Runs middleware around this class's routes. Repeat it for more, with the first one outermost.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Middleware
{
	/**
	 * A class name is built by the container. An object, as in #[Middleware(new CacheFor(300))], is built when the class is registered, so its constructor can't ask the container for anything.
	 *
	 * @param class-string|object $middleware
	 */
	public function __construct(public string|object $middleware) {}
}
