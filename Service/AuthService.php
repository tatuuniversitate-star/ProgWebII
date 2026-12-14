<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Config;
use App\Core\LoggerInterface;
use App\Core\Validator;
use App\Domain\Rol;
use App\Domain\Utilizator;
use App\Exception\ValidationException;
use App\Http\Cookie;
use App\Repository\RememberTokenRepository;
use App\Repository\UtilizatorRepository;
use PDOException;

final class AuthService
{
    public const string COOKIE_REMEMBER = 'muzeu_remember';
    private const int REMEMBER_ZILE = 30;

    private ?string $hashFals = null;

    public function __construct(
        private readonly UtilizatorRepository $utilizatori,
        private readonly RateLimiter $limitator,
        private readonly RememberTokenRepository $remember,
        private readonly LoggerInterface $log,
        private readonly Clock $clock,
        private readonly Config $config,
    ) {}

    /**
     * @param array<string,mixed> $date
     * @throws ValidationException
     */
    public function inregistreaza(array $date): Utilizator
    {
        $v = new Validator($date);
        $nume = $v->sir('nume', 'Numele', 2, 80);
        $email = $v->email();
        $parola = is_string($date['parola'] ?? null) ? $date['parola'] : '';
        $confirmare = is_string($date['parola_confirmare'] ?? null) ? $date['parola_confirmare'] : '';

        $this->valideazaParola($v, $parola, $confirmare, $email);
        if ($email !== null && $this->utilizatori->findByEmail($email) !== null) {
            $v->eroare('email', 'Există deja un cont cu această adresă de e-mail.');
        }
        $v->arunca();

        $utilizator = new Utilizator((string) $nume, (string) $email, $this->hash($parola), Rol::Vizitator, $this->clock->acum());
        try {
            $this->utilizatori->save($utilizator);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ValidationException(['email' => 'Există deja un cont cu această adresă de e-mail.']);
            }
            throw $e;
        }
        $this->log->securitate('cont_creat', ['utilizator' => $utilizator->id, 'rol' => $utilizator->rol->value]);

        return $utilizator;
    }

    /** Parola nouă: lungime, litere + cifre, limita bcrypt de 72 de octeți, confirmare (OWASP A07). */
    private function valideazaParola(Validator $v, string $parola, string $confirmare, ?string $email): void
    {
        if ($parola === '') {
            $v->eroare('parola', 'Parola este obligatorie.');
        } elseif (mb_strlen($parola) < 10) {
            $v->eroare('parola', 'Parola trebuie să aibă cel puțin 10 caractere.');
        } elseif (strlen($parola) > 72) {
            $v->eroare('parola', 'Parola poate avea cel mult 72 de octeți (limita algoritmului bcrypt).');
        } elseif (!preg_match('/\p{L}/u', $parola) || !preg_match('/\d/', $parola)) {
            $v->eroare('parola', 'Parola trebuie să conțină cel puțin o literă și o cifră.');
        } elseif ($email !== null && mb_strtolower($parola) === $email) {
            $v->eroare('parola', 'Parola nu poate fi identică cu adresa de e-mail.');
        } elseif (!hash_equals($parola, $confirmare)) {
            $v->eroare('parola_confirmare', 'Cele două parole nu coincid.');
        }
    }

    /**
     * Schimbarea parolei: cere parola curentă (limitată la 5 încercări / 15 minute) și deconectează
     * celelalte dispozitive („ține-mă minte”).
     *
     * @param array<string,mixed> $date
     * @throws ValidationException
     * @throws \App\Exception\TooManyRequestsException
     */
    public function schimbaParola(Utilizator $utilizator, array $date): void
    {
        $curenta = is_string($date['parola_curenta'] ?? null) ? $date['parola_curenta'] : '';
        $noua = is_string($date['parola'] ?? null) ? $date['parola'] : '';
        $confirmare = is_string($date['parola_confirmare'] ?? null) ? $date['parola_confirmare'] : '';
        $cheie = hash('sha256', 'parola|' . $utilizator->id);
        $this->limitator->verifica($cheie, 5);

        $v = new Validator($date);
        if (!password_verify($curenta, $utilizator->parolaHash)) {
            $this->limitator->esec($cheie);
            $this->log->securitate('parola_curenta_gresita', ['utilizator' => $utilizator->id]);
            $v->eroare('parola_curenta', 'Parola curentă nu este corectă.');
        }
        $this->valideazaParola($v, $noua, $confirmare, $utilizator->email);
        $v->arunca();

        $utilizator->schimbaParola($this->hash($noua));
        $this->utilizatori->save($utilizator);
        $this->limitator->reseteaza($cheie);
        $this->remember->stergeToate((int) $utilizator->id);
        $this->log->securitate('parola_schimbata', ['utilizator' => $utilizator->id]);
    }

    /** @param array<string,mixed> $date */
    public function actualizeazaProfil(Utilizator $utilizator, array $date): void
    {
        $v = new Validator($date);
        $nume = $v->sir('nume', 'Numele', 2, 80);
        $v->arunca();
        $utilizator->nume = (string) $nume;
        $this->utilizatori->save($utilizator);
    }

    /**
     * Verifică datele de autentificare. Întoarce null la eșec, fără să arate dacă
     * e-mailul există (mesaj generic, OWASP A07).
     *
     * @throws \App\Exception\TooManyRequestsException
     */
    public function autentifica(string $email, string $parola, string $ip): ?Utilizator
    {
        $email = mb_strtolower(trim($email));
        $cheieCont = hash('sha256', 'cont|' . $email . '|' . $ip);
        $cheieIp = hash('sha256', 'ip|' . $ip);
        try {
            $this->limitator->verifica($cheieCont, $this->config->int('LOGIN_MAX_ATTEMPTS', 5));
            $this->limitator->verifica($cheieIp, $this->config->int('LOGIN_MAX_ATTEMPTS_IP', 20));
        } catch (\App\Exception\TooManyRequestsException $e) {
            $this->log->securitate('login_blocat', ['ip' => $ip, 'email' => $email]);
            throw $e;
        }

        $utilizator = $email !== '' ? $this->utilizatori->findByEmail($email) : null;
        // Se verifică mereu un hash, chiar dacă utilizatorul nu există: durata răspunsului nu trădează e-mailul.
        $corect = password_verify($parola, $utilizator->parolaHash ?? $this->hashFals());
        if ($utilizator === null || !$corect) {
            $this->limitator->esec($cheieCont);
            $this->limitator->esec($cheieIp);
            $this->log->securitate('login_esuat', ['ip' => $ip, 'email' => mb_substr($email, 0, 190)]);

            return null;
        }

        if (password_needs_rehash($utilizator->parolaHash, PASSWORD_DEFAULT, $this->optiuniHash())) {
            $utilizator->schimbaParola($this->hash($parola));
            $this->utilizatori->save($utilizator);
        }
        $this->limitator->reseteaza($cheieCont);
        $this->log->securitate('login_ok', ['utilizator' => $utilizator->id, 'ip' => $ip]);

        return $utilizator;
    }

    /** Emite cookie-ul „ține-mă minte”: selector public + validator secret (în baza de date doar hash-ul). */
    public function emiteRemember(Utilizator $utilizator, bool $securizat): Cookie
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expira = $this->clock->acum()->modify('+' . self::REMEMBER_ZILE . ' days');
        $this->remember->salveaza($selector, hash('sha256', $validator), (int) $utilizator->id, $expira);

        return new Cookie(self::COOKIE_REMEMBER, $selector . '.' . $validator, $expira->getTimestamp(), '/', $securizat, true, 'Lax');
    }

    /**
     * Autentificare din cookie-ul „ține-mă minte”. Tokenul se rotește la fiecare folosire;
     * un validator greșit pentru un selector existent indică un cookie furat, deci toate
     * sesiunile persistente ale utilizatorului sunt invalidate.
     *
     * @return array{0:Utilizator,1:Cookie}|null
     */
    public function dinCookieRemember(string $valoare, bool $securizat): ?array
    {
        if (preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $valoare, $m) !== 1) {
            return null;
        }
        $inregistrare = $this->remember->gaseste($m[1]);
        if ($inregistrare === null) {
            return null;
        }
        if ($this->dinSql($inregistrare['expira_la']) < $this->clock->acum()) {
            $this->remember->sterge($m[1]);

            return null;
        }
        if (!hash_equals($inregistrare['validator_hash'], hash('sha256', $m[2]))) {
            $this->remember->stergeToate($inregistrare['utilizator_id']);
            $this->log->securitate('remember_furt_suspectat', ['utilizator' => $inregistrare['utilizator_id']]);

            return null;
        }
        $utilizator = $this->utilizatori->find($inregistrare['utilizator_id']);
        $this->remember->sterge($m[1]);
        if ($utilizator === null) {
            return null;
        }

        return [$utilizator, $this->emiteRemember($utilizator, $securizat)];
    }

    public function uitaRemember(?string $valoare): void
    {
        if ($valoare !== null && preg_match('/^([a-f0-9]{24})\./', $valoare, $m) === 1) {
            $this->remember->sterge($m[1]);
        }
    }

    public function hash(string $parola): string
    {
        return password_hash($parola, PASSWORD_DEFAULT, $this->optiuniHash());
    }

    /** @return array{cost:int} */
    private function optiuniHash(): array
    {
        return ['cost' => max(4, min(15, $this->config->int('BCRYPT_COST', 12)))];
    }

    private function hashFals(): string
    {
        return $this->hashFals ??= $this->hash(bin2hex(random_bytes(8)));
    }

    private function dinSql(string $data): \DateTimeImmutable
    {
        return new \DateTimeImmutable($data, new \DateTimeZone('UTC'));
    }
}
