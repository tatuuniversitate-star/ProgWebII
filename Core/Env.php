<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Citește fișierul .env. Variabilele din mediul real (Docker, PHP-FPM, server)
 * au prioritate față de fișier, ca în producție secretele să nu stea în cod.
 */
final class Env
{
    /** @return array<string,string> */
    public static function parse(string $continut): array
    {
        $variabile = [];
        foreach (preg_split('/\R/', $continut) ?: [] as $linie) {
            $linie = trim($linie);
            if ($linie === '' || str_starts_with($linie, '#')) {
                continue;
            }
            if (!preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $linie, $m)) {
                continue;
            }
            $valoare = trim($m[2]);
            if (preg_match('/^"(.*)"/', $valoare, $q)) {
                $valoare = stripcslashes($q[1]);
            } elseif (preg_match("/^'(.*)'/", $valoare, $q)) {
                $valoare = $q[1];
            } else {
                $valoare = trim((string) preg_replace('/\s+#.*$/', '', $valoare));
            }
            $variabile[$m[1]] = $valoare;
        }

        return $variabile;
    }

    /** @return array<string,string> */
    public static function incarca(string $fisier): array
    {
        $variabile = is_file($fisier) ? self::parse((string) file_get_contents($fisier)) : [];
        foreach (getenv() as $cheie => $valoare) {
            $variabile[$cheie] = $valoare;
        }

        return $variabile;
    }
}
