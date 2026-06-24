<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//HTTP response status codes
enum Response_Code: int
{
    case Nothing = 0; //Do not response.
	//2xx
    case Success = 200; //The request succeeded.
    case Created = 201; //The request succeeded, and a new resource was created as a result. This is typically the response sent after POST requests, or some PUT requests.
    case Accepted = 202;
    //3xx Redirect
	case Moved = 301; //Redirect Permanent (original page moved)
    case Found = 302; //Redirect Temporary (original page still exists)
    case See_Other = 303;
	//4xx Client error responses
    case Bad_Request = 400; //The server cannot or will not process the request due to something that is perceived to be a client error (e.g., malformed request syntax, invalid request message framing, or deceptive request routing).
    case Unauthorized = 401; //Although the HTTP standard specifies "unauthorized", semantically this response means "unauthenticated". That is, the client must authenticate itself to get the requested response.
    case Payment = 402; //The initial purpose of this code was for digital payment systems, however this status code is rarely used and no standard convention exists.
    case Forbidden = 403; //Access Denied. The client does not have access rights to the content; that is, it is unauthorized, so the server is refusing to give the requested resource. Unlike 401 Unauthorized, the client's identity is known to the server.
    case Not_Found = 404; //The server cannot find the requested resource.
    case Not_Allowed = 405; //The request method is known by the server but is not supported by the target resource. For example, an API may not allow DELETE on a resource, or the TRACE method entirely.
    case Unsupported = 415; //The media format of the requested data is not supported by the server, so the server is rejecting the request.
	//5xx Server error responses
    case Server_Error = 500; //The server has encountered a situation it does not know how to handle. This error is generic, indicating that the server cannot find a more appropriate 5XX status code to respond with.
    case Not_Implemented = 501; //The request method is not supported by the server and cannot be handled. The only methods that servers are required to support (and therefore that must not return this code) are GET and HEAD.
}

final class Response extends Singleton //server talk to client
{
	private const CLR_BSOD_BG = '#003d92'; //BSoD background color
	private const CLR_BSOD_FG = '#e2e9fe'; //BSoD foreground color

	private static bool $stream = false;

	public static function Reset(): void {
		while(ob_get_level()) ob_end_clean(); //clear output buffer & turn off output buffering
	}

	public static function Flush(): void {
		if(ob_get_level() > 0) ob_flush();
		flush(); //low-level flush to system/browser
	}

	public static function Header(int|string $header = 0): void {
		if (is_int($header)) { //int
			if ($header > 0) {
				if (headers_sent()) self::Reset(); //try to reset
				if (!headers_sent()) http_response_code($header);
			}
		} else { //string
			//According to the HTTP standard (RFC 7230), only one Content-Type header is allowed per message.
			$charset = strtolower(App::Env('APP_ENCODING'));
			$header = match(strtolower(trim($header))) {
				//stream
				'binary' => 'Content-Type: application/octet-stream', //DEFAULT raw data binary stream (Browser API: ReadableStream)
				'event' => 'Content-Type: text/event-stream', //Server-Sent Events (SSE) data: ...\n\n (Browser API: EventSource)
				//text
				'html' => 'Content-Type: text/html; charset='.$charset,
				'txt' => 'Content-Type: text/plain; charset='.$charset,
				'css' => 'Content-Type: text/css; charset='.$charset,
				'csv' => 'Content-Type: text/csv; charset='.$charset,
				'js' => 'Content-Type: text/javascript; charset='.$charset,
				//application
				'json' => 'Content-Type: application/json; charset='.$charset,
				'xml' => 'Content-Type: application/xml; charset='.$charset,
				'pdf' => 'Content-Type: application/pdf',
				'zip' => 'Content-Type: application/zip',
				//image
				'jpg', 'jpeg' => 'Content-Type: image/jpeg',
				'png' => 'Content-Type: image/png',
				'gif' => 'Content-Type: image/gif',
				'webp' => 'Content-Type: image/webp',
				'svg' => 'Content-Type: image/svg+xml',
				//audio
				'mp3', 'mpeg' => 'Content-Type: audio/mpeg',
				 //video
				'mp4' => 'Content-Type: video/mp4',
				'webm' => 'Content-Type: video/webm',

				//cache
				'cache'  => 'Cache-Control: public, max-age=31536000',
				'nocache' => 'Cache-Control: no-store, no-cache, must-revalidate',
				//cors
				'cors' => 'Access-Control-Allow-Origin: *', 
				//safety
				'nosniff' => 'X-Content-Type-Options: nosniff',
				'noframe' => 'X-Frame-Options: DENY',
				//proxy buffering off
				'nobuffer' => 'X-Accel-Buffering: no',
				//keep-alive
				'keepalive' => 'Connection: keep-alive', //only for HTTP/1.0 and HTTP/1.1 !!! others ignored

				default => $header,
			};
			if (!empty($header)) header($header);
		}
	}

	public static function BSoD(string $string = '', Response_Code $code = Response_Code::Server_Error): never {
		self::Reset();
		self::Header(App::Env('APP_ERROR_CODE') ?? $code->value); //try to send error header
		die('<!DOCTYPE html><html><head><title>' . constant('FILENAME') . '</title></head><body bgcolor="' . self::CLR_BSOD_BG . '" text="' . self::CLR_BSOD_FG . '">' . 
			"<h1>:(</h1><h3>The application ends with stop code {$code->value} {$code->name}</h3><pre>{$string}</pre></body></html>"); //same as exit();
	}

	public static function Redirect(string $url, Response_Code $code = Response_Code::Found): void {
		self::Reset();
		header('Location: '.$url, true, $code->value); //absolute or relative
		exit;
	}

	public static function CORS(string $url = '*'): void { //Cross-Origin Resource Sharing
		if($url === '') $url = Request::GetProtocol() . constant('DOMAIN');
		header('Access-Control-Allow-Origin: '.$url);
	}

	public static function File(string $filename = '', string $realpath = '', bool $download = true): void {
		if($filename !== '') $filename = '; filename="' . $filename . '"';
		elseif($realpath !== '') $filename = '; filename="' . basename($realpath) . '"';
		if($realpath !== '') {
			if(!file_exists($realpath)) throw new \RuntimeException('File not found: ' . $realpath);
			if(!is_readable($realpath)) throw new \RuntimeException('File is not readable: ' . $realpath);
			header('Content-Type: ' . (mime_content_type($realpath) ?: 'application/octet-stream'), true);
			header('Content-Disposition: ' . ($download?'attachment':'inline') . $filename, true);
			header('Content-Length: ' . filesize($realpath), true);
			ob_clean();
			readfile($realpath);
			exit;
		}
		header('Content-Disposition: ' . ($download?'attachment':'inline') . $filename, true);
	}

	public static function Text(mixed $value): void {
		if(is_resource($value)) throw new \InvalidArgumentException('Resource cannot be output.');
		if(is_object($value) && !($value instanceof \Stringable)) throw new \InvalidArgumentException('Object must be stringable.');
		if(is_array($value)) print_r($value);
		else echo (string)$value;
	}

	public static function Json(mixed $value, ?bool $debug = null): void {
		//DEBUG
		if(is_array($value)) {
			$debug ??= App::Env('APP_DEBUG');
			if($debug) {
				$value['debug'] = [
					'duration' => App::Time(),
					'files' => get_included_files(),
				];
			}
		}
		//OUTPUT
		self::Header('json'); //if(JSON::IsJsonable($value))
		echo JSON::Encode($value);
	}

	private static function Stream(string $type): void { //$type = binary/event
		if (connection_aborted()) exit;
		if(!self::$stream)
		{
			set_time_limit(0);
			self::Reset();
			Response::Header('keepalive');
			Response::Header('nocache');
			Response::Header('nobuffer');
			Response::Header($type); //binary/event
			self::$stream = true;
		}
	}

	public static function Data(string $data): void {
		self::Stream('binary');
		echo $data;
		self::Flush();
	}

	public static function SSE(array $data, ?string $event = null, ?int $id = null, ?int $retry = null): void {
		self::Stream('event');
		if($event !== null) echo 'event: ' . $event . "\n";
		if($retry !== null) echo 'retry: ' . $retry . "\n";
		if($id !== null) echo 'id: ' . $id . "\n";
		echo 'data: ' . JSON::Encode($data) . "\n\n"; // "\n\n" = JS SSE end of event (must be!!!)
		self::Flush();
	}

	public function __destruct() {
		if(App::Env('APP_BUFFERING')) while(ob_get_level()) ob_end_flush(); //send buffer to output
	}
}

class_alias('Response', 'Res');
class_alias('Response', 'Tx'); //transmission
