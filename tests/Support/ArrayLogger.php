<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\LogeazaNivele;
use App\Core\LoggerInterface;

/** Logger de test: păstrează evenimentele în memorie, ca să le putem verifica. */
final class ArrayLogger implements LoggerInterface
{
    use LogeazaNivele;

    /** @var list<array{nivel:string,mesaj:string,context:array<string,mixed>}> */
    public array $evenimente = [];

    public function log(string $nivel, string $mesaj, array $context = []): void
    {
        $this->evenimente[] = ['nivel' => $nivel, 'mesaj' => $mesaj, 'context' => $context];
    }

    public function areEveniment(string $nivel, string $mesaj): bool
    {
        foreach ($this->evenimente as $e) {
            if ($e['nivel'] === $nivel && $e['mesaj'] === $mesaj) {
                return true;
            }
        }

        return false;
    }
}
