<?php

namespace Sapling\Http;

use Sapling\Value;

/**
 * PHP's session, with flash values. It starts the first time it's used.
 */
final class Session
{
	private const string FLASH = 'sapling.flash';

	private const string SEEN = 'sapling.seen';

	private bool $started = false;

	/** @var array<string, mixed> */
	private array $flash = [];

	/**
	 * $lifetime is the seconds the cookie and an idle session last, and 0 leaves both to php.ini.
	 */
	public function __construct(private readonly int $lifetime = 0) {}

	public function get(string|int ...$keys): Value
	{
		$this->start();
		return new Value($_SESSION)->get(...$keys);
	}

	/**
	 * A key that's a whole number or has a | in it throws an InvalidArgumentException, since PHP can't save it.
	 */
	public function set(string $key, mixed $value): void
	{
		if (preg_match('/^-?[0-9]+$|\|/D', $key) === 1) {
			throw new \InvalidArgumentException("{$key} can't be a session key");
		}

		$this->start();
		$_SESSION[$key] = $value;
	}

	public function forget(string $key): void
	{
		$this->start();
		unset($_SESSION[$key]);
	}

	/**
	 * A value setFlash() stored during the previous request.
	 */
	public function getFlash(string|int ...$keys): Value
	{
		$this->start();
		return new Value($this->flash)->get(...$keys);
	}

	/**
	 * Stores a value for the next request only.
	 */
	public function setFlash(string $key, mixed $value): void
	{
		$this->start();
		$_SESSION[self::FLASH][$key] = $value;
	}

	/**
	 * Gives the session a new id and keeps its data. Call it after signing someone in.
	 */
	public function regenerate(): void
	{
		$this->start();
		session_regenerate_id(true);
	}

	/**
	 * Ends the session and clears its cookie. The next use starts a new one.
	 */
	public function destroy(): void
	{
		$this->start();
		$_SESSION = [];
		$this->sendCookie('', 1);
		session_destroy();
		$this->started = false;
	}

	private function start(): void
	{
		if ($this->started) {
			return;
		}

		$https = !in_array($_SERVER['HTTPS'] ?? '', ['', 'off'], true);
		// Each proxy in a chain can add its own, as in https,http, and the first is the visitor's.
		$forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0];
		$proxiedHttps = strtolower(trim($forwarded)) === 'https';

		$options = [
			'cookie_httponly' => true,
			'cookie_samesite' => 'Lax',
			'cookie_secure' => $https || $proxiedHttps,
			'use_strict_mode' => true,
		];

		if ($this->lifetime > 0) {
			$options += ['cookie_lifetime' => $this->lifetime, 'gc_maxlifetime' => $this->lifetime];
		}

		if (session_status() !== PHP_SESSION_ACTIVE) {
			session_start($options);
		}

		if ($this->lifetime > 0) {
			$this->renew();
		}

		$this->started = true;
		$this->flash = $_SESSION[self::FLASH] ?? [];
		unset($_SESSION[self::FLASH]);
	}

	private function renew(): void
	{
		// PHP ends an idle session only when its garbage collector runs, and until then reads one of any age.
		$seen = new Value($_SESSION)->get(self::SEEN)->int(time());
		if ($seen < (time() - $this->lifetime)) {
			$_SESSION = [];
			session_regenerate_id(true);
		}

		$_SESSION[self::SEEN] = time();

		if (($_COOKIE[(string) session_name()] ?? null) === session_id()) {
			$this->sendCookie((string) session_id(), time() + $this->lifetime);
		}
	}

	private function sendCookie(string $id, int $expires): void
	{
		$cookie = session_get_cookie_params();
		unset($cookie['lifetime']);
		setcookie((string) session_name(), $id, ['expires' => $expires, ...$cookie]);
	}
}
