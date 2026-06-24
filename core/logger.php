<?php
declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Logger extends Singleton
{
	private const LOGS_DIR = DIR_ROOT . 'logs';

	protected function __construct()
	{
		// create logs directory
		if(!is_dir(self::LOGS_DIR)) @mkdir(self::LOGS_DIR, 0777, true); //silent
		//if(!is_dir(self::LOGS_DIR)) if(!@mkdir(self::LOGS_DIR, 0777, true)) App::Die('Forbidden! Failed to create directory: '.self::LOGS_DIR);
		
		// Errors (E_WARNING, E_NOTICE, ...)
		set_error_handler(function(int $errno, string $errstr, string $errfile, int $errline)
		{
			$type = match($errno) {
				E_ERROR, E_USER_ERROR => 'ERROR',
				E_WARNING, E_USER_WARNING => 'WARNING',
				E_NOTICE, E_USER_NOTICE => 'NOTICE',
				E_DEPRECATED, E_USER_DEPRECATED => 'DEPRECATED',
				default => 'UNKNOWN',
			};

			$error =  sprintf("%s/%s:%d - %s: %s",
				basename(dirname($errfile)),
				basename($errfile),
				$errline,
				$type,
				$errstr
			);

			ob_start();
			debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
			$backtrace = ob_get_clean();

			if(App::Env('APP_DEBUG')) $error .= PHP_EOL . $backtrace;
			else $error .= ' For more information, turn on debug mode.';

			self::Log($error); //to file
			App::Die($error); //to screen
			
			return true; //Don't execute PHP internal error handler
		});

		// Exceptions (throw new Exception)
		set_exception_handler(function(Throwable $e)
		{
			$error =  sprintf("%s/%s:%d - %s: %s",
				basename(dirname($e->getFile())),
				basename($e->getFile()),
				$e->getLine(),
				get_class($e),
				$e->getMessage()
			);

			if(App::Env('APP_DEBUG')) $error .= PHP_EOL . $e->getTraceAsString();
			else $error .= ' For more information, turn on debug mode.';

			self::Log($error); //to file
			App::Die($error); //to screen
		});
	}

	public static function Log(string ...$strings): void
	{
		$message =  sprintf("[%s]\t%s\n\n",
			date('Y-m-d H:i:s'),
			implode(' ', $strings)
		);
		
		$file = self::LOGS_DIR . DIRECTORY_SEPARATOR . date('Y-m-d') . '.log';
		@error_log($message, 3, $file); //default umask 0664
	}

	public static function Error(string ...$strings): void
	{
		self::Log('CRITICAL', ...$strings);
	}

	public static function Alert(string ...$strings): void
	{
		self::Log('WARNING', ...$strings);
	}

	public static function Info(string ...$strings): void
	{
		self::Log('NOTICE', ...$strings);
	}

	public static function Done(string ...$strings): void
	{
		self::Log('SUCCESS', ...$strings);
	}

	public static function Request(): void
	{
		self::Log(Request::GetMethod(), Request::GetURI(), Request::IsPost() ? serialize($_POST) : '');
	}
}

Logger::Initialize();

class_alias('Logger', 'Log');
