<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//DEFAULT CONSTANTS
define('MAIL_MAILER', 'mail'); // 'mail' or 'smtp'
define('MAIL_FROM_ADDRESS', 'no-reply'); //.'@'.constant('DOMAIN')
define('MAIL_FROM_NAME', constant('APP_NAME'));

//SMTP
define('MAIL_HOST', '127.0.0.1');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', null);
define('MAIL_PASSWORD', null);
define('MAIL_ENCRYPTION', 'tls');// 'tls' | 'ssl' | ''

final class Mailer extends Singleton
{
	// =========================================================================
	// PUBLIC
	// =========================================================================

	final public static function Send(
		string|array $to,
		string $subject,
		string|Element $body,
		array $attachments = [], // [['path' => '...', 'name' => '...']]
		array $cc = [], //carbon copy
		array $bcc = [], //blind carbon copy
	): void {
		$html	= $body instanceof Element;
		$bodyStr = $html ? self::WrapHtml((string) $body) : $body;

		$boundary = bin2hex(random_bytes(16));
		$hasAttachments = !empty($attachments);
		$headers = self::BuildHeaders($to, $subject, $html, $boundary, $hasAttachments, $cc, $bcc, native: App::Env('MAIL_MAILER') !== 'smtp');
		$message = self::BuildBody($bodyStr, $html, $attachments, $boundary, $hasAttachments);

		try {
			match(App::Env('MAIL_MAILER')) {
				'smtp' => self::SendSmtp($to, $cc, $bcc, $headers, $message),
				default => self::SendMail($to, $subject, $headers, $message),
			};
		} catch(\Throwable $e) {
			Logger::Log('MAIL', is_array($to) ? implode(', ', $to) : $to, $e->getMessage());
		}
	}

	// =========================================================================
	// TRANSPORT
	// =========================================================================

	private static function SendMail(
		string|array $to,
		string $subject,
		string $headers,
		string $message,
	): void {
		$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
		$toStr = is_array($to) ? implode(', ', $to) : $to;
		
		//echo $headers;
		//return;

		if (!mail($toStr, $encodedSubject, $message, $headers)) {
			throw new \RuntimeException(error_get_last()['message'] ?? 'PHP::Mail Unknown Error');
		}
	}

	private static function SendSmtp(
		string|array $to,
		array $cc,
		array $bcc,
		string $headers,
		string $message,
	): void {
		$smtp = self::SmtpConnect();
		try {
			self::SmtpSend($smtp, $to, $cc, $bcc, $headers, $message);
		} finally {
			self::SmtpWrite($smtp, "QUIT\r\n");
			fclose($smtp);
		}
	}

	// =========================================================================
	// SMTP
	// =========================================================================

	private static function SmtpConnect(): mixed
	{
		$encryption = App::Env('MAIL_ENCRYPTION');
		$prefix = $encryption === 'ssl' ? 'ssl://' : '';
		$host = App::Env('MAIL_HOST');
		$port = (int) App::Env('MAIL_PORT');

		$smtp = fsockopen($prefix . $host, $port, $errno, $errstr);
		if (!$smtp) throw new \RuntimeException("SMTP connect failed: $errstr ($errno)");

		self::SmtpExpect($smtp, 220);
		self::SmtpWrite($smtp, "EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost') . "\r\n");
		self::SmtpExpect($smtp, 250);

		if ($encryption === 'tls') {
			self::SmtpWrite($smtp, "STARTTLS\r\n");
			self::SmtpExpect($smtp, 220);
			stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
			self::SmtpWrite($smtp, "EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost') . "\r\n");
			self::SmtpExpect($smtp, 250);
		}

		$username = App::Env('MAIL_USERNAME');
		$password = App::Env('MAIL_PASSWORD');

		if ($username !== null && $password !== null) {
			self::SmtpWrite($smtp, "AUTH LOGIN\r\n");
			self::SmtpExpect($smtp, 334);
			self::SmtpWrite($smtp, base64_encode($username) . "\r\n");
			self::SmtpExpect($smtp, 334);
			self::SmtpWrite($smtp, base64_encode($password) . "\r\n");
			self::SmtpExpect($smtp, 235);
		}

		return $smtp;
	}

	private static function SmtpSend(
		mixed $smtp,
		string|array $to,
		array $cc,
		array $bcc,
		string $headers,
		string $body,
	): void {
		$fromEmail = App::Env('MAIL_FROM_ADDRESS');
		if (!str_contains($fromEmail, '@')) $fromEmail .= '@'.constant('DOMAIN');
		$recipients = array_merge(is_array($to) ? $to : [$to], $cc, $bcc);

		self::SmtpWrite($smtp, "MAIL FROM:<$fromEmail>\r\n");
		self::SmtpExpect($smtp, 250);

		foreach ($recipients as $address) {
			self::SmtpWrite($smtp, "RCPT TO:<$address>\r\n");
			self::SmtpExpect($smtp, 250);
		}

		self::SmtpWrite($smtp, "DATA\r\n");
		self::SmtpExpect($smtp, 354);
		self::SmtpWrite($smtp, $headers . "\r\n" . $body . "\r\n.\r\n");
		self::SmtpExpect($smtp, 250);
	}

	private static function SmtpWrite(mixed $smtp, string $data): void
	{
		fwrite($smtp, $data);
	}

	private static function SmtpExpect(mixed $smtp, int $code): string
	{
		$response = '';
		while ($line = fgets($smtp, 512)) {
			$response .= $line;
			if (str_starts_with($line, (string) $code) && $line[3] !== '-') break;
		}
		if (!str_starts_with(trim($response), (string) $code)) {
			throw new \RuntimeException("SMTP expected $code, got: $response");
		}
		return $response;
	}

	// =========================================================================
	// HEADERS & BODY
	// =========================================================================

	private static function BuildHeaders(
		string|array $to,
		string $subject,
		bool $html,
		string $boundary,
		bool $hasAttachments,
		array $cc,
		array $bcc,
		bool $native, // true = mail(), false = SMTP (subject in header)
	): string {
		$encoding = App::Env('APP_ENCODING') ?? 'UTF-8';

		$fromEmail = App::Env('MAIL_FROM_ADDRESS');
		if (!str_contains($fromEmail, '@')) $fromEmail .= '@'.constant('DOMAIN');
		$fromName = App::Env('MAIL_FROM_NAME');
		$from = $fromName ? $fromName.' <'.$fromEmail.'>' : $fromEmail;

		$toStr	 = is_array($to) ? implode(', ', $to) : $to;
		$contentType = $hasAttachments
			? "multipart/mixed; boundary=\"$boundary\""
			: ($html ? "text/html; charset=$encoding" : "text/plain; charset=$encoding");

		$headers = [
			'MIME-Version' => '1.0',
			'Date' => date('r (T)'),
			'From' => $from,
			'To' => $toStr,
			'Content-Type' => $contentType,
			'X-Mailer' => 'PHP/'.phpversion(),
		];

		// Subject only for SMTP
		if (!$native) {
			$headers['Subject'] = '=?UTF-8?B?' . base64_encode($subject) . '?=';
		}

		if ($cc) $headers['Cc'] = implode(', ', $cc);
		if ($bcc) $headers['Bcc'] = implode(', ', $bcc);

		return implode("\r\n", array_map(
			fn($k, $v) => "$k: $v",
			array_keys($headers),
			array_values($headers),
		));
	}

	private static function BuildBody(
		string $body,
		bool $html,
		array $attachments,
		string $boundary,
		bool $hasAttachments,
	): string {
		if (!$hasAttachments) return $body;

		$contentType = $html ? 'text/html' : 'text/plain';
		$encoding	= App::Env('APP_ENCODING') ?? 'UTF-8';

		$out = "--$boundary\r\n";
		$out .= "Content-Type: $contentType; charset=$encoding\r\n\r\n";
		$out .= $body . "\r\n";

		foreach ($attachments as $file) {
			$data = base64_encode(file_get_contents($file['path']));
			$name = $file['name'] ?? basename($file['path']);
			$out .= "--$boundary\r\n";
			$out .= "Content-Type: application/octet-stream; name=\"$name\"\r\n";
			$out .= "Content-Transfer-Encoding: base64\r\n";
			$out .= "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n";
			$out .= chunk_split($data) . "\r\n";
		}

		$out .= "--$boundary--";
		return $out;
	}

	// =========================================================================
	// HELPERS
	// =========================================================================

	private static function WrapHtml(string $body): string
	{
		if (str_contains($body, '<!DOCTYPE')) return $body;

		$encoding = App::Env('APP_ENCODING') ?? 'UTF-8';
		return <<<HTML
		<!DOCTYPE html>
		<html>
		<head><meta charset="{$encoding}"></head>
		<body>{$body}</body>
		</html>
		HTML;
	}
}
