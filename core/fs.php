<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

/*
Path begin:
for PHP:
	without / → relative to where the PHP script is executed
	with / → absolute from the root of the filesystem (not web document root!)
for HTML:
	with / → web document root (not filesystem root!)
	with './' same as '' → relative to where the HTML script is executed
*/

final class FS
{
	private static function RemSuffix(string &$file): string
	{
		$suffix = '';
		$qm = strpos($file, '?');
		if ($qm !== false) {
			$suffix = substr($file, $qm);
			$file = substr($file, 0, $qm);
		}
		return $suffix;
	}

	public static function AddVersion(string $file, string $key = 'version'): string
	{
		$suffix = self::RemSuffix($file);
		if (file_exists($file)) {
			$version = filemtime($file); //get file modification time
			$file .= $suffix;
			if($version !== false) $file = Request::Modify([$key => $version], $file);
		} else $file .= $suffix;
		return $file;
	}

	public static function Normalize(string $path): string
	{
		$path = str_replace('\\', '/', $path); //normalize slashes
		$path = preg_replace('~(?<!:)//+~', '/', $path); //remove duplicates
		$path = rtrim($path, '/'); //remove last slash
		return $path;
	}

	public static function JoinPaths(string $base, string ...$paths): string
	{
		foreach($paths as $path) {
			if($path !== '') {
				if($base !== '') $base .= '/';
				$base .= $path;
			}
		}
		return self::Normalize($base);
	}

	public static function Lookup(string &$file, string $dir = ''): ?bool
	{
		if(filter_var($file, FILTER_VALIDATE_URL)) return null; //dont lookup for full url

		$suffix = self::RemSuffix($file);

		//exact path
		if(file_exists($file)) {
			$file .= $suffix;
			return true;
		}

		//relative path
		$path = FS::JoinPaths($dir, $file);
		if(file_exists($path)) {
			$file = $path . $suffix;
			return true;
		}

		//absolute path
		$path = FS::JoinPaths(DIR_ROOT, DIR_WORK, $dir, $file);
		if(file_exists($path)) {
			$file = $path . $suffix;
			return true;
		}

		//root path
		$path = FS::JoinPaths(DIR_ROOT, $dir, $file);
		if(file_exists($path)) {
			$file = $path . $suffix;
			return true;
		}

		return false;
	}

	public static function IsSubPath(string $subPath, string $parentPath, bool $equal = true): bool
	{
		self::RemSuffix($subPath);
		self::RemSuffix($parentPath);

		$subPath    = self::Normalize(realpath($subPath) ?: $subPath);
		$parentPath = self::Normalize(realpath($parentPath) ?: $parentPath);
		
		if($equal === false && $parentPath === $subPath) return false; //equal path return false
		return str_starts_with($subPath, $parentPath); //equal path return true
	}

	public static function PathToUrl(string $subPath, string $parentPath = DIR_ROOT, bool $domain = false): string //FS root -> WEB root
	{
		$suffix = self::RemSuffix($subPath);
		self::RemSuffix($parentPath);

		$realSubPath = self::Normalize(realpath($subPath) ?: $subPath);
		$parentPath = self::Normalize(realpath($parentPath) ?: $parentPath);

		if(str_starts_with($realSubPath, $parentPath)) {
			$subPath = mb_substr($realSubPath, mb_strlen($parentPath));
			$subPath = '/' . ltrim($subPath, '/'); //path begins with '/' in HTML means web root
			if($domain) $subPath = FS::JoinPaths(Request::GetProtocol(), constant('DOMAIN'), $subPath); //add domain
		}
		return $subPath . $suffix;
	}

	public static function Listing(string $path, ?bool $files = null): \Generator // <\SplFileInfo>
	{
		if (!is_dir($path)) throw new \InvalidArgumentException("Path `$path` is not a valid directory.");
		try {
			$iterator = new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS);
			foreach ($iterator as $item) {
				if (match($files) {
					null => true, //both
					true => $item->isFile(), //files
					false => $item->isDir(), //dirs
				}) yield $item;
			}
		} catch (\UnexpectedValueException $e) {
			throw new \RuntimeException("Failed to read directory `$path`: " . $e->getMessage(), 0, $e);
		} finally {
			$iterator = null; //release object
		}
	}

	public static function Reader(string $path, bool $skipEmptyLines = false): \Generator // <string>
	{
		$handle = fopen($path, 'r');
		if ($handle === false) throw new \RuntimeException("Cannot open file: $path");
		try {
			while (($line = fgets($handle)) !== false) {
				$processed = rtrim($line, "\r\n");
				if ($skipEmptyLines && trim($processed) === '') continue;
				yield $processed; //line
			}
		} finally {
			fclose($handle);
		}
	}

	public static function Writer(string $path, iterable $lines, bool $clear = false): void
	{
		$handle = fopen($path, $clear ? 'w' : 'a');
		if ($handle === false) throw new \RuntimeException("Cannot open file for writing: $path");
		try {
			foreach (Str::Aggregator($lines) as $chunk) {
				if (fwrite($handle, $chunk) === false) throw new \RuntimeException("Write failed: $path");
			}
		} finally {
			fclose($handle);
		}
	}
}
