<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Utilizator;
use App\Exception\AppException;
use JsonException;

final class Request
{
    public const int CORP_MAXIM = 1048576;

    /** Calea atribuită cererilor cu URL malformat (caractere de control, UTF-8 invalid): nu corespunde niciunei rute, deci dă 404. */
    public const string CALE_INVALIDA = '/__cale_invalida__';

    /** Utilizatorul autentificat; îl setează doar nucleul aplicației, după verificarea sesiunii sau a tokenului. */
    public private(set) ?Utilizator $utilizator = null;

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,mixed> $fisiere
     * @param array<string,string> $cookie
     * @param array<string,mixed> $server
     */
    public function __construct(
        public readonly string $metoda,
        public readonly string $cale,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $fisiere = [],
        public readonly array $cookie = [],
        public readonly array $server = [],
        public readonly string $corp = '',
        public readonly bool $incredeProxy = false,
    ) {}

    public static function dinGlobale(bool $incredeProxy = false): self
    {
        $server = $_SERVER;
        $corp = '';
        $tip = strtolower((string) ($server['CONTENT_TYPE'] ?? ''));
        if (str_contains($tip, 'json')) {
            $corp = (string) file_get_contents('php://input', false, null, 0, self::CORP_MAXIM + 1);
        }

        return new self(
            strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')),
            self::normalizeazaCale((string) ($server['REQUEST_URI'] ?? '/')),
            $_GET,
            $_POST,
            $_FILES,
            array_map('strval', array_filter($_COOKIE, 'is_string')),
            $server,
            $corp,
            $incredeProxy,
        );
    }

    /**
     * Construiește o cerere în teste sau în scripturi.
     *
     * @param array<string,mixed> $post
     * @param array<string,string> $antete
     * @param array<string,string> $cookie
     * @param array<string,mixed> $fisiere
     * @param array<string,mixed> $server
     */
    public static function creeaza(
        string $metoda,
        string $uri,
        array $post = [],
        array $antete = [],
        array $cookie = [],
        string $corp = '',
        array $fisiere = [],
        array $server = [],
    ): self {
        $query = [];
        $parti = explode('?', $uri, 2);
        if (isset($parti[1])) {
            parse_str($parti[1], $query);
        }
        foreach ($antete as $nume => $valoare) {
            $cheie = strtoupper(str_replace('-', '_', $nume));
            $server[in_array($cheie, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $cheie : 'HTTP_' . $cheie] = $valoare;
        }
        $server += ['REMOTE_ADDR' => '127.0.0.1'];

        return new self(strtoupper($metoda), self::normalizeazaCale($uri), $query, $post, $fisiere, $cookie, $server, $corp);
    }

    public static function normalizeazaCale(string $uri): string
    {
        $cale = explode('#', explode('?', $uri, 2)[0], 2)[0];
        $cale = rawurldecode($cale);
        if (preg_match('/[\x00-\x1F\x7F]/', $cale) === 1 || !mb_check_encoding($cale, 'UTF-8')) {
            return self::CALE_INVALIDA;
        }
        $cale = '/' . ltrim((string) preg_replace('#/{2,}#', '/', $cale), '/');

        return $cale === '/' ? '/' : rtrim($cale, '/');
    }

    public function antet(string $nume): ?string
    {
        $cheie = strtoupper(str_replace('-', '_', $nume));
        $valoare = $this->server[in_array($cheie, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $cheie : 'HTTP_' . $cheie] ?? null;
        if ($valoare === null && $cheie === 'AUTHORIZATION') {
            $valoare = $this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        }

        return is_string($valoare) ? $valoare : null;
    }

    public function bearer(): ?string
    {
        $antet = $this->antet('Authorization');
        if ($antet !== null && preg_match('/^Bearer\s+(\S+)$/i', $antet, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    public function esteApi(): bool
    {
        return str_starts_with($this->cale, '/api/');
    }

    public function vreaJson(): bool
    {
        return $this->esteApi() || str_contains(strtolower((string) $this->antet('Accept')), 'application/json');
    }

    public function esteSecurizat(): bool
    {
        if (($this->server['HTTPS'] ?? '') !== '' && strtolower((string) $this->server['HTTPS']) !== 'off') {
            return true;
        }

        return $this->incredeProxy && strtolower((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public function ip(): string
    {
        if ($this->incredeProxy) {
            $redirectionat = trim(explode(',', (string) ($this->server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
            if (filter_var($redirectionat, FILTER_VALIDATE_IP) !== false) {
                return $redirectionat;
            }
        }
        $ip = (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    /**
     * Corpul JSON al cererii, sub formă de tablou asociativ.
     *
     * @return array<string,mixed>
     */
    public function json(): array
    {
        if ($this->corp === '') {
            return [];
        }
        if (strlen($this->corp) > self::CORP_MAXIM) {
            throw new AppException('Corpul cererii este prea mare.', 413);
        }
        try {
            $date = json_decode($this->corp, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AppException('Corpul cererii nu este JSON valid.', 400);
        }
        if (!is_array($date) || ($date !== [] && array_is_list($date))) {
            throw new AppException('Corpul cererii trebuie să fie un obiect JSON.', 400);
        }

        return $date;
    }

    public function cuUtilizator(?Utilizator $utilizator): self
    {
        $copie = clone $this;
        $copie->utilizator = $utilizator;

        return $copie;
    }
}
