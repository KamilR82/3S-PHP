<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class CSV //Comma-Separated Values
{
	private static string $separator = ',';
	private static string $enclosure = '"';
	private static string $escape = ''; //dont change !!!

	public static function SetSeparator(string $separator = ','): void
	{
		self::$separator = $separator;
	}

	public static function SetEnclosure(string $enclosure = '"'): void
	{
		self::$enclosure = $enclosure;
	}

	private static function str_getcsv(string $line): array
	{
        return str_getcsv($line, self::$separator, self::$enclosure, self::$escape);
	}

	public static function Read(string $file, bool $header = false): \Generator //one by one
	{
		$gen = FS::Reader($file, skipEmptyLines: true); //read file

		if($header) {
			$header = self::str_getcsv($gen->current()); //first line is header
			$gen->next(); //skip first line
			while ($gen->valid()) {
				yield array_combine($header, self::str_getcsv($gen->current())); //combine header with values
				$gen->next();
			}
		} else foreach($gen as $line) yield self::str_getcsv($line);
	}

	public static function ReadAll(string $file, bool $preserve_keys = false): array
	{
		return iterator_to_array(self::Read($file), preserve_keys: $preserve_keys);
	}

	public static function GetHeader(\Generator $gen): array
	{
		return array_keys($gen->current()); //get keys
	}

	private static function str_putcsv(array $fields): string
	{
		$handle = fopen('php://memory', 'r+');
		fputcsv($handle, $fields, self::$separator, self::$enclosure, self::$escape);
		rewind($handle);
		$line = rtrim(stream_get_contents($handle), "\r\n");
		fclose($handle);
        return $line;
	}

	public static function Write(string $file, iterable $data, ?bool $clear = null): void //iterable = iterable|array
	{
		//One-dimensional
		if(Arr::IsOneDimensional($data)) FS::Writer($file, [CSV::str_putcsv((array)$data)], $clear ?? false); //default append one line

		//Multi-dimensional
		$lines = (static function() use ($data): \Generator {
			foreach($data as $row) yield self::str_putcsv((array)$row); //CSV::str_putcsv
		})();
		FS::Writer($file, $lines, $clear ?? true); //default clear & write all
	}
}
