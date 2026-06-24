<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Any
{
	public static function IsEmpty(mixed $value, bool $trim = true): bool
	{
		return $value === null || ($trim ? trim(strval($value)) : strval($value)) === ''; //NOT like empty(0)
	}

	public static function NotEmpty(mixed $value, bool $trim = true): bool
	{
		return $value !== null && ($trim ? trim(strval($value)) : strval($value)) !== ''; //NOT like !empty(0)
	}

	public static function IsBool(mixed $value): bool
	{
		return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE) !== null;
	}

	public static function ToBool(mixed $value, ?bool $default = null): ?bool
	{
		return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE) ?? $default;
	}

	public static function ToBoolOnly(mixed $value): bool
	{
		return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_REQUIRE_SCALAR);
	}

	public static function IsInt(mixed $value): bool
	{
		return filter_var($value, FILTER_VALIDATE_INT, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE | FILTER_FLAG_ALLOW_HEX) !== null;
	}

	public static function ToInt(mixed $value, ?int $default = null): ?int
	{
		return filter_var($value, FILTER_VALIDATE_INT, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE | FILTER_FLAG_ALLOW_HEX) ?? $default;
	}

	public static function IsFloat(mixed $value): bool
	{
		return filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE | FILTER_FLAG_ALLOW_THOUSAND) !== null;
	}

	public static function ToFloat(mixed $value, ?float $default = null): ?float
	{
		return filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_REQUIRE_SCALAR | FILTER_NULL_ON_FAILURE | FILTER_FLAG_ALLOW_THOUSAND) ?? $default;
	}

	public static function IsStringable(mixed $value): bool
	{
		return $value instanceof Stringable || is_scalar($value);
	}

	public static function ToStr(mixed $value, ?string $default = null): string
	{
		if ($value === null) return $default ?? '[NULL]';
		if (self::IsStringable($value)) return strval($value); //stringable (true = "1", false = "")
		Data::ToJson($value);
	}
}
