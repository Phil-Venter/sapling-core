<?php

namespace Sapling\Tests\Fixtures;

use Sapling\Attributes\Middleware;
use Sapling\Attributes\Route;
use Sapling\Http\Response;
use Sapling\Tests\Fixtures\Middleware\Label;

#[Route('GET', '/labelled')]
#[Middleware(new Label('admin'))]
final class Labelled
{
	public function __invoke(): Response
	{
		return Response::text('labelled');
	}
}
