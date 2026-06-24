<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);


final class Str
{
	const REPLACEMENTS = [
		// lowercase
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ą' => 'a',
		'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'ď' => 'd', 'ę' => 'e', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ě' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ł' => 'l', 'ľ' => 'l', 'ĺ' => 'l',
		'ń' => 'n', 'ň' => 'n', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ő' => 'o',
		'ř' => 'r', 'ś' => 's', 'š' => 's', 'ß' => 'ss', 'ť' => 't',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ů' => 'u', 'ű' => 'u', 'ü' => 'u',
		'ŷ' => 'y', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',

		// uppercase
		'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ą' => 'A',
		'Ç' => 'C', 'Č' => 'C', 'Ć' => 'C', 'Ď' => 'D', 'Ę' => 'E', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ě' => 'E',
		'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ł' => 'L', 'Ľ' => 'L', 'Ĺ' => 'L',
		'Ń' => 'N', 'Ň' => 'N', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Ő' => 'O',
		'Ř' => 'R', 'Ś' => 'S', 'Š' => 'S', 'Ť' => 'T',
		'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ů' => 'U', 'Ű' => 'U', 'Ü' => 'U',
		'Ŷ' => 'Y', 'Ý' => 'Y', 'Ÿ' => 'Y', 'Ź' => 'Z', 'Ż' => 'Z', 'Ž' => 'Z',
	];

	public static function IsEmpty(?string $value, bool $trim = true): bool
	{
		return $value === null || ($trim ? trim($value) : $value) === '';
	}

	public static function NotEmpty(?string $value, bool $trim = true): bool
	{
		return $value !== null && ($trim ? trim($value) : $value) !== '';
	}

	public static function Length(?string $str, bool $trim = true): int
	{
		return $str === null ? 0 : mb_strlen($trim ? trim($str) : $str);
	}

	public static function IsCapitalLetter(?string $str, bool $trim = true): bool
	{
		if(Str::IsEmpty($str, trim: $trim)) return false;
		if($trim) $str = trim($str);
		$first = mb_substr($str, 0, 1);
		return mb_strtolower($first) !== $first;
	}

	public static function Truncate(?string $str, int $length = 32, string $append = '&hellip;', bool $trim = true): string
	{
		if(Str::IsEmpty($str, trim: $trim)) return '';
		if($trim) $str = trim($str);
		if(Str::Length($str) > $length)
		{
			$str = wordwrap($str, $length);
			$str = explode("\n", $str);
			$str = array_shift($str) . $append;
		}
		return $str;
	}

	public static function Sanitize(?string $str): ?string
	{
		return is_null($str) ? null : htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
	}

	public static function Normalize(string $str, ?string $whitespace = null): string //remove diacritics / strip accents / to ascii
	{
		//manual
		$str = strtr($str, self::REPLACEMENTS);
		if ($whitespace !== null) $str = preg_replace('/\s+/u', $whitespace, trim($str)) ?? $str;

		//transliterator - need intl php extension
		if (class_exists('Transliterator')) {
			$transliterator = Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC;');
			if ($transliterator !== null) return $transliterator->transliterate($str);
		}

		//normalizer - need intl php extension
		if (class_exists('Normalizer')) {
			$normalized = Normalizer::normalize($str, Normalizer::NFD);
			return preg_replace('/\p{Mn}/u', '', $normalized) ?? $normalized;
		}

		//iconv - need iconv php extension
		if(is_callable('iconv')) $str = iconv('UTF-8', 'ASCII//TRANSLIT', $str);

		//remove non-printable
		return preg_replace('/[^\x20-\x7E]/u', '', $str) ?? $str;
	}

	public static function Aggregator(iterable $lines, int $rows = 30, string $append = PHP_EOL): \Generator //<string>
	{
		$counter = $rows;
		$buffer = '';
		foreach ($lines as $line) {
			$buffer .= $line . $append; //add
			$counter--;
			if ($counter === 0) {
				$counter = $rows; //reset counter
				yield $buffer; //send buffer
				$buffer = ''; //reset buffer
			}
		}
		if ($buffer !== '') yield $buffer; //rest
	}
}
