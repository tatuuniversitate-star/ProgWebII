<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Precizie;
use App\Istorie\DataIstorica;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DataIstoricaTest extends TestCase
{
    public function testMijloculIntervaluluiEsteCalculatDeProprietateaVirtuala(): void
    {
        $this->assertSame(1450, (new DataIstorica('sec. XV', 1401, 1500, Precizie::Secol))->mijloc);
        $this->assertSame(-251, (new DataIstorica('sec. III î.Hr.', -300, -201, Precizie::Secol))->mijloc);
    }

    public function testRefuzaIntervalInversat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DataIstorica('x', 1500, 1400, Precizie::Interval);
    }

    public function testSuprapunereaCuUnInterval(): void
    {
        $data = new DataIstorica('sec. XV', 1401, 1500, Precizie::Secol);

        $this->assertTrue($data->suprapune(1490, 1600));
        $this->assertTrue($data->suprapune(1300, 1401));
        $this->assertFalse($data->suprapune(1501, 1600));
        $this->assertFalse($data->suprapune(1000, 1400));
    }

    public function testDurataSeNumaraInclusiv(): void
    {
        $this->assertSame(100, (new DataIstorica('sec. XV', 1401, 1500, Precizie::Secol))->durata());
        $this->assertSame(1, (new DataIstorica('1453', 1453, 1453, Precizie::An))->durata());
    }

    public function testProprietatileSuntReadonly(): void
    {
        $data = new DataIstorica('1453', 1453, 1453, Precizie::An);

        $this->expectException(\Error::class);
        $data->start = 1; // @phpstan-ignore-line
    }
}
