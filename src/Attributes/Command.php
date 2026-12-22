<?php

namespace Sapling\Attributes;

/**
 * Makes the class a command, as in #[Command('notes:prune', 'Delete notes older than --days=30', ['days'])].
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Command
{
	/**
	 * $options lists the options and flags the command takes. Any other is refused.
	 *
	 * @param list<string> $options
	 */
	public function __construct(public string $name, public string $description = '', public array $options = []) {}
}
