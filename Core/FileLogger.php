<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Jurnal în format JSON, câte o linie pe eveniment (OWASP A09).
 * Evenimentele de securitate ajung într-un fișier separat. Câmpurile
 * sensibile sunt înlocuite, iar mesajele nu pot injecta linii noi.
 */
final class FileLogger implements LoggerInterface
{
    use LogeazaNivele;

    private const array SECRETE = ['parola', 'parola_noua', 'password', 'token', 'secret', 'authorization', 'cookie', 'csrf', '_csrf', 'validator'];

    public function __construct(
        private readonly string $director,
        private readonly Clock $clock,
    ) {}

    public function log(string $nivel, string $mesaj, array $context = []): void
    {
        $fisier = $nivel === 'securitate' ? 'securitate.log' : 'app.log';
        $linie = json_encode([
            't' => $this->clock->acum()->format('c'),
            'nivel' => $nivel,
            'mesaj' => $this->curata($mesaj),
            'context' => $this->curataContext($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        try {
            if (!is_dir($this->director)) {
                mkdir($this->director, 0750, true);
            }
            file_put_contents($this->director . '/' . $fisier, $linie . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            error_log('Jurnalul aplicației nu poate fi scris: ' . $fisier);
        }
    }

    private function curata(string $text): string
    {
        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text), 0, 500);
    }

    /**
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private function curataContext(array $context): array
    {
        $rezultat = [];
        foreach ($context as $cheie => $valoare) {
            if (in_array(strtolower((string) $cheie), self::SECRETE, true)) {
                $rezultat[$cheie] = '[ascuns]';
            } elseif ($valoare instanceof Throwable) {
                $rezultat[$cheie] = $valoare::class . ': ' . $this->curata($valoare->getMessage())
                    . ' @ ' . basename($valoare->getFile()) . ':' . $valoare->getLine();
            } elseif (is_array($valoare)) {
                $rezultat[$cheie] = $this->curataContext($valoare);
            } elseif (is_scalar($valoare) || $valoare === null) {
                $rezultat[$cheie] = is_string($valoare) ? $this->curata($valoare) : $valoare;
            } else {
                $rezultat[$cheie] = get_debug_type($valoare);
            }
        }

        return $rezultat;
    }
}
