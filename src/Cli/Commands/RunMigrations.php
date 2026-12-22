<?php

namespace Sapling\Cli\Commands;

use Sapling\App;
use Sapling\Cli\Console;
use Sapling\Database\Db;
use Sapling\Database\Migrations;

/**
 * Runs the new .sql files in database/migrations.
 */
final readonly class RunMigrations
{
	public const string NAME = 'migrations:run';

	public const string DESCRIPTION = 'Run new database/migrations/*.sql files in name order';

	public const string DIR = 'database/migrations';

	public function __construct(private App $app, private Db $db) {}

	/** @throws \RuntimeException When a migration fails. It's rolled back. */
	public function __invoke(Console $console): int
	{
		$dir = $this->app->path(self::DIR);
		$ran = new Migrations($this->db, $dir)->run();

		foreach ($ran as $name) {
			$console->line("Migrated {$name}");
		}

		if ($ran === []) {
			$console->line('Nothing to migrate.');
		}

		return Console::SUCCESS;
	}
}
