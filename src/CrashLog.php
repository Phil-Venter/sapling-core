<?php

namespace Sapling;

use Sapling\Http\HttpException;

/**
 * Writes a crash or a 5xx HttpException to PHP's error log, with its stack trace and the exceptions that caused it.
 *
 * @internal
 */
final class CrashLog
{
	public static function write(string $what, \Throwable $e): void
	{
		$causes = [];
		for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
			$kind = $cause instanceof HttpException ? $cause->status : get_debug_type($cause);
			$message = str_replace(["\r", "\n"], ' ', $cause->getMessage());
			$causes[] = "{$kind}: {$message} in {$cause->getFile()}:{$cause->getLine()}\n{$cause->getTraceAsString()}";
		}

		error_log("{$what} failed: " . implode("\nCaused by ", $causes));
	}
}
