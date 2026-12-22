<?php

namespace Sapling\Tests\Fixtures\Container;

use Sapling\Container;

final class Nest
{
	public function __construct(Container $container)
	{
		$container->get(Egg::class);
	}
}
