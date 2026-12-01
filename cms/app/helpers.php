<?php

/** Escape a value for HTML text and quoted attributes. */
function e(string|int|float|null $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
}

/** "165.00" -> "165", "0.50" -> "0.50". */
function money(string|float|null $v): string
{
    if ($v === null || $v === '') {
        return '';
    }
    $f = (float) $v;
    return number_format($f, fmod($f, 1.0) === 0.0 ? 0 : 2);
}

function csrf_field(\Oslo\Http\App $app): string
{
    return '<input type="hidden" name="_csrf" value="' . e(\Oslo\Security\Csrf::token($app->session)) . '">';
}

/** "+974 7018 8064" -> "+97470188064" for tel: links. */
function tel(string $number): string
{
    return preg_replace('/[^0-9+]/', '', $number);
}
