<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Csrf;
use App\Http\ArraySession;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    public function testTokenulEsteStabilInSesiuneSiAreCincizeciSiSaseCaractereHex(): void
    {
        $csrf = new Csrf(new ArraySession());

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $csrf->token());
        $this->assertSame($csrf->token(), $csrf->token());
    }

    public function testSesiuniDiferiteAuTokenuriDiferite(): void
    {
        $this->assertNotSame((new Csrf(new ArraySession()))->token(), (new Csrf(new ArraySession()))->token());
    }

    public function testValideazaDoarTokenulCorect(): void
    {
        $csrf = new Csrf(new ArraySession());
        $token = $csrf->token();

        $this->assertTrue($csrf->valid($token));
        $this->assertFalse($csrf->valid(null));
        $this->assertFalse($csrf->valid(''));
        $this->assertFalse($csrf->valid(strrev($token)));
        $this->assertFalse($csrf->valid($token . 'x'));
    }

    public function testReinnoireaInvalideazaTokenulVechi(): void
    {
        $csrf = new Csrf(new ArraySession());
        $vechi = $csrf->token();
        $csrf->reinnoieste();

        $this->assertFalse($csrf->valid($vechi));
        $this->assertNotSame($vechi, $csrf->token());
    }
}
