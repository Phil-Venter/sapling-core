<?php

namespace Sapling;

/**
 * Renders plain PHP templates, with partials and components.
 */
final class Template
{
	/** @var array<string, mixed> */
	private array $shared = [];

	/** @var list<array{kind: 'slot'|'component', name: string, data: array<string, mixed>, slots: array<string, mixed>}> */
	private array $open = [];

	/** @var array<string, mixed> */
	private array $slots = [];

	/**
	 * Templates are $dir/{name}.{$suffix}, such as views/notes.tmpl.php.
	 */
	public function __construct(private readonly string $dir, private readonly string $suffix = 'tmpl.php') {}

	/**
	 * Inside a template, it returns a partial to print, as in <?= $this->render('_nav') ?>.
	 *
	 * @param array<string, mixed> $data
	 * @throws \RuntimeException When the template file is missing.
	 * @throws \Throwable Anything the template throws.
	 */
	public function render(string $template, array $data = []): string
	{
		return $this->capture($template, $data, []);
	}

	/**
	 * Starts a component, as in component('_card', ['title' => 'Notes']). What's printed until end() is its default slot.
	 *
	 * @param array<string, mixed> $data
	 */
	public function component(string $template, array $data = []): void
	{
		$this->open[] = ['kind' => 'component', 'name' => $template, 'data' => $data, 'slots' => []];
		ob_start();
	}

	/**
	 * Sets a named slot of the component it's in, as in slot('title', 'Notes'), or starts one that end() closes, as in slot('footer').
	 */
	public function slot(string $name, mixed $content = null): void
	{
		$component = $this->openComponent();
		if (func_num_args() === 1) {
			$this->open[] = ['kind' => 'slot', 'name' => $name, 'data' => [], 'slots' => []];
			ob_start();
			return;
		}

		$this->open[$component]['slots'][$name] = $content;
	}

	/**
	 * Closes the last slot() or component(). Closing a component prints it.
	 *
	 * @throws \RuntimeException When a component's template file is missing.
	 * @throws \Throwable Anything a component's template throws.
	 */
	public function end(): void
	{
		$open = array_pop($this->open);
		if ($open === null) {
			throw new \LogicException('end() without an open slot() or component()');
		}

		$content = (string) ob_get_clean();
		// A capture of only whitespace leaves the slot unset, so yield()'s default applies.
		$blank = trim($content) === '';

		if ($open['kind'] === 'slot') {
			if (!$blank) {
				$component = $this->openComponent();
				$this->open[$component]['slots'][$open['name']] = $content;
			}

			return;
		}

		$slots = $open['slots'];
		if (!$blank) {
			$slots += ['' => $content];
		}

		echo $this->capture($open['name'], $open['data'], $slots);
	}

	/**
	 * A slot of the component being rendered, or $default when it wasn't set or captured only whitespace. yield() is the default slot, and yield('title') a named one.
	 */
	public function yield(string $name = '', mixed $default = null): mixed
	{
		return $this->slots[$name] ?? $default;
	}

	/**
	 * Makes a value available to every template rendered after this.
	 */
	public function share(string $key, mixed $value): void
	{
		$this->shared[$key] = $value;
	}

	/**
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $slots
	 * @throws \RuntimeException
	 */
	private function capture(string $template, array $data, array $slots): string
	{
		$level = ob_get_level();
		$open = $this->open;
		$outer = $this->slots;
		// An empty list stops a partial reaching its caller's component.
		$this->open = [];
		$this->slots = $slots;

		ob_start();
		try {
			$this->build($template, $data + $this->shared);
			$unclosed = $this->open[0] ?? null;
			if ($unclosed !== null) {
				$kind = ucfirst($unclosed['kind']);
				throw new \LogicException("{$kind} {$unclosed['name']} in {$template} has no end()");
			}

			return (string) ob_get_clean();
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}

			$this->open = $open;
			$this->slots = $outer;
		}
	}

	/**
	 * @param array<string, mixed> $__data
	 * @throws \RuntimeException
	 */
	private function build(string $__template, array $__data): void
	{
		$__file = "{$this->dir}/{$__template}.{$this->suffix}";
		if (!is_file($__file)) {
			throw new \RuntimeException("Template not found: {$__file}");
		}

		extract($__data, EXTR_SKIP);
		require $__file;
	}

	private function openComponent(): int
	{
		foreach (array_reverse($this->open, true) as $index => $open) {
			if ($open['kind'] === 'component') {
				return $index;
			}
		}

		throw new \LogicException('slot() outside a component()');
	}
}
