<?php

declare(strict_types=1);

namespace LLegaz\Redis\Utils;

final class Paths
{
    private static ?string $regex = null;
    private static string $prefix = '';
    private static string $replace = '%root%/';
    /** @var array<string> $halt */
    private static array $halt = ['src', 'vendor', 'tests'];

    public static function init(?string $prefix = null): void
    {
        if ($prefix) {
            self::$prefix = $prefix;
        } elseif (!self::$prefix) {
            self::$prefix = dirname(realpath($_SERVER['SCRIPT_FILENAME']));
        }
    }

    public static function shorten(string $file): string
    {
        self::init();
        $file = str_replace('\\', '/', $file);
        if (self::$regex !== null) {
            $out = preg_replace(
                '#^' . self::$regex . '$#',
                ' ' . self::$replace . '/',
                $file,
                1,
                $count
            );
            if ($count === 1) {
                return $out;
            }
        }

        $i = 0;
        $f = explode('/', trim($file, '/'));
        $p = explode('/', trim(str_replace('\\', '/', self::$prefix), '/'));
        while (isset($f[$i], $p[$i]) && $f[$i] === $p[$i]) {
            if (in_array($f[$i], self::$halt)) {
                break;
            }
            $i++;
        }

        if ($i > 0) {
            $prefix = implode('/', array_slice($f, 0, $i));
            self::$regex = '/' . preg_quote($prefix, '#');
        }

        return self::$replace . implode('/', array_slice($f, $i));
    }

    public static function shortenInText(string $text): string
    {
        if (self::$regex === null) {
            return $text;
        }

        return preg_replace(
            '#\s+' . self::$regex . '/?#',
            ' ' . self::$replace,
            $text
        );
    }
}
