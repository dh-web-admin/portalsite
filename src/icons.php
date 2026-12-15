<?php
/**
 * Inline outline icons (Lucide) from assets/icons/<name>.svg.
 *
 * Inlined rather than linked with <img> so the icon takes the text colour
 * (stroke="currentColor") and can be styled with CSS.
 */

function portal_icon(string $name, string $class = 'icon'): string
{
    static $cache = [];
    if (!preg_match('/^[a-z0-9-]+$/', $name)) return '';
    if (!array_key_exists($name, $cache)) {
        $svg = @file_get_contents(PORTAL_ROOT . '/assets/icons/' . $name . '.svg');
        if ($svg === false) {
            error_log("portal_icon: missing assets/icons/$name.svg");
            $cache[$name] = '';
        } else {
            $svg = preg_replace('/<!--.*?-->\s*/s', '', $svg);         // licence comment
            $svg = preg_replace('/\s+class="[^"]*"/', '', $svg, 1);     // Lucide's own class
            $cache[$name] = trim(preg_replace('/\s+/', ' ', $svg));
        }
    }
    if ($cache[$name] === '') return '';
    $attrs = ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true" focusable="false"';
    return preg_replace('/^<svg/', '<svg' . $attrs, $cache[$name], 1);
}
