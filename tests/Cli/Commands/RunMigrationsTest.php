<?php

use Sapling\App;
use Sapling\Cli\Commands\RunMigrations;
use Sapling\Database\Db;

beforeEach(function () {
	$this->dir = tempDir();
	mkdir("{$this->dir}/database/migrations", recursive: true);
	$this->app = new App($this->dir);
	$this->app->container->set(Db::class, fn() => Db::sqlite("{$this->dir}/test.db"));
	$this->app->commands->add('migrations:run', RunMigrations::class);
	$this->migration = fn(string $name, string $sql) => file_put_contents(
		"{$this->dir}/database/migrations/{$name}",
		$sql,
	);
});

test('migrations:run prints each file it ran', function () {
	($this->migration)('001_notes.sql', 'CREATE TABLE notes (id INTEGER PRIMARY KEY);');
	($this->migration)('002_tags.sql', 'CREATE TABLE tags (id INTEGER PRIMARY KEY);');

	expect(runInApp($this->app, 'migrations:run'))->toBe([0, "Migrated 001_notes.sql\nMigrated 002_tags.sql\n"]);
});

test('migrations:run exits with 1 when a migration fails', function () {
	($this->migration)('001_broken.sql', 'THIS IS NOT SQL;');

	expect(runInApp($this->app, 'migrations:run'))->toBe([1, '']);
});

test('migrations:run says when there is nothing to run', function () {
	expect(runInApp($this->app, 'migrations:run'))->toBe([0, "Nothing to migrate.\n"]);
});
