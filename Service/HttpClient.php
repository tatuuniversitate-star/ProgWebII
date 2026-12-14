<?php

declare(strict_types=1);

namespace App\Service;

interface HttpClient
{
    /**
     * @param array<string,string> $antete
     * @throws \App\Exception\ExternalApiException la erori de rețea
     */
    public function get(string $url, array $antete = [], int $timeout = 5): HttpResponse;
}
