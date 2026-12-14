<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Acces;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;

/** Rutare cu parametri tipați: /exponate/{id:int}, /epoci/{slug:slug}. */
final class Router
{
    /** @var list<Route> */
    private array $rute = [];

    /** @param array{0:class-string,1:string} $handler */
    public function adauga(string $metoda, string $tipar, array $handler, Acces $acces): void
    {
        $tipuri = [];
        $regex = '';
        foreach (preg_split('/(\{\w+(?::\w+)?\})/', $tipar, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $bucata) {
            if (preg_match('/^\{(\w+)(?::(\w+))?\}$/', $bucata, $m) === 1) {
                $tip = $m[2] ?? 'str';
                $tipuri[$m[1]] = $tip;
                $regex .= '(?P<' . $m[1] . '>' . match ($tip) {
                    'int' => '[0-9]{1,10}',
                    'slug' => '[a-z0-9-]{1,80}',
                    default => '[^/]+',
                } . ')';
            } else {
                $regex .= preg_quote($bucata, '#');
            }
        }
        $this->rute[] = new Route(strtoupper($metoda), $tipar, '#^' . $regex . '$#', $handler, $acces, $tipuri);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function get(string $tipar, array $handler, Acces $acces): void
    {
        $this->adauga('GET', $tipar, $handler, $acces);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function post(string $tipar, array $handler, Acces $acces): void
    {
        $this->adauga('POST', $tipar, $handler, $acces);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function patch(string $tipar, array $handler, Acces $acces): void
    {
        $this->adauga('PATCH', $tipar, $handler, $acces);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function delete(string $tipar, array $handler, Acces $acces): void
    {
        $this->adauga('DELETE', $tipar, $handler, $acces);
    }

    /**
     * @return array{0:Route,1:array<string,int|string>}
     * @throws NotFoundException
     * @throws MethodNotAllowedException
     */
    public function potriveste(string $metoda, string $cale): array
    {
        $efectiva = $metoda === 'HEAD' ? 'GET' : strtoupper($metoda);
        $permise = [];
        foreach ($this->rute as $ruta) {
            if (preg_match($ruta->regex, $cale, $m) !== 1) {
                continue;
            }
            if ($ruta->metoda !== $efectiva) {
                $permise[] = $ruta->metoda;
                continue;
            }
            $parametri = [];
            foreach ($ruta->tipuri as $nume => $tip) {
                $parametri[$nume] = $tip === 'int' ? (int) $m[$nume] : $m[$nume];
            }

            return [$ruta, $parametri];
        }
        if ($permise !== []) {
            throw new MethodNotAllowedException(array_values(array_unique($permise)));
        }

        throw new NotFoundException();
    }

    /** @return list<Route> */
    public function rute(): array
    {
        return $this->rute;
    }
}
