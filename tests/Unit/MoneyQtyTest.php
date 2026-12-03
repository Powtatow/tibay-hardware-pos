<?php

namespace Tests\Unit;

use App\Support\Money;
use App\Support\Qty;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MoneyQtyTest extends TestCase
{
    #[Test]
    public function it_formats_centavos_as_pesos(): void
    {
        $this->assertSame('₱3,773.30', Money::format(377330));
        $this->assertSame('₱0.00', Money::format(0));
        $this->assertSame('-₱116.70', Money::format(-11670));
    }

    #[Test]
    public function it_parses_peso_input(): void
    {
        $this->assertSame(377330, Money::fromInput('3,773.30'));
        $this->assertSame(26500, Money::fromInput('265'));
        $this->assertSame(50, Money::fromInput('0.5'));
    }

    #[Test]
    #[DataProvider('badPesos')]
    public function it_refuses_bad_peso_input(string $bad): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromInput($bad);
    }

    public static function badPesos(): array
    {
        return [['abc'], [''], ['-5'], ['1.234']];
    }

    #[Test]
    public function it_stores_decimals_as_thousandths(): void
    {
        $this->assertSame(2500, Qty::fromInput('2.5'));
        $this->assertSame(1, Qty::fromInput('0.001'));
        $this->assertSame(1240000, Qty::fromInput('1,240'));
        $this->assertSame(10000, Qty::fromInput('10'));
    }

    #[Test]
    #[DataProvider('badQtys')]
    public function it_refuses_bad_quantities(string $bad): void
    {
        $this->expectException(InvalidArgumentException::class);
        Qty::fromInput($bad);
    }

    public static function badQtys(): array
    {
        return [['1.0005'], ['-1'], ['x'], ['']];
    }

    #[Test]
    public function it_formats_thousandths(): void
    {
        $this->assertSame('1,240', Qty::format(1240000));
        $this->assertSame('2.5', Qty::format(2500));
        $this->assertSame('0.001', Qty::format(1));
        $this->assertSame('-25', Qty::format(-25000));
    }
}
