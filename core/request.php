<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Request extends Singleton //client talk to server
{
	private static bool $secured = false; //https?
	private static string $method = ''; //GET / POST
	private static string $server = '';
	private static string $request = '';
	private static array $languages = []; //unique for every page reload

	private static array $params = []; //only expected

	protected function __construct()
	{
		//parse Uniform Resource Locator from client request
		self::$secured = Any::ToBoolOnly($_SERVER['HTTPS'] ?? false) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) === 'https');
		self::$method = $_SERVER['REQUEST_METHOD']; //GET / POST
		self::$request = $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME']; //SCRIPT_NAME + QUERY_STRING
		if(substr(self::$request, -1) === '/') self::$request = FILENAME; //index.php is '' and then REQUEST_URI ending with '/'
		else self::$request = basename(self::$request); //remove path (works fine for '/?bla', but not for '/' !!!)
		self::$languages = self::ParseQuality($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? []); //detects a users language based on the Accept-Language header coming from the browser
		if(!empty(self::$languages)) Lang::Set(self::$languages); //try to set language
		
		self::ParseExpected();
	}

	private static function ParseQuality(?string $string = null): array
	{
		$output = array();
		if(Str::NotEmpty($string))
		{
			$matches = array();
			preg_match_all('/([a-z]+(?:-[a-z]+)?)(?:\s*;\s*q\s*=\s*(1|0(?:\.\d{1,3})?))?/i', $string, $matches, PREG_SET_ORDER); //https://www.rfc-editor.org/rfc/rfc7231#section-5.3.1
			foreach($matches as $value) $output[$value[1]] = floatval($value[2] ?? 1);
			unset($matches);
			arsort($output, SORT_NUMERIC); //sort by value descending
			$output = array_filter($output); //remove zeros (0 means "not acceptable")
		}
		return array_keys($output);
	}

	public static function ParseExpected(array $params = [], array $defaults = [], bool $hide_password = true): array
	{
		if(empty($params)) self::$params = $_REQUEST; //copy all
		else //expecting something?
		{
			self::$params = array_fill_keys($params, null); //convert values to keys and values to nulls

			//set default values
			foreach(self::$params as $key => $val)
			{
				if(array_key_exists($key, $defaults))
				{
					if(is_array($defaults[$key]) && count($defaults[$key])) self::$params[$key] = $defaults[$key][0]; //first value from the list
					else self::$params[$key] = $defaults[$key]; //copy default value
				}
			}

			//parse
			foreach(self::$params as $key => $val) //expected
			{
				if(array_key_exists($key, $_REQUEST))
				{
					$value =  trim($_REQUEST[$key]); //delivered

					//check for allowed values
					if(array_key_exists($key, $defaults) && is_array($defaults[$key]) && !in_array(strtolower($value), $defaults[$key])) continue; //value not found?

					//convert from request
					if(is_null($val)) //allow any
					{
						if(Num::IsInteger($value)) self::$params[$key] = Num::ToInteger($value);
						elseif(Num::IsFloat($value)) self::$params[$key] = Num::ToFloat($value);
						elseif(Any::NotEmpty($value)) self::$params[$key] = $value;
					}
					elseif(is_numeric($val)) //allow int or float
					{
						if(Num::IsInteger($value)) self::$params[$key] = Num::ToInteger($value);
						elseif(Num::IsFloat($value)) self::$params[$key] = Num::ToFloat($value);
					}
					elseif(is_string($val))
					{
						if(Any::NotEmpty($value)) self::$params[$key] = $value;
					}
				} //key not exists in request = leaves the default value
			}
		}

		if($hide_password && isset($_POST['password'])) $_REQUEST['password'] = $_POST['password'] = str_repeat('*', mb_strlen($_POST['password'])); //hide password from raw request

		return self::$params;
	}

	public static function ExtractParams(string $prefix = 'param'): void //extract parsed params to global vars with prefix $param_...
	{
		foreach(self::$params as $key => $value) $GLOBALS[$prefix.'_'.$key] = $value; //extract(self::$params, EXTR_OVERWRITE | EXTR_PREFIX_ALL, $prefix) to globals
	}

	public static function IsSecured(): bool
	{
		return self::$secured;
	}

	public static function GetProtocol(): string
	{
		return (self::$secured ? 'https' : 'http') . '://';
	}

	public static function GetClientIP(): string
	{
		return getenv('HTTP_CLIENT_IP') ?:
			getenv('HTTP_X_FORWARDED_FOR') ?:
			getenv('HTTP_X_FORWARDED') ?:
			getenv('HTTP_FORWARDED_FOR') ?:
			getenv('HTTP_FORWARDED') ?:
			getenv('REMOTE_ADDR', true) ?:
			getenv('REMOTE_ADDR');
	}

	public static function GetURI(bool $remove_params = false): string
	{
		return $remove_params ? strtok(self::$request, '?') : self::$request;
	}

	public static function GetMethod(): string
	{
		return self::$method;
	}

	public static function GetParams(bool $emptyStringsToNull = false, array|string|null ...$keys): array //after ParseExpected
	{
		if(empty($keys) || ($keys === [null])) return self::$params; //return all params

		if(count($keys) === 1 && is_array($keys[0])) $keys = $keys[0]; //$keys is array

		$result = array_fill_keys($keys, null); //null default values
		foreach($keys as $key)
		{
			if(array_key_exists($key, self::$params)) $result[$key] = self::$params[$key];
		}
		
		if($emptyStringsToNull) $result = array_map(fn($value) => $value === '' ? null : $value, $result);
		
		return $result; //return requested parameters
	}

	public static function GetParam(string $parameter, mixed $default = null): mixed
	{
		return self::$params[$parameter] ?? $default; //after ParseExpected
	}

	public static function GetParamRaw(string $parameter, mixed $default = null): mixed
	{
		return $_REQUEST[$parameter] ?? $default;
	}

	public static function IsParam(string $parameter): bool
	{
		return isset(self::$params[$parameter]); //after ParseExpected
	}

	public static function IsParamRaw(string $parameter): bool
	{
		return isset($_REQUEST[$parameter]);
	}

	public static function IsPost(?string $parameter = null): bool //don't change default value
	{
		if(Any::IsEmpty($parameter)) return self::$method === 'POST';
		else return isset($_POST[$parameter]);
	}

	public static function IsGet(?string $parameter = null): bool
	{
		if(Any::IsEmpty($parameter)) return self::$method === 'GET';
		else return isset($_GET[$parameter]);
	}

	public static function Modify(array $params_new = [], ?string $url = null): string //empty array only delete empty elements
	{
		if($url === null) $url = self::$request;

		$query = parse_url($url, PHP_URL_QUERY); //get ?xxx=yyy&zzz... (without question mark)
		$params = array(); //empty array
		if(Any::NotEmpty($query)) parse_str($query, $params); //parse query string into variables array
		$params = array_merge($params, $params_new); // combine and overwrite same string keys (numeric keys will not overwrite !!!)
		$params = array_filter($params, 'Any::NotEmpty'); //fn($value) => !is_null($value) && $value !== ''); //delete empty elements

		$query_new = http_build_query($params); //http_build_query($params, '', '&amp;')
		if(strlen($query_new)) $query_new = '?'.$query_new ; //add '?'
		if(Any::NotEmpty($query)) return str_ireplace('?'.$query, $query_new, $url); //replace query if exist (ignoring case)
		else//add query if not exist
		{
			$fragment = parse_url($url, PHP_URL_FRAGMENT); //get '#' data
			if(Any::NotEmpty($fragment))//fragment exist?
			{
				$fragment = '#'.$fragment; //add '#'
				$url = str_replace($fragment, '', $url); //remove fragment
				return $url.$query_new.$fragment; //make new url with new query and old fragment
			}
			else return $url.$query_new; //make new url
		}
	}
}

Request::Initialize();

class_alias('Request', 'Req');
class_alias('Request', 'Rx'); //reception
