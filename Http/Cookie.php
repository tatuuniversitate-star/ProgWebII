<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Cookie
{
    public function __construct(
        public string $nume,
        public string $valoare,
        public int $expira = 0,
        public string $cale = '/',
        public bool $securizat = false,
        public bool $httpOnly = true,
        public string $sameSite = 'Lax',
    ) {}

    /** Cookie care îl șterge pe cel existent. */
    public static function sters(string $nume, bool $securizat = false): self
    {
        return new self($nume, '', time() - 3600, securizat: $securizat);
    }
}
