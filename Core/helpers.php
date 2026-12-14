<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /**
     * Escapare pentru afișare în HTML (apărare împotriva XSS, OWASP A05).
     */
    function e(string|int|float|null $valoare): string
    {
        return htmlspecialchars((string) $valoare, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('data_ro')) {
    /** Afișează un moment (stocat în UTC) în ora Moldovei. */
    function data_ro(DateTimeInterface|string|null $data, string $format = 'd.m.Y H:i'): string
    {
        if ($data === null || $data === '') {
            return '—';
        }
        $moment = $data instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($data)
            : new DateTimeImmutable($data, new DateTimeZone('UTC'));

        return $moment->setTimezone(new DateTimeZone('Europe/Chisinau'))->format($format);
    }
}

if (!function_exists('interogare')) {
    /**
     * Șir de interogare pentru linkuri (cu „?” în față), fără valorile nule sau goale.
     *
     * @param array<string,mixed> $parametri
     */
    function interogare(array $parametri): string
    {
        $curati = array_filter($parametri, static fn(mixed $v): bool => $v !== null && $v !== '');

        return $curati === [] ? '' : '?' . http_build_query($curati);
    }
}
