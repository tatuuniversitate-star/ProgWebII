<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Config;
use App\Core\LoggerInterface;
use App\Exception\ExternalApiException;
use App\Repository\ApiCacheRepository;
use JsonException;

/**
 * Informații despre localități din API-ul REST Wikipedia, consumat prin cURL.
 * Protecții: gazda este fixă (listă albă, fără URL-uri venite de la utilizator, deci fără SSRF, A01),
 * răspunsurile sunt păstrate în cache, iar orice eroare duce la „fără date”, nu la eroare de pagină.
 */
final class WikipediaService
{
    private const array LIMBI = ['ro', 'en'];
    private const int CACHE_SUCCES = 86400;
    private const int CACHE_ESEC = 300;

    public function __construct(
        private readonly HttpClient $http,
        private readonly ApiCacheRepository $cache,
        private readonly LoggerInterface $log,
        private readonly Clock $clock,
        private readonly Config $config,
    ) {}

    /** @return array{titlu:string,rezumat:string,url:string}|null */
    public function rezumat(string $titlu): ?array
    {
        $titlu = trim($titlu);
        if ($titlu === '' || mb_strlen($titlu) > 150 || preg_match('/[\x00-\x1F\x7F]/', $titlu) === 1) {
            return null;
        }
        $limba = $this->limba();
        $cheie = 'wiki:' . $limba . ':' . sha1(mb_strtolower($titlu));
        $acum = $this->clock->acum();

        $dinCache = $this->cache->get($cheie, $acum);
        if ($dinCache !== null) {
            return $this->decodeazaCache($dinCache);
        }

        $url = 'https://' . $limba . '.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $titlu));
        try {
            $raspuns = $this->http->get($url, ['Accept' => 'application/json'], 5);
            if ($raspuns->status !== 200) {
                throw new ExternalApiException('Cod HTTP neașteptat: ' . $raspuns->status);
            }
            $rezultat = $this->interpreteaza($raspuns->corp, $limba);
        } catch (ExternalApiException|JsonException $e) {
            $this->log->warning('wikipedia_indisponibil', ['titlu' => $titlu, 'eroare' => $e]);
            $this->cache->put($cheie, 'null', $acum->modify('+' . self::CACHE_ESEC . ' seconds'));

            return null;
        }
        $this->cache->put($cheie, json_encode($rezultat, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $acum->modify('+' . self::CACHE_SUCCES . ' seconds'));

        return $rezultat;
    }

    /**
     * @return array{titlu:string,rezumat:string,url:string}|null
     * @throws JsonException
     */
    private function interpreteaza(string $corp, string $limba): ?array
    {
        $date = json_decode($corp, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($date) || !is_string($date['extract'] ?? null) || ($date['type'] ?? '') === 'disambiguation') {
            return null;
        }
        $pagina = $date['content_urls']['desktop']['page'] ?? null;
        // Linkul este afișat utilizatorilor: acceptăm doar HTTPS către Wikipedia.
        if (!is_string($pagina) || preg_match('#^https://' . preg_quote($limba, '#') . '\.wikipedia\.org/wiki/[^\s"<>]+$#', $pagina) !== 1) {
            return null;
        }

        return [
            'titlu' => mb_substr(is_string($date['title'] ?? null) ? $date['title'] : '', 0, 150),
            'rezumat' => mb_substr(trim($date['extract']), 0, 1500),
            'url' => $pagina,
        ];
    }

    /** @return array{titlu:string,rezumat:string,url:string}|null */
    private function decodeazaCache(string $continut): ?array
    {
        try {
            $date = json_decode($continut, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($date) && isset($date['titlu'], $date['rezumat'], $date['url']) ? $date : null;
    }

    private function limba(): string
    {
        $limba = $this->config->string('WIKIPEDIA_LANG', 'ro');

        return in_array($limba, self::LIMBI, true) ? $limba : 'ro';
    }
}
