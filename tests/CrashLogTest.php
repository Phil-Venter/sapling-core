<?php

use Sapling\CrashLog;
use Sapling\Http\HttpException;

test('a line break in a message stays on the first log line', function () {
	$forged = new RuntimeException("boom\nGET /admin failed: nothing to see\r\nhere");

	[, $log] = captureErrorLog(fn() => CrashLog::write('GET /notes', $forged));

	expect(strtok($log[0], "\n"))
		->toContain('GET /notes failed: RuntimeException: boom GET /admin failed: nothing to see  here in ');
});

test('an anonymous class keeps the whole entry', function () {
	$crash = new class('boom') extends RuntimeException {};

	[, $log] = captureErrorLog(fn() => CrashLog::write('GET /notes', $crash));

	expect(strtok($log[0], "\n"))->toContain('RuntimeException@anonymous: boom in ');
});

test('a previous exception follows as the cause, with its trace', function () {
	$refused = new RuntimeException('Connection refused');
	$down = new HttpException(503, 'Billing API is down', previous: $refused);

	[, $log] = captureErrorLog(fn() => CrashLog::write('GET /invoices', $down));

	expect($log)->toHaveCount(1);
	expect($log[0])->toContain('] GET /invoices failed: 503: Billing API is down in ');
	expect($log[0])->toContain("\nCaused by RuntimeException: Connection refused in " . __FILE__ . ':');
	expect(substr_count($log[0], '#0 '))->toBe(2);
});
