<?php

namespace Sapling\Cli;

/**
 * Stops a command for a usage mistake, printing only the message and exiting with 1.
 */
final class UsageException extends \RuntimeException {}
