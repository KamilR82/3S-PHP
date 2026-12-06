<?php

declare(strict_types = 1);

const FRAMEWORK = '3S PHP Framework'; //Framework name
const DEVELOPER_MODE = false; //hard debug

if(!defined('CONFIG')) define('CONFIG', 'config.php'); //supported config file types: .php .env .ini

//DEFAULT VALUES
define('APP_DEBUG', true); //DEVELOPMENT OR PRODUCTION
define('APP_NAME', FRAMEWORK); //etc. Company / Information System
define('APP_TIMEZONE', date_default_timezone_get()); //timezone used by all date/time functions (default from server time zone)
define('APP_ENCODING', 'UTF-8'); //UTF-8 = 1-4 bytes
define('APP_BUFFERING', false); //output buffering
define('APP_ERROR_CODE', null); //null=default or 200=Success

define('COOKIE_PATH', '/'); //Path on the domain where the cookie will work. Use a single slash ('/') for all paths on the domain. Use empty ('') for current path.
define('COOKIE_DOMAIN', ''); //Cookie domain, for example 'www.php.net'. To make cookies visible on all subdomains then the domain must be prefixed with a dot like '.php.net'.
define('COOKIE_SECURE', true); //If true cookie will only be sent over secure connections.
define('COOKIE_HTTPONLY', true); //This means that the cookie won't be accessible by scripting languages, such as JavaScript. (this reduce identity theft through XSS attacks)
define('COOKIE_EXPIRES', 31536000); //lifetime of the cookie on the client side. 0 = until the browser is closed (31536000 = 1 year)

define('SESSION_PATH', '/'); //Path on the domain where the cookie will work. Use a single slash ('/') for all paths on the domain. Use empty ('') for current path.
define('SESSION_DOMAIN', ''); //Cookie domain, for example 'www.php.net'. To make cookies visible on all subdomains then the domain must be prefixed with a dot like '.php.net'.
define('SESSION_SECURE', true); //If true cookie will only be sent over secure connections.
define('SESSION_HTTPONLY', true); //This means that the cookie won't be accessible by scripting languages, such as JavaScript. (this reduce identity theft through XSS attacks)
define('SESSION_LIFETIME', 600); //lifetime of the session

define('GC_MINLIFETIME', 600); //minimal lifetime of the session on the server side
define('GC_DIVISOR', defined('APP_DEBUG') ? 1 : 100); //chance of garbage collection routine is started (1 = 100%; 100 = 1%)

//SERVER CONSTANTS
define('DOMAIN', $_SERVER['SERVER_NAME']); //defined in server config (without port)
define('DIR_ROOT', $_SERVER['DOCUMENT_ROOT'] . '/'); //absolute server path defined in server config /data/0/4/01234567-aaaa-0000-bbbb-123456789abc/[domain.com]/sub/[subdomain]/

define('PATHFILE', $_SERVER['SCRIPT_FILENAME']); //absolute server path of the script with executing script filename
define('DIR_WORK', dirname(PATHFILE)); //absolute server path

define('PATHFILE_WEB', $_SERVER['SCRIPT_NAME']); //relative web path with executing script filename (without query string)
define('DIR_WORK_WEB', dirname(PATHFILE_WEB)); //relative web path /dir1/dir2/dir3/dir4

define('FILENAME', basename(PATHFILE_WEB)); //currently executing script filename (without query string)
define('QUERY_STRING', $_SERVER['QUERY_STRING'] ?? ''); //without '?'

//Parent Singleton Class
interface iSingleton
{
	public static function Initialize(...$args): static;
	public static function Instance(): ?static;
}

/** @phpstan-consistent-constructor */
abstract class Singleton implements iSingleton
{
	/** @var array<string, Singleton> $instances */
	private static array $instances = []; // array where each subclass of the Singleton stores its own instance

	protected function __construct() { } // private to prevent direct construction calls with the `new` operator.

	protected function __clone() { } // singletons should not be cloneable

	/** @return noreturn */
	public function __wakeup(): never 
	{
		throw new \Exception('Cannot unserialize singleton'); // Singletons should not be restorable from strings
	}

	/** @return noreturn */
	public function __unserialize(array $data): never // If both __unserialize() and __wakeup() are defined in the same object, only __unserialize() will be called and __wakeup() will be ignored. 
	{
		throw new \Exception('Cannot unserialize singleton');
	}

	//{class}::{method} if not exists
	//is_callable([__CLASS__, 'method_name']) also triggers this function
	//method_exists(__CLASS__, 'method_name') not triggers this function
	public static function __callStatic(string $name, array $arguments): mixed //not never because not final
	{
		throw new \BadMethodCallException("Unknown method: {$name}");
	}

	final public static function Initialize(...$args): static
	{
		$subclass = static::class; //the "static" keyword means "the name of the current class"
		if(!isset(self::$instances[$subclass])) self::$instances[$subclass] = new static(...$args); //create instance of subclass
		return self::$instances[$subclass];
	}

	final public static function Instance(): ?static
	{
		return self::$instances[static::class] ?? null;
	}
}

//Application Main Class
final class App extends Singleton
{
	/** @var array<string, mixed> $config */
	private static array $config = [];
	private static float $time = 0;
	private static bool $terminated = false;
	private static ?string $token = null;

	protected function __construct() {
		spl_autoload_register([self::class, 'Autoload']); //autoloader for: enum, class, interface, trait
		self::Time(); //set start time
		Logger::Initialize(); //init error handler
		Response::Initialize(); //init response class
		self::Protect(__FILE__); //prevent self-triggering
		if(version_compare(PHP_VERSION, '8.4.0') < 0) self::Die('Need PHP version 8.4.0+ Current version: '.PHP_VERSION); //PHP version check
		self::Config(CONFIG, true); //load default config
		if(self::Env('APP_HTTPS_ONLY') && !Request::IsSecured()) Response::Redirect('https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], Response_Code::Moved); //redirect HTTP to HTTPS permanently
		if(self::Env('APP_DEBUG')) clearstatcache(); //clears file status cache
		if(!self::IsSession()) self::Die('Session ID missing! Cookies disabled?'); //check session
	}

	public static function Time(): float {
		$now = microtime(true); //hrtime(true) / 1e9;
		return round($now - (self::$time ?: self::$time = $now), 5);
	}

	public static function Die(string $message = '', Response_Code $code = Response_Code::Server_Error): never {
		self::$terminated = true;
		Response::BSoD($message, $code);
	}

	public static function Terminated(): bool {
		return self::$terminated;
	}

	public static function GetCaller(): ?array {
		$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS); //arguments not needed
		return $trace[count($trace) - 1] ?? null; //array_last($trace); //PHP 8.5
	}

	public static function GetCallerStr(): string {
		$root = self::GetCaller();
		if($root)
		{
			$filename = basename($root['file'] ?? '<class destroy>');
			if(isset($root['line'])) $filename .= ':' . $root['line'];
			return $filename;
		}
		return '';
	}

	public static function IsPage(string $url = '', bool $params = false): bool
	{
		if ($url === '') $url = PATHFILE_WEB . ($params && QUERY_STRING !== '' ? '?' . QUERY_STRING : '');

		$parts = parse_url($url);
		if ($parts === false || !isset($parts['path'])) return false;

		$host = $parts['host'] ?? null;
		$path = $parts['path'];

		if ($path !== PATHFILE_WEB) return false;
		if ($host !== null && strcasecmp($host, DOMAIN) !== 0) return false;

		if (!$params) return true;

		parse_str($parts['query'] ?? '', $urlParams);
		parse_str(QUERY_STRING, $curParams);

		return $urlParams == $curParams;
	}

	public static function Protect(string $file): void //App::Protect(__FILE__); always!!!
	{
		$scriptPath = realpath(PATHFILE);
		$filePath = realpath($file);

		if ($scriptPath === false || $filePath === false) return;
		if ($filePath === $scriptPath) self::Die('Forbidden!', Response_Code::Forbidden);
	}

	public static function Reload(bool $remove_params = false): void {
		Response::Redirect(Request::GetURI($remove_params));
	}

	public static function Redirect(string $page = '', bool $root = false, bool $force = false, bool $params = true): void
	{
		$url = Request::GetProtocol() . DOMAIN . ($root ? '' : DIR_WORK_WEB) . $page;
		if ($force || !self::IsPage($url, $params)) Response::Redirect($url);
	}

	public static function Load(string $file, string $dir = '', bool $silent = false): ?array {
		if(!FS::Lookup($file, $dir)) {
			if($silent) return null;
			throw new \InvalidArgumentException('Loading error. File not found: ' . $file);
		}

		switch(strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
			case 'php';
				$file = require($file); //in file: return array()
				break;
			case 'json';
				$file = file_get_contents($file);
				if($file !== false) {
					$file = json_decode($file, associative: true, flags: JSON_THROW_ON_ERROR);
				}
				break;
			case 'env';
				$file = file_get_contents($file);
				if($file !== false) {
					$file = preg_replace('/^\s?#.+$/m', '', $file); //remove comments (lines starting with #)
					$file = parse_ini_string($file, scanner_mode: INI_SCANNER_TYPED);
				}
				break;
			case 'ini';
				$file = parse_ini_file($file, scanner_mode: INI_SCANNER_TYPED); //ignore sections
				break;
			default:
				throw new \InvalidArgumentException('Loading error. Unsupported MediaType: ' . self::$file);
		}
		return is_array($file) ? $file : null;
	}

	public static function Config(string $file, bool $silent = false): void {
		$file = self::Load($file, '', $silent); //get data from config file
		if($file) self::$config = array_merge(self::$config, $file); //merge config data

		//setup app
		error_reporting(self::Env('APP_DEBUG') ? E_ALL : 0);
		date_default_timezone_set(self::Env('APP_TIMEZONE'));
		mb_internal_encoding(self::Env('APP_ENCODING'));

		//output buffering
		if(self::Env('APP_BUFFERING')) {
			if(ob_get_level() === 0) ob_start(); //turn on output buffering
		} else Response::Reset(); //clear output buffer & turn off output buffering

		//session
		$lifetime = self::Env('SESSION_LIFETIME'); //seconds

		if(session_status() !== PHP_SESSION_ACTIVE) {
			session_start([
				// Session management
				'use_strict_mode' => true, //does not accept uninitialized session IDs
				'use_only_cookies' => true, //prevents attacks that involve passing session IDs in URLs
				// Cookie management
				'cookie_samesite' => 'Lax',
				'cookie_path' => self::Env('SESSION_PATH'),
				'cookie_domain' => self::Env('SESSION_DOMAIN'),
				'cookie_secure' => self::Env('SESSION_SECURE'),
				'cookie_httponly' => self::Env('SESSION_HTTPONLY'),
				'cookie_lifetime' => $lifetime, //relative seconds (client side)
				// Session timeout
				'gc_maxlifetime' => $lifetime > GC_MINLIFETIME ? $lifetime : GC_MINLIFETIME, //relative seconds (server side)
				'gc_divisor' => GC_DIVISOR, //chance of garbage collection routine is started
			]);
		} else {
			//change the session expiry every time the user visits the site
			setcookie(session_name(), session_id(), [
				'samesite' => 'Lax',
				'path' => self::Env('SESSION_PATH'),
				'domain' => self::Env('SESSION_DOMAIN'),
				'secure' => self::Env('SESSION_SECURE'),
				'httponly' => self::Env('SESSION_HTTPONLY'),
				'expires' => $lifetime > 0 ? time() + $lifetime : 0, //absolute time
			]);
		}
	}

	public static function Env(string $name, string|int|float|bool|null $default = null): string|int|float|bool|null {
		return self::$config[$name] ?? (defined($name) ? constant($name) : $default); //1: from config file; 2: from predefined constant 3: from $default
	}

	public static function GetToken(): string {
		if(self::$token === null) self::$token = bin2hex(random_bytes(32)); //32x2=64 hex chars
		return self::$token;
	}

	public static function SetSession(?string $key = null, ?string $value = null): void {
		if(is_null($value)) unset($_SESSION[$key]);
		else $_SESSION[$key] = $value;
	}

	public static function IsSession(?string $key = null): bool
	{
		if(Str::IsEmpty($key)) return session_id() !== false;
		else return isset($_SESSION[$key]);
	}

	public static function GetSession(?string $key = null): ?string {
		if(Str::IsEmpty($key)) return session_id() ?: null; //get current session or null
		else return $_SESSION[$key] ?? null;
	}

	public static function RemSession(?string $key = null): void {
		if(is_null($key))
		{
			session_unset(); //free all session local variables, but session id will not be destroy (like $_SESSION=[];)
			session_regenerate_id(true); //reset session id to avoid session fixation
			session_destroy(); //destroy all data registered to a session in storage
		}
		else unset($_SESSION[$key]);
	}

	public static function SetCookie(string $key, ?string $value = null): bool {
		$expires = self::Env('COOKIE_EXPIRES');

		return setcookie($key, $value ?? '', [
			'samesite' => self::Env('COOKIE_SAMESITE'),
			'path' => self::Env('COOKIE_PATH'),
			'domain' => self::Env('COOKIE_DOMAIN'),
			'secure' => self::Env('COOKIE_SECURE'),
			'httponly' => self::Env('COOKIE_HTTPONLY'),
			'expires' => $value !== null ? ($expires > 0 ? time() + $expires : 0) : time() - 3600,
		]);
	}

	public static function IsCookie(string $key): bool {
		return isset($_COOKIE[$key]);
	}

	public static function GetCookie(string $key): ?string {
		return $_COOKIE[$key] ?? null;
	}

	public static function Autoload(string $class): void {
		$file = __DIR__ . '/' . strtolower(strtok($class, '_')) . '.php';
		if(file_exists($file)) require_once($file);
		else throw new \BadMethodCallException("Autoloading class `{$class}` error. File `{$file}` not found."); //class, trait or enum
	}

	public function __destruct() {
		spl_autoload_unregister([self::class, 'Autoload']);
	}
}

App::Initialize(); //init core
