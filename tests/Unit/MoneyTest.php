<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            [1, 'Một đồng'],
            [5, 'Năm đồng'],
            [10, 'Mười đồng'],
            [11, 'Mười một đồng'],
            [14, 'Mười bốn đồng'],
            [15, 'Mười lăm đồng'],
            [20, 'Hai mươi đồng'],
            [21, 'Hai mươi mốt đồng'],
            [24, 'Hai mươi tư đồng'],
            [25, 'Hai mươi lăm đồng'],
            [100, 'Một trăm đồng'],
            [105, 'Một trăm lẻ năm đồng'],
            [115, 'Một trăm mười lăm đồng'],
            [1_000, 'Một nghìn đồng'],
            [2_500_000, 'Hai triệu năm trăm nghìn đồng'],
            [3_000_000, 'Ba triệu đồng'],
            [12_500_000, 'Mười hai triệu năm trăm nghìn đồng'],
            [1_050_000, 'Một triệu không trăm năm mươi nghìn đồng'],
            [2_005_000, 'Hai triệu không trăm lẻ năm nghìn đồng'],
            [1_000_001, 'Một triệu không trăm lẻ một đồng'],
            [115_000_000, 'Một trăm mười lăm triệu đồng'],
            [1_000_005_000, 'Một tỷ không trăm lẻ năm nghìn đồng'],
            [1_234_567_891, 'Một tỷ hai trăm ba mươi tư triệu năm trăm sáu mươi bảy nghìn tám trăm chín mươi mốt đồng'],
            [1_000_000_000_000, 'Một nghìn tỷ đồng'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amount_in_words(int $amount, string $expected): void
    {
        $this->assertSame($expected, Money::words($amount));
    }

    public function test_negative_amounts_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::words(-1);
    }
}
