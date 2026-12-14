<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Validator;
use App\Domain\Utilizator;
use App\Repository\ApiTokenRepository;
use App\Repository\UtilizatorRepository;
use DateTimeImmutable;
use DateTimeZone;

/** Tokenuri Bearer pentru API: aleatoare (CSPRNG), afișate o singură dată, păstrate doar ca hash SHA-256. */
final class TokenService
{
    public const string PREFIX = 'mv_';

    public function __construct(
        private readonly ApiTokenRepository $tokenuri,
        private readonly UtilizatorRepository $utilizatori,
        private readonly Clock $clock,
    ) {}

    /**
     * @param array<string,mixed> $date
     * @return array{token:string,expira_la:DateTimeImmutable}
     */
    public function emiteDinFormular(Utilizator $utilizator, array $date): array
    {
        $v = new Validator($date);
        $nume = $v->sir('denumire', 'Denumirea tokenului', 2, 80);
        $zile = $v->intreg('zile', 'Valabilitatea', 1, 365, true);
        $v->arunca();

        return $this->emite($utilizator, (string) $nume, (int) $zile);
    }

    /** @return array{token:string,expira_la:DateTimeImmutable} */
    public function emite(Utilizator $utilizator, string $nume, int $zile = 30): array
    {
        $token = self::PREFIX . bin2hex(random_bytes(32));
        $acum = $this->clock->acum();
        $expira = $acum->modify('+' . max(1, min(365, $zile)) . ' days');
        $this->tokenuri->salveaza((int) $utilizator->id, $nume, hash('sha256', $token), $acum, $expira);

        return ['token' => $token, 'expira_la' => $expira];
    }

    public function autentifica(string $token): ?Utilizator
    {
        if (preg_match('/^' . self::PREFIX . '[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }
        $inregistrare = $this->tokenuri->dupaHash(hash('sha256', $token));
        if ($inregistrare === null) {
            return null;
        }
        $acum = $this->clock->acum();
        if (new DateTimeImmutable($inregistrare['expira_la'], new DateTimeZone('UTC')) <= $acum) {
            return null;
        }
        if ($inregistrare['ultima_folosire'] === null
            || new DateTimeImmutable($inregistrare['ultima_folosire'], new DateTimeZone('UTC')) < $acum->modify('-5 minutes')) {
            $this->tokenuri->marcheazaFolosit($inregistrare['id'], $acum);
        }

        return $this->utilizatori->find($inregistrare['utilizator_id']);
    }

    public function revoca(Utilizator $utilizator, int $idToken): bool
    {
        return $this->tokenuri->sterge($idToken, (int) $utilizator->id);
    }

    /** @return list<array{id:int,nume:string,creat_la:string,expira_la:string,ultima_folosire:?string}> */
    public function lista(Utilizator $utilizator): array
    {
        return $this->tokenuri->dinUtilizator((int) $utilizator->id);
    }
}
