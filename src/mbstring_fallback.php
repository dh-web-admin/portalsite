<?php
/**
 * Stand-ins for the mbstring functions the portal uses (mb_strlen, mb_substr,
 * mb_strtolower), for servers where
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

if (!function_exists('mb_strtolower')) {
    /** ASCII and the accented Latin letters (À–Þ, as in names); other letters are left as they are. */
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        static $latin1 = null;
        if ($latin1 === null) {
            $latin1 = [];
            for ($cp = 0xC0; $cp <= 0xDE; $cp++) {
                if ($cp === 0xD7) continue; // the multiplication sign has no lower case
                $latin1[html_entity_decode('&#' . $cp . ';', ENT_QUOTES, 'UTF-8')] = html_entity_decode('&#' . ($cp + 0x20) . ';', ENT_QUOTES, 'UTF-8');
            }
        }
        return strtr(strtolower($string), $latin1);
    }
}
