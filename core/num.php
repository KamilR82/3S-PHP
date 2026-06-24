<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Num
{
	public static function IsInteger(string|float|int|null $input, bool $sign = true): bool //only integer
	{
		if(is_numeric($input))
		{
			$input = trim(strval($input));
			if($sign) $input = ltrim($input, '+-');
			return ctype_digit(strval($input)); // checks if all of the characters is digits
		}
		return false;
	}

	public static function IsFloat(string|float|int|null $input, bool $sign = true): bool //only float
	{
		if(is_numeric($input))
		{
			$input = trim(strval($input));
			if($sign) $input = ltrim($input, '+-');
			if(preg_match('/^(\d{1,})\.(\d{1,})$/', strval($input))) return true;
		}
		return false;
	}

	public static function ToFloat(string $num): float //'1.999,369€' or '126,564,789.33 m²'
	{
		$num = preg_replace('/[^0-9-.,]/', '', $num); //remove ballast
		$posMinus = strpos($num, '-'); //looking for minus
		$posComma = strrpos($num, ','); //looking for comma
		$posDot = strrpos($num, '.'); //looking for dot
		$sep = (($posDot > $posComma) && $posDot) ? $posDot : ((($posComma > $posDot) && $posComma) ? $posComma : false);
		if(!$sep) $num = preg_replace('/[^0-9]/', '', $num);
		else $num = preg_replace('/[^0-9]/', '', substr($num, 0, $sep)).'.'.preg_replace('/[^0-9]/', '', substr($num, $sep+1, strlen($num)));
		if($posMinus === 0) $num = '-'.$num; //add minus sign
		return floatval($num); //floatval allow only decimal dot
	}

	public static function ToPercent(float $num, float $denominator, int $decimals = 2, bool $plus_sign = false, string $unit_symbol = '&nbsp;%'): string
	{
		if($denominator > 0)
		{
			$percent = 100 * $num / $denominator;
			if($plus_sign && $percent != 0.0) return sprintf('%+.'.$decimals.'f%s', $percent, $unit_symbol); //with plus sign
			else return number_format($percent, $decimals, ',', '&nbsp;').$unit_symbol; //without plus sign
		}
		else return '&mdash;';
	}

	public static function ToCurrency(string|int|float|null $amount, ?string $currency = null, bool $dash = false): string
	{
		if(Any::IsEmpty($amount)) $amount = '&mdash;';
		elseif(is_numeric($amount))
		{
			$amount = floatval($amount);
			if($dash && $amount == 0) $amount = '&mdash;';
			else
			{
				$fmt = new \NumberFormatter(App::Env('APP_LOCALE'), \NumberFormatter::CURRENCY);
				if(is_null($currency)) $currency = $fmt->getSymbol(\NumberFormatter::INTL_CURRENCY_SYMBOL); //3-letter ISO 4217
				$amount = $fmt->formatCurrency($amount, $currency);
			}
		}
		return $amount;
	}
}
