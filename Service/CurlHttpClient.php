<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ExternalApiException;

/** Cerere GET prin cURL, doar HTTPS, cu verificarea certificatului, timeout-uri și limită de mărime. */
final class CurlHttpClient implements HttpClient
{
    private const int MARIME_MAXIMA = 524288;

    public function get(string $url, array $antete = [], int $timeout = 5): HttpResponse
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new ExternalApiException('Nu s-a putut inițializa cererea către serviciul extern.');
        }
        $corp = '';
        $linii = [];
        foreach ($antete as $nume => $valoare) {
            $linii[] = $nume . ': ' . $valoare;
        }
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $linii,
            CURLOPT_USERAGENT => 'MuzeuVirtual/1.0 (proiect didactic; Programare Web II)',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $bucata) use (&$corp): int {
                $corp .= $bucata;

                return strlen($corp) > self::MARIME_MAXIMA ? 0 : strlen($bucata);
            },
        ]);
        $reusit = curl_exec($ch);
        $eroare = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($reusit === false) {
            throw new ExternalApiException('Serviciul extern nu răspunde: ' . $eroare);
        }

        return new HttpResponse($status, $corp);
    }
}
