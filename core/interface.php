<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//Below is a list of functions available in the main classes of the framework.

interface Interface_Any
{
	//Empty
	public static function IsEmpty(mixed $value, bool $trim = true): bool; //NOT like empty(0)
	public static function NotEmpty(mixed $value, bool $trim = true): bool; //NOT like !empty(0)

	//Bool
	public static function IsBool(mixed $value): bool; //Returns true boolean-like values. Return false for non-boolean values.
	public static function ToBool(mixed $value, ?bool $default = null): ?bool; //Returns true for "1", "true", "on", and "yes". Returns false for "0", "false", "off", "no", and "". Return null for non-boolean values.
	public static function ToBoolOnly(mixed $value): bool; //Returns true for "1", "true", "on", and "yes". Otherwise returns false.

	//Int
	public static function IsInt(mixed $value): bool; //accepts hexadecimal notation (0x...)
	public static function ToInt(mixed $value, ?int $default = null): ?int; //accepts hexadecimal notation (0x...)

	//Float
	public static function IsFloat(mixed $value): bool; //accepts thousand separators (commas)
	public static function ToFloat(mixed $value, ?float $default = null): ?float; //accepts thousand separators (commas)

	//String
	public static function IsStringable(mixed $value): bool; //is stringable?
	public static function ToStr(mixed $value, ?string $default = null): string; //convert to string
}

interface Interface_Str
{
	//Empty
	public static function IsEmpty(?string $value, bool $trim = true): bool;
	public static function NotEmpty(?string $value, bool $trim = true): bool;

	//Inspection
	public static function Length(?string $str, bool $trim = true): int; //Returns multibyte length. Returns 0 for null.
	public static function IsCapitalLetter(?string $str, bool $trim = true): bool; //Returns true if first character is uppercase (multibyte safe).

	//Manipulation
	public static function Truncate(?string $str, int $length = 32, string $append = '&hellip;', bool $trim = true): string; //Truncate string to $length characters (word-aware).
	public static function Sanitize(?string $str): ?string; //Escape HTML special characters
	public static function Normalize(string $str, ?string $whitespace = null): string; //Remove diacritics / Strip accents / To ascii

	public static function Aggregator(iterable $lines, int $rows = 30, string $append = PHP_EOL): \Generator; //<string>
}

interface Interface_Num //Numbers
{
	//Validation
	public static function IsInteger(string|float|int|null $input, bool $sign = true): bool; //Returns true only for integers (no decimal point)
	public static function IsFloat(string|float|int|null $input, bool $sign = true): bool; //Returns true only for floats (must contain decimal point).

	//Conversion
	public static function ToFloat(string $num): float; //Smart float parser – handles formats like '1.999,369€' or '126,564,789.33 m²'. Auto-detects decimal separator.

	//Formatting
	public static function ToPercent(float $num, float $denominator, int $decimals = 2, bool $plus_sign = false, string $unit_symbol = '&nbsp;%'): string; //Format number as percentage string
	public static function ToCurrency(string|int|float|null $amount, ?string $currency = null, bool $dash = false): string; //Format number as currency string
}

interface Interface_Arr //Array
{
	public static function IsOneDimensional(array $array): bool;

	public static function SortByKeyLen(array &$array, int $order = SORT_DESC): bool; //Sort array by key length. SORT_DESC = longer keys first

	public static function Pop(array &$array): void; //Remove last element (preserves keys)
	public static function Push(array &$array, array $add): void; //Add element(s) to the end (preserves keys)
	public static function Shift(array &$array): void; //Remove first element WITHOUT reindexing keys
	public static function Unshift(array &$array, array $add): void; //Add element(s) to the beginning WITHOUT reindexing keys

	public static function Clone(array $array): array; //Deep clone – recursively clones nested arrays and objects

	public static function Aggregator(iterable $lines, int $rows = 30): \Generator; //<array>
}

interface Interface_DT //Date & Time
{
	//Validation
	public static function IsDate(?string $str, bool $trim = true): bool; //Accepts EU (d.m.Y) and US (Y-m-d) date formats
	public static function IsWeekend(string $date): bool;

	//Conversion
	public static function Conv(?string $input = 'now', string $format = 'Y-m-d', string $invalid = '', string $modify = ''): string; //Convert date string to formatted output. Common formats: 'j.n.Y' (EU), 'Y-m-d' (US/ISO), 'm/d/Y' (MDY), 'W l' (week)

	//Difference
	public static function Diff(?string $origin = 'now', ?string $target = 'now', bool $strict = true): ?int; //Returns difference in days between two dates. $strict - compare dates only (ignore time). Set false for timestamps.

	//Formatting
	public static function ToHours(int $seconds, string $append = 'h', bool $dash = true): string; //Seconds to hours string. e.g. 3600 → "1,00 h" 
	public static function Seconds(?int $seconds, bool $negative = false): string; //Seconds to human-readable time string. Replaces SQL SEC_TO_TIME (limited to 838:59:59).
	public static function Days(?int $days, bool $negative = false): string; //Days to human-readable string. "X days", "X months", "X years"
}

interface Interface_FS //File System
{
	public static function AddVersion(string $file, string $key = 'version'): string;
	public static function Normalize(string $path): string; //Normalize slashes, remove duplicates and trailing slash
	public static function JoinPaths(string $base, string ...$paths): string; //Join base path with one or more sub-paths and normalize result
	public static function Lookup(string &$file, string $dir = ''): ?bool; //Lookup file by: exact path → relative → DIR_ROOT/DIR_WORK → DIR_ROOT.
	public static function IsSubPath(string $subPath, string $parentPath, bool $equal = true): bool; //Check if $subPath is inside $parentPath.
	public static function PathToUrl(string $subPath, string $parentPath, bool $domain = false): string; //Convert filesystem path to web URL (relative or absolute with domain)

	//Listing Files and Directories
	public static function Listing(string $path, ?bool $files = null): \Generator; //true=files; false=dirs; null=both

	//File Read & Write
	public static function Reader(string $path, bool $skipEmptyLines = false): \Generator; //FS::Writer('/path/to/file.txt', FS::Reader('/other/file.txt'));
	public static function Writer(string $path, iterable $lines, bool $clear = false): void; //FS::Writer('/path/to/file.txt', ['line 1', 'line 2', 'line 3']);
}

interface Interface_Logger
{
	public static function Log(string ...$strings): void; //Write one or more strings to daily log file.
	public static function Error(string ...$strings): void; //Log alias for CRITICAL
	public static function Alert(string ...$strings): void; //Log alias for WARNING
	public static function Info(string ...$strings): void; //Log alias for NOTICE
	public static function Done(string ...$strings): void; //Log alias for SUCCESS
	public static function Request(): void; //Log current HTTP request – method, URI, and POST data (serialized).
}

interface Interface_Response
{
	public static function Reset(): void; //Clear output buffer and turn off output buffering (all levels).
	public static function Flush(): void; //Send buffer to output.
	public static function Header(int|string $header = 0): void; //Send HTTP response code (int) or Content-Type / control header (string).
	public static function CORS(string $url = '*'): void; //Send CORS Access-Control-Allow-Origin header.
	public static function BSoD(string $string = '', Response_Code $code = Response_Code::Server_Error): void; //Blue Screen of Death
	public static function Redirect(string $url, Response_Code $code = Response_Code::Found): void; //Redirect client to $url and exit.

	//Send
	public static function File(string $filename = '', string $realpath = '', bool $download = true): void; //Send file to client (download or inline).
	public static function Text(mixed $value): void; //Output value as string (array → print_r, Stringable → echo, scalar → echo).
	public static function Json(mixed $value): void; //Encode $value as JSON and send with Content-Type: application/json.

	//Stream
	public static function Data(string $data): void; //Binary stream
	public static function SSE(array $data, ?string $event = null, ?int $id = null, ?int $retry = null): void; //server-sent events stream
}

interface Interface_Request
{
	//Parsing
	public static function ParseExpected(array $params = [], array $defaults = [], bool $hide_password = true): array; //Parse expected parameters from $_REQUEST.
	public static function ExtractParams(string $prefix = 'param'): void; //Extract parsed params to global variables with prefix.

	//Request info
	public static function GetProtocol(): string; //Returns 'http://' or 'https://'
	public static function GetClientIP(): string; //Returns client IP address.
	public static function GetURI(bool $remove_params = false): string; //Returns REQUEST_URI. Optionally strips query string.
	public static function GetMethod(): string; //Returns HTTP method: 'GET' or 'POST'

	//Param getters
	public static function GetParams(bool $emptyStringsToNull = false, array|string|null ...$keys): array; //Return multiple parsed params by keys.
	public static function GetParam(string $parameter, mixed $default = null): mixed; //Return single parsed param value.
	public static function GetParamRaw(string $parameter, mixed $default = null): mixed; //Return raw $_REQUEST value

	//Param checks
	public static function IsParam(string $parameter): bool; //Check if param exists in parsed params (after ParseExpected)
	public static function IsParamRaw(string $parameter): bool; //Check if param exists in raw $_REQUEST.
	public static function IsPost(?string $parameter = null): bool; //Check if request method is POST, or if specific $_POST key exists.
	public static function IsGet(?string $parameter = null): bool; //Check if request method is GET, or if specific $_GET key exists.

	public static function Modify(array $params_new = [], ?string $url = null): string; //URL manipulation
}

interface Interface_Page
{
	public static function Active(?Element $element = null): Element; //Get or set the active (currently open) element in the HTML tree.
	public static function Activate(string $tag = 'body', string $id = ''): Element; //Find element by tag/id and set it as active.
	public static function Find(string $tag = '', string $id = ''): ?Element; //Deep-search element in HTML tree by tag and optional id.

	public static function Tag(string $tag, mixed ...$data): Node; //Create and append a node to the active element.
	public static function Separator(?string $separator = ' '): string; //Get or set implode separator for text/comment parts. (null = only return current)

	//<head>
	public static function Title(?string $title = null, bool $only = false): string; //Get or set <title> element.
	public static function Base(string $url = '', string $target = ''): void; //Set <base href>
	public static function Charset(string $character_set = 'utf-8'): void; //<meta charset>
	public static function Viewport(string $content = 'width=device-width, initial-scale=1.0'): void; //<meta name="viewport">
	public static function Robots(string $content = 'none, noindex, nofollow, nocache, noarchive, nosnippet'): void; //<meta name="robots"> Default = all blocked
	public static function Refresh(int $seconds, string $url = ''): void; //<meta http-equiv="refresh" content="seconds; url=url">
	public static function Description(string $content): void; //<meta name="description">
	public static function Author(string $name, string $url = ''): void; //<meta name="author">
	public static function License(string $url): void; //<link rel="license">

	public static function Icon(string $file = 'favicon.ico', string $sizes = ''): void; //<link rel="icon"> + <link rel="apple-touch-icon">.
	public static function Style(string $file, string $media = 'all', ?bool $cache_busting = null): void; //<link rel="stylesheet">
	public static function Script(string $file, ?bool $async_defer = null, ?bool $cache_busting = null): void; //<script>
	public static function Meta(mixed ...$data): void; //<meta>
	public static function Link(mixed ...$data): void; //<link>

	//Renderer (trait Render)
	public static function Output(Render_Type $type = Render_Type::HTML, Render_Mode $mode = Render_Mode::Pretty): void; //Set output type and formatting mode before render.
	public static function Render(Node $node): void; //Render HTML/XML tree to output.
}

interface Interface_Lang //Languages & Locales
{
	public static function Set(null|string|array $lang): string|false; //Load and activate a language file. Accepts language code (string) or priority list (array).
	public static function Locale(string $locale = '0', string $code_page = 'utf8', int $category = LC_ALL): string; //Get or set locale. Format: "<language>_<COUNTRY>.<code_page>". Pass '0' to only read current locale without changing it.

	//Translation
	public static function Get(string|int $id, int $plural = 0, ?string $default = null): string; //Get localized string by key or error code.
	public static function Translate(string $text, string $prefix = TRANSLATE_PREFIX, string $postfix = TRANSLATE_POSTFIX): string; //Replace all string keys found in text with their translations.

	//Date localization
	public static function Date(string $str): string; //Replace English day/month names in formatted date string with active locale.

	//Day / Month helpers
	public static function Day(int $day): string; //Get localized weekday name by index (0 = Sunday).
	public static function Month(int $month): string; //Get localized month name by index (1–12).
	public static function Months(bool $whole_year = false, bool $with_numbers = false): array; //Get associative array of localized month names.
}

interface Interface_DB
{
	public function __construct(
		string $dsn,
		?string $username = null,
		?string $password = null,
		array $options = [],
	);

	public static function Open(string $preset = '', array $options = []): self;

	public static function MySql(
		string $host,
		string $database,
		string $username,
		string $password,
		int $port = 3306,
		string $charset = 'utf8mb4',
		array $options = [],
	): self;

	public static function PgSql(
		string $host,
		string $database,
		string $username,
		string $password,
		int $port = 5432,
		array $options = [],
	): self;

	public static function SqlSrv(
		string $host,
		string $database,
		string $username,
		string $password,
		?int $port = 1433,
		array $options = [],
	): self;

	public static function DBLib(
		string $host,
		string $database,
		string $username,
		string $password,
		?int $port = 1433,
		array $options = [],
	): self;

	public function execute_query(string $query, ?array $params = null): PDOStatement|false;
}

interface Interface_MySQL
{
	// Connection
	public static function Connect(
		?string $db_database = null,
		?string $db_username = null,
		?string $db_password = null,
		?string $db_host = null,
		?int $db_port = null,
		?string $db_socket = null,
		?int $timeout = null
	): void;

	// Query
	public static function Prepare(string $query): void;
	public static function Execute(?string $query = null, ?array $bind = null): \mysqli_result|bool;

	// Transaction
	public static function Transaction(): bool;
	public static function Commit(): bool;
	public static function Rollback(): bool;

	// Setters
	public static function SetBuffered(): void;
	public static function SetUnbuffered(): void;

	// Getters
	public static function GetError(): int;
	public static function GetErrorStr(): string;
	public static function NumCols(): int;
	public static function NumRows(): int;
	public static function GetLastID(): int|string;

	//Helpers
	public static function GetRows(): \Generator;
	public static function GetValue(int|string $col = 0, int $row = 0): ?string;
	public static function TableExists(string ...$tables): bool;
	public static function FindFirst(string $table, string $column = 'id', null|bool|int|float|string $value = null): ?string;
}

interface Interface_Mailer
{
	/**
	* Send an email via PHP mail() or SMTP (based on MAIL_MAILER env).
	*
	* @param string|array $to Recipient address(es)
	* @param string $subject Email subject (auto-encoded as UTF-8 Base64)
	* @param string|Element $body Plain text or HTML Element object
	* @param array $attachments File attachments: [['path' => '...', 'name' => '...']]
	* @param array $cc Carbon copy recipients
	* @param array $bcc Blind carbon copy recipients
	*/
	public static function Send(
		string|array $to,
		string $subject,
		string|Element $body,
		array $attachments = [],
		array $cc = [],
		array $bcc = [],
	): void;
}

interface Interface_Json //JSON (JavaScript Object Notation)
{
	public static function IsJsonable(mixed $value): bool; //is jsonable?
	public static function Encode(mixed $value): string; //to json string

	public static function IsJson(mixed $value): bool; //is json string?
	public static function Decode(string $value): array; //from json string to array
}

interface Interface_Math
{
	//Moving Averages
	public static function SMA(array $data, int $window = 3): array; //Simple Moving Average – equal weight for all candles in window.
	public static function EMA(array $data, int $window = 3): array; //Exponential Moving Average – more weight on recent candles.
	public static function Median(array $data, int $window = 3): array; //Rolling Median

	//Oscillators
	public static function RSI(array $data, int $window = 14): array;

	//Volatility
	public static function Deviation(array $data, int $window = 3): array;
	public static function Bollinger(array $data, int $window = 20, float $multiplier = 2.0): array;

	//Trend
	public static function MACD(array $data, int $fast = 12, int $slow = 26, int $signal = 9): array;
	public static function Ichimoku(array $highs, array $lows, int $tenkanPeriod = 9, int $kijunPeriod = 26): array;
}
