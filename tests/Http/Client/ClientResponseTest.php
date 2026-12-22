<?php

use Sapling\Http\Client\ClientResponse;

test('header() ignores the case of the name', function () {
	$reply = new ClientResponse('', 200, ['Retry-After' => '60']);

	expect($reply->headers)->toBe(['retry-after' => '60']);
	expect($reply->header('Retry-After')->int())->toBe(60);
});
