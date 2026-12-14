<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\SessionInterface;

/** Token CSRF per sesiune (OWASP A01/A06), comparat în timp constant. */
final class Csrf
{
    public const string CAMP = '_csrf';
    public const string ANTET = 'X-CSRF-Token';

    public function __construct(private readonly SessionInterface $sesiune) {}

    public function token(): string
    {
        $token = $this->sesiune->get('_csrf');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->sesiune->set('_csrf', $token);
        }

        return $token;
    }

    public function valid(?string $primit): bool
    {
        return is_string($primit) && $primit !== '' && hash_equals($this->token(), $primit);
    }

    public function reinnoieste(): void
    {
        $this->sesiune->remove('_csrf');
    }
}
