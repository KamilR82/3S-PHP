<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//Be careful when using the strtotime() function because produces different output on 32 and 64 bit systems.
//strtotime("0000-00-00 00:00:00") returns FALSE on a 32 bit system and returns -62169955200 on a 64 bit system.
//Range is from 1.1.1970 00:00:00 UTC to 19.1.2038 03:14:07 UTC on a 32 bit system (Minimum is 13.12.1901 20:45:54 UTC for some platforms and php versions)
//For 64-bit versions of PHP, the valid range of a timestamp is effectively infinite (thats ok)

final class DT
{
	use Patterns;

	public static function IsDate(?string $str, bool $trim = true): bool
	{
		if(Str::IsEmpty($str, trim: $trim)) return false;
		if($trim) $str = trim($str);
		if(preg_match('/'.self::pattern_date_eu.'/', $str)) return true;
		if(preg_match('/'.self::pattern_date_us.'/', $str)) return true;
		return false; //not date
	}

	public static function Diff(?string $origin = 'now', ?string $target = 'now', bool $strict = true): ?int //$strict = compare only dates without time (set false for compare timestamps)
	{
		$origin = date_create($origin ?: 'now');
		$target = date_create($target ?: 'now');
		if($origin && $target)
		{
			if($strict)
			{
				$origin->setTime(0, 0);
				$target->setTime(0, 0);
			}
			$interval = date_diff($origin, $target);
			return intval($interval->format('%R%a'));
		}
		else return null;
	}

	//https://en.wikipedia.org/wiki/List_of_date_formats_by_country
	//https://www.w3schools.com/php/func_date_date_format.asp
	//$format:
	//j.n.Y = d.m.year //DMY - EU, Africa, Central & South America
	//Y-m-d = YEAR-MM-DD //YMD - US, China
	//m/d/Y = MM/DD/YEAR //MDY - some countries
	//W l(lowercase 'L') = week no. Monday
	public static function Conv(?string $input = 'now', string $format = 'Y-m-d', string $invalid = '', string $modify = ''): string
	{
		if(Str::IsEmpty($input)) return $invalid;

		$date = date_create($input); //accept EU or US date format or 'now' ('today' not set time)
		if($date === false) return $invalid;
		if(date_format($date, 'y') < 0) return $invalid; // date_create('0000-00-00') set year to -1 on some PHP versions

		if($date)
		{
			if(Str::NotEmpty($modify)) date_modify($date, $modify); //'+1 week' etc
			$output_date = date_format($date, $format);
			return Lang::Date($output_date);
		}
		else return $invalid;
	}

	public static function IsWeekend(string $date): bool
	{
		return intval(DT::Conv($date, 'N', '0')) > 5;
	}

	public static function ToHours(int $seconds, string $append = 'h', bool $dash = true): string //seconds to hours
	{
		if($dash && $seconds == 0) return '&mdash;';
		return number_format($seconds / 3600, 2, ',', ' ').'&nbsp;'.$append;
	}

	public static function Seconds(?int $seconds, bool $negative = false): string //replacement for SQL function SEC_TO_TIME because have limit 838:59:59 (1 month) !!!
	{
		$output = '';
		if(is_null($seconds)) $output = sprintf('%02d:%02d:%02d', 0, 0, 0);
		else
		{
			if($seconds < 0)
			{
				$negative = true;
				$seconds = abs($seconds);
			}

			if($seconds >= 432000) //5 or more days (5*24*60*60)
			{
				return self::Days(intdiv($seconds, 86400), $negative); //divint will round to the closest number
			}
			elseif($seconds >= 172800) //2 or more days (2*24*60*60)
			{
				$hours = intval(floor($seconds / 3600));
				$days = intval(floor($hours / 24));
				$hours %= 24;
				$output = sprintf('%d %s', $days, Lang::Get('day', $days));
				if($hours) $output .= sprintf(' %02d h', $hours);
			}
			else //less than 2 days
			{
				$hours = intval(floor($seconds / 3600));
				$mins = intval(floor($seconds / 60)) % 60;
				$secs = $seconds % 60;
				$output = sprintf('%02d:%02d:%02d', $hours, $mins, $secs);
			}
		}
		if($negative) $output = '-'.$output; //dont use &minus;
		return $output;
	}

	public static function Days(?int $days, bool $negative = false): string
	{
		$output = '';
		if(!is_null($days))
		{
			if($days == 0) return sprintf('%d %s', $days, Lang::Get('day', $days));

			if($days < 0)
			{
				$negative = true;
				$days = abs($days);
			}

			if($days >= 730) //2 or more years (2*365)
			{
				$years = intval(floor($days / 365)); //$years = round($days / 365, 1);
				$output = sprintf('%d %s', $years, Lang::Get('year', $years)); //return sprintf('%.1f %s', $years, Lang::Get('year', $years));
			}
			elseif($days >= 56) //2 or more months (2*4*7)
			{
				$months = intval(floor($days / 28)); //$months = round($days / 28, 1);
				$output = sprintf('%d %s', $months, Lang::Get('month', $months)); //return sprintf('%.1f %s', $months, Lang::Get('month', $months));
			}
			else
			{
				$output = sprintf('%d %s', $days, Lang::Get('day', $days));
			}
		}
		if($negative) $output = '-'.$output; //dont use &minus;
		return $output;
	}
}
