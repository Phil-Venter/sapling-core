<?php

use Sapling\Database\Db;
use Sapling\Tests\Fixtures\Filter;
use Sapling\Tests\Fixtures\Priority;

beforeEach(function () {
	$this->dir = tempDir();
	$this->db = Db::sqlite("{$this->dir}/test.db");
	$this->db->run('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT NOT NULL)');
});

test('sqlite() sets its pragmas', function () {
	expect($this->db->value('PRAGMA journal_mode')->string())->toBe('wal');
	expect($this->db->value('PRAGMA synchronous')->int())->toBe(1);
	expect($this->db->value('PRAGMA foreign_keys')->int())->toBe(1);
	expect($this->db->value('PRAGMA busy_timeout')->int())->toBe(5000);
	expect($this->db->value('PRAGMA journal_size_limit')->int())->toBe(67_108_864);
});

test('transaction() on SQLite takes the write lock up front', function () {
	$this->db->run('INSERT INTO notes (body) VALUES (?)', ['first']);
	$other = Db::sqlite("{$this->dir}/test.db");
	$other->pdo->exec('PRAGMA busy_timeout = 0');
	$refused = '';

	$this->db->transaction(function (Db $db) use ($other, &$refused) {
		$db->value('SELECT body FROM notes');

		try {
			$other->run('UPDATE notes SET body = ?', ['other']);
		} catch (PDOException $e) {
			$refused = $e->getMessage();
		}

		$db->run('UPDATE notes SET body = ?', ['mine']);
	});

	expect($refused)->toContain('database is locked');
	expect($other->value('SELECT body FROM notes')->string())->toBe('mine');
});

test('all() and one() read rows as arrays', function () {
	$this->db->run("INSERT INTO notes (body) VALUES ('a'), ('b')");

	expect($this->db->all('SELECT id, body FROM notes ORDER BY id'))->toBe([
		['id' => 1, 'body' => 'a'],
		['id' => 2, 'body' => 'b'],
	]);
	expect($this->db->one('SELECT body FROM notes WHERE id = ?', [2]))->toBe(['body' => 'b']);
});

test('an int or a bool is bound as that type', function () {
	$this->db->run("INSERT INTO notes (body) VALUES ('hello')");
	$types = $this->db->one('SELECT typeof(?) AS int, typeof(?) AS bool, typeof(?) AS string, typeof(?) AS missing', [
		2,
		false,
		'2',
		null,
	]);

	expect($types)->toBe(['int' => 'integer', 'bool' => 'integer', 'string' => 'text', 'missing' => 'null']);
	expect($this->db->value('SELECT count(*) FROM notes WHERE length(body) > ?', [2])->int())->toBe(1);
	expect($this->db->value('SELECT count(*) FROM notes WHERE id = :id', ['id' => 1])->int())->toBe(1);
});

test('a backed enum is bound as its value', function () {
	$row = $this->db->one('SELECT ? AS int, ? AS string', [Priority::High, Filter::Open]);

	expect($row)->toBe(['int' => 1, 'string' => 'open']);
});

test('a float keeps every digit', function () {
	$this->db->run('CREATE TABLE readings (amount REAL)');
	$this->db->run('INSERT INTO readings (amount) VALUES (?)', [1_234_567_890.123_456]);

	expect($this->db->one('SELECT amount FROM readings'))->toBe(['amount' => 1_234_567_890.123_456]);
	expect($this->db->value('SELECT count(*) FROM readings WHERE amount = ?', [1_234_567_890.123_456])->int())->toBe(1);
});

test('transaction() commits the closure\'s writes', function (bool $committed) {
	$id = $this->db->transaction(function (Db $db) use ($committed) {
		$db->run("INSERT INTO notes (body) VALUES ('kept')");

		// MySQL commits by itself after a statement such as CREATE TABLE.
		if ($committed) {
			$db->pdo->commit();
		}

		return $db->lastId();
	});

	expect($id)->toBe('1');
	expect($this->db->value('SELECT body FROM notes')->string())->toBe('kept');
	expect($this->db->pdo->inTransaction())->toBeFalse();
})->with(['a plain transaction' => false, 'a statement that committed by itself' => true]);

test('transaction() rolls back when the closure throws', function () {
	$failing = fn() => $this->db->transaction(function (Db $db) {
		$db->run("INSERT INTO notes (body) VALUES ('lost')");

		throw new RuntimeException('stop');
	});

	expect($failing)->toThrow(RuntimeException::class, 'stop');
	expect($this->db->value('SELECT count(*) FROM notes')->int())->toBe(0);
	expect($this->db->pdo->inTransaction())->toBeFalse();
});
