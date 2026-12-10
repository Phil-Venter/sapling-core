<?php

namespace Sapling\Tests\Fixtures\Scan\Http;

use Sapling\Attributes\Route;
use Sapling\Http\Response;
use Sapling\Tests\Fixtures\Priority;

#[Route('POST', '/jobs')]
final class Accepted
{
	public function __invoke(): Response
	{
		return new Response('', 202, ['Location' => '/jobs/1', 'Retry-After' => 5, 'X-Priority' => Priority::High]);
	}
}
