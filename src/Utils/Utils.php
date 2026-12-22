<?php

declare(strict_types=1);

namespace LLegaz\Redis\Utils;

class Utils
{
    /**
     * @todo clean dupplicates with LLegaz\Cache Utils
     */

    /**
     * return time to live in seconds
     *
     * @param \DateInterval $ttl
     * @return int
     */
    public static function dateIntervalToSeconds(\DateInterval $ttl): int
    {
        $reference = new \DateTimeImmutable();
        $endTime = $reference->add($ttl);

        return $endTime->getTimestamp() - $reference->getTimestamp();
    }

    public static function benchmark(callable $callback, array $params = []): string
    {
        $startTime = microtime(true);
        call_user_func_array($callback, $params);
        $endTime = microtime(true);

        return sprintf('%.9f seconds', $endTime - $startTime);
    }

    public static function formatException(\Throwable $e): array
 {
        $out = [];
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            $out[] = [
                'class' => $x::class,
                'file' => Paths::shorten($x->getFile()),
                'message' => Paths::shortenInText($x->getMessage()),
                'line' => $x->getLine(),
                'trace' => array_map(
                        fn(array $f) => ['file' => isset($f['file']) ? Paths::shorten($f['file']) : null] + $f,
                        $x->getTrace(),
                ),
            ];
        }

        return $out;
    }
}
