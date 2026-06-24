<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//https://www.php.net/manual/en/class.mysqli-result.php

//DEFAULT CONSTANTS
define('DB_DATABASE', null);
define('DB_USERNAME', null);
define('DB_PASSWORD', null);

define('DB_HOST', null); //localhost
define('DB_PORT', null); //3306
define('DB_SOCKET', null);
define('DB_TIMEOUT', null); //seconds for TCP/IP connect

final class MySQL extends Singleton
{
	private static mysqli $mysqli;
	private static mysqli_result|bool $result = false;

	private static bool $unbuffered = false; //false means load result to ram
	private static bool $transaction = false; //SELECT @@autocommit;

	private static string $query_semi = ''; //for bind params
	private static string $query_full = ''; //for execute

	private const SQL_STATE = [
		'00' => 'Success',
		'01' => 'Warning',
		'02' => 'No data',

		// === CONNECTION ===
		'08'    => 'Connection exception',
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
		'42'    => 'Syntax error or access violation',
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
		$class = substr($state, 0, 2);
		return self::SQL_STATE[$class] ?? 'Unknown';
	}

	private const SQL_ERROR = [
		//Informational codes are uncommented!!!
		//Critical (all others) are commented!!!
		0 => 'No Error.', //successful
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

	private static function Exception(\mysqli_sql_exception $e): void {
		//Informational (the user processes it himself)
		if (array_key_exists($e->getCode(), self::SQL_ERROR)) return;

		//Critical (all others)
		$message = '<h3>MySQL exception:</h3>' .
			'State:  ' . $e->getSqlState() . ' ' . self::State($e->getSqlState()) . PHP_EOL . 
			'Error:  #' . $e->getCode() . ' ' . $e->getMessage() . PHP_EOL . 
			'Caller: ' . App::GetCallerStr() . PHP_EOL . 
			'Query:  <code>' . self::$query_full . '</code>';

		self::Free();

		App::Die($message); //throw new Exception($message);
	}

//Connect

	protected function __construct(bool $connect = true)
	{
		mysqli_report(App::Env('APP_DEBUG') ? MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT : MYSQLI_REPORT_OFF); //MYSQLI_REPORT_STRICT - Throw exception for errors instead of warnings

		self::$mysqli = new \mysqli();
		if($connect) self::Connect(App::Env('DB_DATABASE'), App::Env('DB_USERNAME'), App::Env('DB_PASSWORD'), App::Env('DB_HOST'), App::Env('DB_PORT'), App::Env('DB_SOCKET'), App::Env('DB_TIMEOUT'));
	}

    public static function Connect(?string $db_database = null, ?string $db_username = null, ?string $db_password = null, ?string $db_host = null, ?int $db_port = null, ?string $db_socket = null, ?int $timeout = null): void
    {
		try {
			if($timeout !== null) self::$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout); //for TCP/IP connections
			self::$mysqli->real_connect($db_host, $db_username, $db_password, $db_database, $db_port, $db_socket, MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT);
			self::$mysqli->set_charset('utf8mb4'); //after connect
			//self::$mysqli->query("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"); //ci means case-insensitive
		} catch (\mysqli_sql_exception $e) {
			self::Exception($e);
		}
    }

//Helper

	public static function Convert(mixed $value): string //value to db string
	{
		return match(true)
		{
			is_null($value) => 'NULL',
			is_bool($value) => $value ? 'TRUE' : 'FALSE',
			is_int($value), is_float($value) => strval($value),
			is_string($value) => "'".self::$mysqli->real_escape_string(strval($value))."'", 
			is_array($value) => '(' . self::Serialize($value) . ')', //multidimensional array
			default => "'?'", //unknown
		};
	}

	public static function Serialize(array $data): string //array to db string (comma separated)
	{
		$str = '';
		if(array_is_list($data)) {
			foreach($data as $value) $str .= self::Convert($value) . ', '; // VALUES (:array) or WHERE IN (:array) or ...
		} else {
			foreach($data as $column => $value) $str .= '`'.$column.'`='.self::Convert($value) . ', '; // SET `xx`='y', `zz`=NULL or ...
		}
		return rtrim($str, ', '); //remove last comma
	}

//Query

	public static function Prepare(string $query): void
	{
		self::$query_semi = $query;
	}

	public static function Execute(?string $query = null, ?array $bind = null): mysqli_result|bool
	{
		if(Str::IsEmpty($query)) $query = self::$query_semi; //use last query
		else self::$query_semi = $query; //set new query

		if(!empty($bind))
		{
			Arr::SortByKeyLen($bind, SORT_DESC); //longer keys first - very important for replace order!

			//prepare data for str_replace function
			$search = array(); // keys
			$replace = array(); // values
			foreach($bind as $key => $value)
			{
				//key
				$search[] = ':'.ltrim($key, ' :!`'); //remove special chars and add colon
				//value
				if(is_array($value)) $replace[] = self::Serialize($value); //parse array
				else
				{
					if(str_starts_with($key, '!order')) $replace[] = Any::IsEmpty($value) ? '' : $value.(Str::IsCapitalLetter($value)?' DESC,':' ASC,'); //special key '!order' is only for ORDER BY clausule
					else if(str_starts_with($key, '`')) $replace[] = '`'.$value.'`'; //value with backquote (columns ...)
					else if(str_starts_with($key, '!')) $replace[] = $value; //value without apostrophe (LIMIT ...)
					else if(Any::IsEmpty($value)) $replace[] = 'NULL'; //NULL without apostrophe
					else $replace[] = "'".self::$mysqli->real_escape_string(strval($value))."'"; //value with apostrophe
				}
			}
			$query = str_replace($search, $replace, $query); //replace named params with values
		}
		self::$query_full = $query;
		return self::Run();
	}

	private static function Run(): mysqli_result|bool
	{
		self::Free(); //reset

		try {
			self::$result = self::$mysqli->real_query(self::$query_full);
			if(self::$result && self::NumCols() > 0) {
				self::$result = self::$unbuffered
					? self::$mysqli->use_result() //unbuffered - initiate a result set retrieval (for generator)
					: self::$mysqli->store_result(); //buffered - transfers a result set to memory (normal query)
			}
		} catch (\mysqli_sql_exception $e) {
			self::Rollback(); //auto rollback
			self::Exception($e);
		}

		return self::$result; //false on failure, successful queries such as SELECT, SHOW, DESCRIBE or EXPLAIN return a mysqli_result object, other successful queries return true
	}

//Transaction

	public static function Transaction(): bool //not work for table types like MyISAM or ISAM
	{
		if(!self::$transaction) self::$transaction = self::$mysqli->begin_transaction();
		return self::$transaction;
	}

	public static function Commit(): bool
	{
		if(self::$transaction) {
			self::$transaction = false;
			return self::$mysqli->commit();
		}
		return false;
	}

	public static function Rollback(): bool
	{
		if(self::$transaction) {
			self::$transaction = false;
			return self::$mysqli->rollback();
		}
		return false;
	}

//Setter

	public static function SetBuffered(): void
	{
		self::$unbuffered = false; //normal - strore result in ram
	}

	public static function SetUnbuffered(): void
	{
		self::$unbuffered = true; //for generator
	}

//Getter

	public static function GetError(): int
	{
		return self::$mysqli?->errno ?? 0;
	}

	public static function GetErrorStr(): string
	{
		return Lang::Get(self::GetError()) ?: (self::$mysqli?->error ?? '');
	}

	public static function NumCols(): int
	{
		return self::$mysqli?->field_count ?? 0;
	}

	public static function NumRows(): int
	{
		if(self::$result instanceof mysqli_result) return (int)self::$result->num_rows; //for SELECT
		else return max((int)self::$mysqli?->affected_rows ?? 0, 0); //for INSERT, UPDATE, REPLACE or DELETE
	}

	public static function GetLastID(): int|string // If the number is greater than PHP_INT_MAX, the number will be returned as a string.
	{
		return self::$mysqli?->insert_id ?? 0; // value generated for an AUTO_INCREMENT column by the last INSERT or UPDATE query. Returns 0 if the previous statement did not change an AUTO_INCREMENT value.
	}

//Helper Functions

	public static function GetRows(): \Generator
	{
		while($row = self::$result->fetch_assoc()) yield $row;
		self::Free();
	}

	public static function GetValue(int|string $col = 0, int $row = 0): ?string
	{
		if(self::NumCols() && self::$result->data_seek($row)) //adjusts the result pointer to an arbitrary row in the result
		{
			$resrow = is_int($col) ? self::$result->fetch_row() : self::$result->fetch_assoc(); //row to array of column numbers or column names
			if(isset($resrow[$col])) return htmlspecialchars(strval($resrow[$col]), ENT_QUOTES | ENT_XHTML);
		}
		return null;
	}

	public static function TableExists(string ...$tables): bool
	{
		if(self::Query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (", [$tables], ")"))
			return count($tables) === (int)self::GetValue();
		return false;
	}

	public static function FindFirst(string $table, string $column = 'id', null|bool|int|float|string $value = null): ?string //looking for cell value and return row first cell (probably ID) or null
	{
		if(self::Query("SELECT * FROM `{$table}` WHERE", [$column => $value], "LIMIT 1"))
			return self::GetValue();
		return null;
	}

//Clean

	private static function Free(): void
	{
		if(self::$result instanceof mysqli_result) self::$result->free(); // frees the memory associated with the result
		self::$result = false;
	}

	public function __destruct()
	{
		self::Free();
		self::$mysqli->close();
	}
}

MySQL::Initialize();

class_alias('MySQL', 'Maria');
