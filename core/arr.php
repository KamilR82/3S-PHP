<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Arr
{
	public static function IsOneDimensional(array $array, bool $speed = false): bool
	{
		if(empty($array)) return true;
		if($speed) return !is_array(reset($array)); //O(1) checks first element only
		foreach($array as $value) if(is_array($value)) return false; //O(n) checks all elements
		return true;
	}

	public static function SortByKeyLen(array &$array, int $order = SORT_DESC): bool //SORT_DESC = longer keys first
	{
		return array_multisort(array_map('strlen', array_keys($array)), $order, $array); //return uksort($array, function ($a,$b) {return strlen($b) - strlen($a);}); //almost same execution time
	}

	public static function Pop(array &$array): void
	{
		unset($array[array_key_last($array)]); //array_pop
	}

	public static function Push(array &$array, array $add): void
	{
		$array = $array + $add; //array_push
	}

	public static function Shift(array &$array): void
	{
		unset($array[array_key_first($array)]); //array_shift WITHOUT REINDEX KEYS !!!
	}

	public static function Unshift(array &$array, array $add): void
	{
		$array = $add + $array; //array_unshift WITHOUT REINDEX KEYS !!!
	}

	public static function Clone(array $array): array
	{
		return array_map(function($item) {
			if (is_array($item)) return self::Clone($item); //recursion
			return is_object($item) ? clone $item : $item;
		}, $array);
	}

	public static function Aggregator(iterable $lines, int $rows = 30): \Generator //<array>
	{
		$counter = $rows;
		$buffer = [];
		foreach ($lines as $line) {
			$buffer[] = $line;
			$counter--;
			if ($counter === 0) {
				$counter = $rows; //reset counter
				yield $buffer; //send buffer
				$buffer = []; //reset buffer
			}
		}
		if ($buffer !== []) yield $buffer; //rest
	}
}
