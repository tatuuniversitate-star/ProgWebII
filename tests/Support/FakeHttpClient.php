<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Exception\ExternalApiException;
use App\Service\HttpClient;
use App\Service\HttpResponse;

/** Client HTTP fals: răspunde cu valorile puse în coadă și păstrează URL-urile cerute. */
final class FakeHttpClient implements HttpClient
{
    /** @var list<HttpResponse|ExternalApiException> */
    private array $coada = [];

    /** @var list<string> */
    public array $cereri = [];

    public function pune(HttpResponse|ExternalApiException $raspuns): void
    {
        $this->coada[] = $raspuns;
    }

    public function get(string $url, array $antete = [], int $timeout = 5): HttpResponse
    {
        $this->cereri[] = $url;
        $raspuns = array_shift($this->coada) ?? new HttpResponse(404, '');
        if ($raspuns instanceof ExternalApiException) {
            throw $raspuns;
        }

        return $raspuns;
    }
}
