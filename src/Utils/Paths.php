<?php

declare(strict_types=1);

namespace LLegaz\Redis\Utils;

final class Paths
{
    private static ?string $regex = null;
    private static string $prefix = '';
    private static string $replace = '%root%/';

    public static function init(?string $prefix = null): void
    {
        if ($prefix) {
            self::$prefix = $prefix;
        } elseif (!self::$prefix) {
            self::$prefix = dirname(realpath($_SERVER['SCRIPT_FILENAME']));
        }
    }

    public static function shorten(string $file): string {
        self::init();
        $file = str_replace('\\', '/', $file);
        if (self::$regex !== null) {
            $count = 0;
            $out = preg_replace(self::$regex, '', $file, 1, $count);
            if ($count === 1) {
                return self::$replace . $out;
            }
        }

        $i = 0;
        $f = explode('/', trim($file, '/'));
        $r = explode('/', trim(str_replace('\\', '/', self::$prefix), '/'));
        while (isset($f[$i], $r[$i]) && $f[$i] === $r[$i]) {
            $i++;
        }

        if ($i > 0) {
            $prefix = implode('/', array_slice($f, 0, $i));
            self::$regex = '#^/?' . preg_quote($prefix, '#') . '/#';
        }

        return self::$replace . implode('/', array_slice($f, $i));
    }

    public static function shortenInText(string $text): string
    {
        if (self::$prefix === null) {
            return $text;
        }

        $slash = '/' . self::$prefix . '/';
        $back  = '\\' . str_replace('/', '\\', self::$prefix) . '\\';

        return self::$replace . str_replace([$slash, $back], '', $text);
    }
}