<?php

namespace Sapling\Cli;

use Sapling\Value;

/**
 * A command's arguments, options and flags, and its output.
 */
final readonly class Console
{
	public const int SUCCESS = 0;

	public const int FAILURE = 1;

	public string $command;

	/** @var list<string> */
	public array $args;

	/** @var array<string, string> */
	public array $options;

	/** @var array<string, true> */
	public array $flags;

	/**
	 * --name=value is an option and --name is a flag, with one dash or two. The first other word is the command and the rest are arguments, as are a lone -, a number such as -5 and every word after --.
	 *
	 * @param list<string> $argv
	 */
	public function __construct(array $argv)
	{
		$args = [];
		$options = [];
		$flags = [];
		$words = array_slice($argv, 1);
		$literal = [];
		$end = array_search('--', $words, true);

		if ($end !== false) {
			$literal = array_slice($words, $end + 1);
			$words = array_slice($words, 0, $end);
		}

		foreach ($words as $word) {
			if (!str_starts_with($word, '-') || $word === '-' || is_numeric($word)) {
				$args[] = $word;
				continue;
			}

			$name = ltrim($word, '-');
			$equals = strpos($name, '=');

			if ($equals === false) {
				$flags[$name] = true;
				continue;
			}

			$options[substr($name, 0, $equals)] = substr($name, $equals + 1);
		}

		$this->command = array_shift($args) ?? '';
		$this->args = [...$args, ...$literal];
		$this->options = $options;
		$this->flags = $flags;
	}

	/**
	 * The argument at $index, counting from 0 after the command.
	 */
	public function arg(int $index): Value
	{
		return new Value($this->args[$index] ?? null);
	}

	/**
	 * The value of --name=value.
	 *
	 * @throws UsageException When --name was given without =value, as in --days 7.
	 */
	public function option(string $name): Value
	{
		if (array_key_exists($name, $this->flags)) {
			throw new UsageException("--{$name} needs a value, written --{$name}=value");
		}

		return new Value($this->options[$name] ?? null);
	}

	/**
	 * Whether --name was given.
	 *
	 * @throws UsageException When it was given a value, as in --force=yes.
	 */
	public function flag(string $name): bool
	{
		if (array_key_exists($name, $this->options)) {
			throw new UsageException("--{$name} is a flag and takes no value");
		}

		return array_key_exists($name, $this->flags);
	}

	public function line(string $text = ''): void
	{
		echo $text, PHP_EOL;
	}

	/**
	 * Prints a line to standard error.
	 */
	public function error(string $text): void
	{
		fwrite(STDERR, $text . PHP_EOL);
	}

	/**
	 * Prints rows as columns, lined up and two spaces apart. A backed enum prints its value. An empty row prints a blank line.
	 *
	 * @param list<list<string|int|float|\Stringable|\BackedEnum|null>> $rows
	 */
	public function table(array $rows): void
	{
		$table = [];
		$widths = [];
		foreach ($rows as $row) {
			$cells = [];
			foreach ($row as $column => $cell) {
				if ($cell instanceof \BackedEnum) {
					$cell = $cell->value;
				}

				$cells[$column] = "{$cell}";
				$widths[$column] = max($widths[$column] ?? 0, (int) preg_match_all('/./su', $cells[$column]));
			}

			$table[] = $cells;
		}

		foreach ($table as $cells) {
			$padded = [];
			foreach ($cells as $column => $cell) {
				$padding = $widths[$column] - (int) preg_match_all('/./su', $cell);
				$padded[] = $cell . str_repeat(' ', $padding);
			}

			$this->line(rtrim(implode('  ', $padded)));
		}
	}
}
