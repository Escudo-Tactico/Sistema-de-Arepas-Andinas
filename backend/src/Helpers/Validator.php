<?php

namespace App\Helpers;

class Validator
{
    public static function validUsername(string $usuario): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9_]{3,20}$/', $usuario);
    }

    public static function validEmail(string $correo): bool
    {
        return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function validPassword(string $clave): bool
    {
        return strlen($clave) >= 10
            && preg_match('/[A-Z]/', $clave)
            && preg_match('/[a-z]/', $clave)
            && preg_match('/[0-9]/', $clave);
    }

    public static function slugify(string $text): string
    {
        $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text);
        $text = preg_replace('/[^a-zA-Z0-9]+/', '-', strtolower($text));
        return trim($text, '-');
    }
}