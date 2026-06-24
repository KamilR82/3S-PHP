<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Math
{
	public static function SMA(array $data, int $window = 3): array
	{
		$count = count($data);
		if ($window < 1 || $window > $count) throw new \InvalidArgumentException('Invalid window value');

		$invWindow = 1.0 / $window;

		$sum = 0.0;
		for ($i = 0; $i < $window; $i++) $sum += $data[$i]; //first window sum
		$result = [$sum * $invWindow];

		for ($i = $window; $i < $count; $i++) {
			$sum += $data[$i] - $data[$i - $window];
			$result[] = $sum * $invWindow;
		}

		return $result;
	}

	public static function EMA(array $data, int $window = 3): array
	{
		$count = count($data);
		if ($window < 1 || $window > $count) throw new \InvalidArgumentException('Invalid window value');

		$alpha = 2.0 / ($window + 1); //smoothing factor
		$oneMinusA = 1.0 - $alpha;

		$sum = 0.0;
		for ($i = 0; $i < $window; $i++) $sum += $data[$i]; //first window sum
		$lastEma = $sum / $window;
		$result = [$lastEma];

		for ($i = $window; $i < $count; $i++) {
			$lastEma = ($data[$i] * $alpha) + ($lastEma * $oneMinusA); //EMA = (Price * alpha) + (PreviousEMA * (1 - alpha))
			$result[] = $lastEma;
		}

		return $result;
	}

	public static function Median(array $data, int $window = 3): array
	{
		$count = count($data);
		if ($window < 3 || $window > $count || $window % 2 === 0) throw new \InvalidArgumentException('Invalid window value');

		$mid = $window >> 1; //(int)($window / 2);

		//SLOW
		/*
		$result = [];
		$count -= $window;
		for ($i = 0; $i <= $count; $i++) {
			$slice = array_slice($data, $i, $window);
			sort($slice);
			$result[] = $slice[$mid];
		}
		*/

		//FAST
		$sorted = array_slice($data, 0, $window);
		sort($sorted);
		$result[] = $sorted[$mid];

		for ($i = $window; $i < $count; $i++) {
			$in = $data[$i];
			$out = $data[$i - $window];

			$lo = 0;
			$hi = $window - 1;
			while ($lo < $hi) {
				$m = ($lo + $hi) >> 1;
				if ($sorted[$m] < $out) $lo = $m + 1;
				else $hi = $m;
			}
			array_splice($sorted, $lo, 1);

			$lo = 0;
			$hi = $window - 2;
			while ($lo <= $hi) {
				$m = ($lo + $hi) >> 1;
				if ($sorted[$m] <= $in) $lo = $m + 1;
				else $hi = $m - 1;
			}
			array_splice($sorted, $lo, 0, [$in]);

			$result[] = $sorted[$mid];
		}

		return $result;
	}

	public static function RSI(array $data, int $window = 14): array
	{
		$count = count($data);
		if ($window < 1 || $window >= $count) throw new \InvalidArgumentException('Invalid window value');

		$invWindow = 1.0 / $window;
		$oneMinusInvWindow = 1.0 - $invWindow;

		$gains = 0.0;
		$losses = 0.0;

		for ($i = 1; $i <= $window; $i++) {
			$diff = (float)$data[$i] - (float)$data[$i - 1];
			if ($diff > 0) $gains += $diff;
			else $losses -= $diff;
		}

		$avgGain = $gains * $invWindow;
		$avgLoss = $losses * $invWindow;

		$results[] = ($avgLoss == 0) ? 100.0 : 100.0 * $avgGain / ($avgLoss + $avgGain); //100.0 - (100.0 / (1.0 + ($avgGain / $avgLoss)));

		for ($i = $window + 1; $i < $count; $i++) {
			$diff = (float)$data[$i] - (float)$data[$i - 1];

			$currentGain = $diff > 0 ? $diff : 0.0;
			$currentLoss = $diff < 0 ? -$diff : 0.0;

			//Wilder’s Smoothing: Avg = ((PrevAvg * (W-1)) + Current) / W
			$avgGain = ($avgGain * $oneMinusInvWindow) + ($currentGain * $invWindow);
			$avgLoss = ($avgLoss * $oneMinusInvWindow) + ($currentLoss * $invWindow);

			$results[] = ($avgLoss == 0) ? 100.0 : 100.0 * $avgGain / ($avgLoss + $avgGain); //100.0 - (100.0 / (1.0 + ($avgGain / $avgLoss)));
		}

		return $results;
	}

	public static function Deviation(array $data, int $window = 3): array
	{
		$count = count($data);
		if ($window < 2 || $window > $count) throw new \InvalidArgumentException('Invalid window value');

		$sum = 0.0;
		$sqSum = 0.0;

		for ($i = 0; $i < $window; $i++) {
			$val = (float)$data[$i];
			$sum += $val;
			$sqSum += $val * $val;
		}

		$invWindow = 1.0 / $window;

		$variance = ($sqSum - ($sum * $sum * $invWindow)) * $invWindow;
		$results[] = sqrt(max(0.0, $variance));

		for ($i = $window; $i < $count; $i++) {
			$in = (float)$data[$i];
			$out = (float)$data[$i - $window];

			$sum += $in - $out;
			$sqSum += ($in * $in) - ($out * $out);

			$variance = ($sqSum - ($sum * $sum * $invWindow)) * $invWindow;
			$results[] = sqrt(max(0.0, $variance));
		}

		return $results;
	}

	public static function Bollinger(array $data, int $window = 20, float $multiplier = 2.0): array
	{
		$sma = self::SMA($data, $window);
		$stdDev = self::Deviation($data, $window);

		$upper = [];
		$lower = [];

		foreach ($sma as $i => $mean) {
			$offset = $multiplier * $stdDev[$i];
			$upper[] = $mean + $offset;
			$lower[] = $mean - $offset;
		}

		return [
			'middle' => $sma,
			'upper' => $upper,
			'lower' => $lower
		];
	}

	public static function MACD(array $data, int $fast = 12, int $slow = 26, int $signal = 9): array {
		$fastEma = self::EMA($data, $fast);
		$slowEma = self::EMA($data, $slow);

		$macdLine = [];

		$offset = $slow - $fast;
		$fastCount = count($fastEma);
		for ($i = $offset, $j = 0; $i < $fastCount; $i++, $j++) {
			$macdLine[] = $fastEma[$i] - $slowEma[$j];
		}

		$signalLine = self::EMA($macdLine, $signal);

		$resultMacd = [];
		$resultSignal = [];
		$histogram = [];

		$sigOffset = $signal - 1;
		$macdCount = count($macdLine);
		for ($i = $sigOffset, $j = 0; $i < $macdCount; $i++, $j++) {
			$m = $macdLine[$i];
			$s = $signalLine[$j];
			$resultMacd[] = $m;
			$resultSignal[] = $s;
			$histogram[] = $m - $s;
		}

		return [
			'macd' => $resultMacd,
			'signal' => $resultSignal,
			'histogram' => $histogram
		];
	}

	public static function Ichimoku(array $highs, array $lows, int $tenkanPeriod = 9, int $kijunPeriod = 26): array
	{
		$count = count($highs);
		if ($count !== count($lows)) throw new \InvalidArgumentException('Highs and Lows arrays must have the same length');
		if ($count < $kijunPeriod) throw new \InvalidArgumentException('Data count is less than the longest period');

		$tenkan = [];
		$kijun = [];

		// Tenkan-sen
		for ($i = $tenkanPeriod - 1; $i < $count; $i++) {
			$sliceH = array_slice($highs, $i - $tenkanPeriod + 1, $tenkanPeriod);
			$sliceL = array_slice($lows, $i - $tenkanPeriod + 1, $tenkanPeriod);
			$tenkan[] = (max($sliceH) + min($sliceL)) / 2.0;
		}

		// Kijun-sen
		for ($i = $kijunPeriod - 1; $i < $count; $i++) {
			$sliceH = array_slice($highs, $i - $kijunPeriod + 1, $kijunPeriod);
			$sliceL = array_slice($lows, $i - $kijunPeriod + 1, $kijunPeriod);
			$kijun[] = (max($sliceH) + min($sliceL)) / 2.0;
		}

		$offset = $kijunPeriod - $tenkanPeriod;
		$finalTenkan = array_slice($tenkan, $offset);

		return [
			'tenkan' => $finalTenkan,
			'kijun' => $kijun
		];
	}
}
