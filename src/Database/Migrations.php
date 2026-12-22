<?php

namespace Sapling\Database;

use Sapling\Value;

/**
 * Runs a folder of .sql files on a database, in name order, and records each in its migrations table.
 */
final readonly class Migrations
{
	private const string CREATE_TABLE = <<<SQL
			CREATE TABLE IF NOT EXISTS migrations (
				name VARCHAR(255) PRIMARY KEY,
				ran_at VARCHAR(19) NOT NULL
			)
		SQL;

	public function __construct(private Db $db, private string $dir) {}

	/**
	 * Runs the pending files, each in a transaction, and returns their names. An empty file stays pending.
	 *
	 * @return list<string>
	 * @throws \RuntimeException When a file fails. It's rolled back, and the files before it stay recorded.
	 */
	public function run(): array
	{
		// SQLite ignores foreign_keys inside a transaction.
		$sqlite = $this->db->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
		$foreignKeys = $sqlite && $this->db->value('PRAGMA foreign_keys')->int() === 1;

		if ($foreignKeys) {
			$this->db->run('PRAGMA foreign_keys = OFF');
		}

		$ran = [];

		try {
			foreach ($this->all() as $name => $ranAt) {
				if ($ranAt !== null) {
					continue;
				}

				$sql = (string) file_get_contents("{$this->dir}/{$name}");
				if (trim($sql) === '') {
					continue;
				}

				$this->apply($name, $sql, $foreignKeys);
				$ran[] = $name;
			}
		} finally {
			if ($foreignKeys) {
				$this->db->run('PRAGMA foreign_keys = ON');
			}
		}

		return $ran;
	}

	/**
	 * Every file in name order, with the UTC time it ran, or null while it's pending.
	 *
	 * @return array<string, ?string>
	 * @throws \PDOException When the migrations table can't be created or read.
	 */
	public function all(): array
	{
		$this->db->run(self::CREATE_TABLE);
		// glob() reads a [ in the folder's path as a pattern.
		$dir = str_replace('[', '[[]', $this->dir);
		$files = glob("{$dir}/*.sql");
		$rows = $this->db->all('SELECT name, ran_at FROM migrations');
		/** @var array<string, string> $ran */
		$ran = array_column($rows, 'ran_at', 'name');
		$all = [];

		foreach ($files as $file) {
			$name = basename($file);
			$all[$name] = $ran[$name] ?? null;
		}

		return $all;
	}

	/** @throws \RuntimeException */
	private function apply(string $name, string $sql, bool $foreignKeys): void
	{
		$migrate = /** @throws \PDOException|\RuntimeException */ function () use ($name, $sql, $foreignKeys): void {
			$this->db->pdo->exec($sql);

			if ($foreignKeys) {
				$this->checkForeignKeys($name);
			}

			$this->db->run('INSERT INTO migrations (name, ran_at) VALUES (?, ?)', [$name, gmdate('Y-m-d H:i:s')]);
		};

		try {
			$this->db->transaction($migrate);
		} catch (\PDOException $e) {
			throw new \RuntimeException("{$name} failed: {$e->getMessage()}", 0, $e);
		}
	}

	/** @throws \PDOException|\RuntimeException */
	private function checkForeignKeys(string $name): void
	{
		$broken = $this->db->one('PRAGMA foreign_key_check');
		if ($broken === null) {
			return;
		}

		$check = new Value($broken);
		$table = $check->get('table')->string();
		$parent = $check->get('parent')->string();
		throw new \RuntimeException("{$name} rolled back: a row in {$table} points at a missing row in {$parent}");
	}
}
