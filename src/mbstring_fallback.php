<?php
/**
 * Stand-ins for the two mbstring functions the portal uses, for servers where
 * the mbstring extension isn't installed (Railway installs only the extensions
 * listed in composer.json). Where mbstring is present these are never defined.
 *
 * Only UTF-8 is supported, which is all the portal uses.
 */

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        $n = preg_match_all('/./su', $string);
        return $n === false ? strlen($string) : $n; // not valid UTF-8: count bytes
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        if (!preg_match_all('/./su', $string, $m)) {
            return $string === '' ? '' : (string)substr($string, $start, $length ?? PHP_INT_MAX);
        }
        return implode('', array_slice($m[0], $start, $length));
    }
}
