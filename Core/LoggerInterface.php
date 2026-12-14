<?php

declare(strict_types=1);

namespace App\Core;

interface LoggerInterface
{
    /** @param array<string,mixed> $context */
    public function log(string $nivel, string $mesaj, array $context = []): void;

    /** @param array<string,mixed> $context */
    public function debug(string $mesaj, array $context = []): void;

    /** @param array<string,mixed> $context */
    public function info(string $mesaj, array $context = []): void;

    /** @param array<string,mixed> $context */
    public function warning(string $mesaj, array $context = []): void;

    /** @param array<string,mixed> $context */
    public function error(string $mesaj, array $context = []): void;

    /** Evenimente de securitate (autentificări, refuzuri de acces), într-un jurnal separat. @param array<string,mixed> $context */
    public function securitate(string $eveniment, array $context = []): void;
}
