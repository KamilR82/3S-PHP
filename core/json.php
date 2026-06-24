<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class JSON
{
	public static function IsJsonable(mixed $value): bool
	{
		try {
			json_encode($value, JSON_THROW_ON_ERROR);
			return true;
		} catch (\JsonException) {
			return false;
		}
	}

	public static function Encode(mixed $value, bool $pretty = false): string
	{
		//PDO
		//if ($param instanceof PDOStatement) {
			/*
				echo '[';
				$isFirst = true;

				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					if (!$isFirst) echo ',';
					echo json_encode($row);
					$isFirst = false;
					
					ob_flush();  // Vynúti vypráško bufferu
					flush();     // Vynúti odoslanie k klientu
				}

				echo ']';
			*/
		//}

		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		if($pretty) $flags |= JSON_PRETTY_PRINT;
		return json_encode($value, flags: JSON_THROW_ON_ERROR | $flags);
	}

	public static function IsJson(mixed $value): bool
	{
		if(!is_string($value)) return false;
		return json_validate($value);
	}
	
	public static function Decode(string $json): array
	{
		return json_decode($json, flags: JSON_THROW_ON_ERROR | JSON_OBJECT_AS_ARRAY);
	}
}
