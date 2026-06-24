<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class DB extends PDO
{
	public function __construct(
		string $dsn,
		?string $username = null,
		?string $password = null,
		array $options = [],
	) {
		$options = [
			PDO::ATTR_EMULATE_PREPARES => true, //Mode: false=strict, true=loose. Only available for the OCI, Firebird, and MySQL drivers
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		] + $options;
		$options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
		$options[PDO::ATTR_PERSISTENT] = false; // custom PDOStatement cannot be used with persistent connections
	
		parent::__construct($dsn, $username, $password, $options);
		$this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [DBStatement::class]); // custom PDOStatement
	}

	public static function Open(string $preset = '', array $options = []): self {
		if($preset === '') $preset = 'DB_';
		else $preset = 'DB_' . strtoupper($preset) . '_';

		$driver = App::Env($preset . 'DRIVER', 'mysql');
		$host = App::Env($preset . 'HOST', 'localhost');
		$port = App::Env($preset . 'PORT', 3306);

		$username = App::Env($preset . 'USERNAME', '');
		$password = App::Env($preset . 'PASSWORD', '');
		$database = App::Env($preset . 'DATABASE', '');

		return match(strtolower($driver)) {
			'mysql' => self::MySql(host: $host, port: $port, username: $username, password: $password, database: $database, options: $options),
			'pgsql', 'postgres' => self::PgSql(host: $host, port: $port, username: $username, password: $password, database: $database, options: $options),
			'sqlsrv' => self::SqlSrv(host: $host, port: $port, username: $username, password: $password, database: $database, options: $options),
			'dblib' => self::DBLib(host: $host, port: $port, username: $username, password: $password, database: $database, options: $options),
			default => throw new \InvalidArgumentException("Unsupported database driver: " . $driver)
		};
	}

	public static function MySql(
		string $host,
		string $database,
		string $username,
		string $password,
		int $port = 3306,
		string $charset = 'utf8mb4',
		array $options = [],
	): self {
		return new self(
			dsn: sprintf(
				'mysql:host=%s;port=%d;dbname=%s;charset=%s',
				$host,
				$port,
				$database,
				$charset,
			),
			username: $username,
			password: $password,
			options: $options,
		);
	}

	public static function PgSql( //Postgres
		string $host,
		string $database,
		string $username,
		string $password,
		int $port = 5432,
		array $options = [],
	): self {
		return new self(
			dsn: sprintf(
				'pgsql:host=%s;port=%d;dbname=%s',
				$host,
				$port,
				$database,
			),
			username: $username,
			password: $password,
			options: $options,
		);
	}

	public static function SqlSrv(
		string $host,
		string $database,
		string $username,
		string $password,
		?int $port = 1433,
		array $options = [],
	): self {
		return new self(
			dsn: sprintf(
				'sqlsrv:Server=%s%s;Database=%s',
				$host,
				$port !== null ? ',' . $port : '',
				$database,
			),
			username: $username,
			password: $password,
			options: $options
		);
	}

	public static function DBLib(
		string $host,
		string $database,
		string $username,
		string $password,
		?int $port = 1433,
		array $options = [],
	): self {
		return new self(
			dsn: sprintf(
				'dblib:host=%s%s;dbname=%s',
				$host,
				$port !== null ? ':' . $port : '',
				$database,
			),
			username: $username,
			password: $password,
			options: $options
		);
	}

	// shortcut for prepare + bind_param + execute
	public function execute_query(string $query, ?array $params = null): PDOStatement|false {
		$stmt = $this->prepare($query, [PDO::ATTR_CURSOR => PDO::CURSOR_FWDONLY]);
		if($stmt !== false) {
			$stmt->setFetchMode(PDO::FETCH_ASSOC); //recordset is returned as an associative array 
			$stmt->execute($params);
		}
		return $stmt;
	}
}

final class DBStatement extends PDOStatement
{
	private const SQL_STATE = [
		'00' => 'Success',
		'01' => 'Warning',
		'02' => 'No data',

		// === CONNECTION ===
		'08'	=> 'Connection exception',
		'08001' => 'Unable to connect to data source',
		'08003' => 'Connection does not exist',
		'08004' => 'Connection rejected',

		// === DATA ERRORS ===
		'22' => 'Data exception',
		'22001' => 'String data right truncation', //Value too long
		'22003' => 'Numeric value out of range',
		'22007' => 'Invalid datetime format', //Invalid datetime
		'22012' => 'Division by zero',
		'22018' => 'Invalid character value',

		// === CONSTRAINTS ===
		'23' => 'Integrity constraint violation', //Duplicate / FK violation
		'23001' => 'Restrict violation',
		'23502' => 'Not null violation',
		'23503' => 'Foreign key violation',
		'23505' => 'Unique violation',

		// === AUTH ===
		'28' => 'Invalid authorization',

		// === TRANSACTION ===
		'40' => 'Transaction rollback',
		'40001' => 'Serialization failure (deadlock)', //Deadlock
		'40002' => 'Transaction integrity constraint violation',

		// === SYNTAX / ACCESS ===
		'42'	=> 'Syntax error or access violation',
		'42S01' => 'Base table or view already exists',
		'42S02' => 'Base table or view not found',
		'42S21' => 'Column already exists',
		'42S22' => 'Column not found',
		'42S12' => 'Index not found',
		'42S11' => 'Index already exists',

		// === GENERAL / DRIVER ===
		'HY' => 'General error (driver specific)',
		'HY000' => 'General error',
		'HY001' => 'Memory allocation error',
		'HYT00' => 'Timeout expired',
		'HYT01' => 'Connection timeout',
		'HY093' => 'Invalid parameter number',
	];

	private static function State(string $state): string {
		if ($state === '') return 'Unknown';
		$state = strtoupper($state);
		if (isset(self::SQL_STATE[$state])) return self::SQL_STATE[$state];
		$group = substr($state, 0, 2); //state group
		return self::SQL_STATE[$group] ?? 'Unknown';
	}

	private const SQL_ERROR = [
		//Informational codes (skip codes) are uncommented!!!
		//Critical (all others) are commented!!!
		//0 => 'No Error.', //successful (DON'T UNCOMMENT - SQL_STATE can be set and SQL_ERROR is zero)
		//1044 => 'Access to database denied.',
		//1045 => 'Invalid login credentials.',
		1048 => 'Column cannot be null.',
		//1049 => 'Database does not exist.',
		//1054 => 'Unknown column in field list.',
		1062 => 'Record already exists (duplicate entry).',
		//1064 => 'SQL syntax error.',
		//1146 => 'Table does not exist.',
		//1148 => 'Command not allowed.',
		//1215 => 'Cannot add foreign key constraint.',
		1364 => 'Required field has no default value.',
		1406 => 'Value is too long for the column.',
		1451 => 'Cannot delete record – dependent records exist.',
		1452 => 'Cannot insert record – referenced record does not exist.',
		1644 => 'Operation rejected by database rule or trigger.',
		//2002 => 'Unable to connect to the database server.',
		//2006 => 'Database connection was lost.',
	];

	private function Exception(?\PDOException $e = null): bool {
		$errorInfo = $this->errorInfo();
		$state = (string) ($errorInfo[0] ?? $e?->getCode() ?? '');
		$code = (int) ($errorInfo[1] ?? $e?->errorInfo[1] ?? 0);
		$info = (string) ($errorInfo[2] ?? $e?->errorInfo[2] ?? $e?->getMessage() ?? 'Unknown database error.');
		$caller = App::GetCallerStr();

		//Informational (the user processes it himself)
		if ($code !== 0 && array_key_exists($code, self::SQL_ERROR)) return true; //skip error code

		//Critical (all others)
		$message = '<h3>Database exception:</h3>' .
			'State:  ' . $state . ' ' . self::State($state) . PHP_EOL . 
			'Error:  #' . $code . ' ' . $info . PHP_EOL . 
			'Caller: ' . $caller . PHP_EOL;

		if (App::Env('APP_DEBUG') && $this->queryString !== '') {
			$message .= 'Query: <code>' . htmlspecialchars($this->queryString, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code>';
		}

		Logger::Error('DATABASE ERROR', $caller, $info);
		App::Die($message);
		return false;
	}

	public function execute(?array $params = null): bool //override
	{
		try {
			$result = parent::execute($params);
			if ($result === false) return $this->Exception();
			return $result; //always true
		} catch (\PDOException $e) {
			return $this->Exception($e);
		}
	}
}
