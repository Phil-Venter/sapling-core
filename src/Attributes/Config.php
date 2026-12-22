<?php

namespace Sapling\Attributes;

/**
 * Fills a constructor parameter from config, as in #[Config('app_key')]. A missing key uses the parameter's default.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Config
{
	public function __construct(public string $key) {}
}
