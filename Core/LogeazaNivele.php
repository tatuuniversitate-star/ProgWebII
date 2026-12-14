<?php

declare(strict_types=1);

namespace App\Core;

/** Metodele de comoditate ale unui logger, scrise o singură dată. */
trait LogeazaNivele
{
    /** @param array<string,mixed> $context */
    abstract public function log(string $nivel, string $mesaj, array $context = []): void;

    /** @param array<string,mixed> $context */
    public function debug(string $mesaj, array $context = []): void
    {
        $this->log('debug', $mesaj, $context);
    }

    /** @param array<string,mixed> $context */
    public function info(string $mesaj, array $context = []): void
    {
        $this->log('info', $mesaj, $context);
    }

    /** @param array<string,mixed> $context */
    public function warning(string $mesaj, array $context = []): void
    {
        $this->log('warning', $mesaj, $context);
    }

    /** @param array<string,mixed> $context */
    public function error(string $mesaj, array $context = []): void
    {
        $this->log('error', $mesaj, $context);
    }

    /** @param array<string,mixed> $context */
    public function securitate(string $eveniment, array $context = []): void
    {
        $this->log('securitate', $eveniment, $context);
    }
}
