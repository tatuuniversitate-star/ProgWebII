<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use Throwable;

/** Randare de șabloane PHP simple. Șabloanele primesc doar datele pregătite de controller. */
final class View
{
    public function __construct(private readonly string $director) {}

    /** @param array<string,mixed> $date */
    public function render(string $sablon, array $date = [], ?string $layout = 'layout'): string
    {
        $continut = $this->include($sablon, $date);
        if ($layout === null) {
            return $continut;
        }

        return $this->include($layout, [...$date, 'continut' => $continut]);
    }

    /** @param array<string,mixed> $date */
    public function partial(string $sablon, array $date = []): string
    {
        return $this->include($sablon, $date);
    }

    /** @param array<string,mixed> $date */
    private function include(string $sablon, array $date): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $sablon)) {
            throw new InvalidArgumentException("Nume de șablon invalid: {$sablon}");
        }
        $fisier = $this->director . '/' . $sablon . '.php';
        if (!is_file($fisier)) {
            throw new InvalidArgumentException("Șablonul {$sablon} nu există.");
        }

        $randeaza = function (string $__fisier, array $__date): string {
            extract($__date, EXTR_SKIP);
            ob_start();
            try {
                include $__fisier;

                return (string) ob_get_clean();
            } catch (Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        return $randeaza->call($this, $fisier, $date);
    }
}
