<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Net
{
	public static function Ping(string $host, int $timeout = 1): int //need root access
	{
		$result = -1;
		$socket = socket_create(AF_INET, SOCK_RAW, getprotobyname('icmp'));
		if ($socket !== false) {
			socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array('sec' => $timeout, 'usec' => 0));
			socket_connect($socket, $host, null);
			$ts = microtime(true);
			$package = "\x08\x00\x7d\x4b\x00\x00\x00\x00PingHost"; //ICMP ping packet with a pre-calculated checksum
			socket_send($socket, $package, strLen($package), 0);
			if(socket_read($socket, 255)) {
				$result = microtime(true) - $ts;
			}
			socket_close($socket);
		}
		if($result < 0) return -1;
		return (int)round($result * 1000); //ms
	}

	public static function PingTCP(string $host, int $port = 80, int $timeout = 2): bool
	{
		$result = false;
		$file = fsockopen($host, $port, $errno, $errstr, $timeout); //default protocol: tcp://
		if($file) {
			fclose($file);
			$result = true;
		}
		return $result;
	}

	public static function SendUDP(string $host, int $port, string $data, int $len = 0): int|false
	{
		$result = false;
		if($len == 0) $len = strlen($data);
		$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
		if ($socket !== false) {
			$result = socket_sendto($socket, $data, $len, 0, $host, $port);
			socket_close($socket);
		}
		return $result;
	}
}
