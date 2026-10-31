<?php

namespace Tests\Unit;

use App\Models\ApprovalRule;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApprovalRuleTest extends TestCase
{
    /** Bảng ngưỡng mặc định, dựng trong bộ nhớ nên test không cần database. */
    private function rules(): Collection
    {
        return collect([[3_000_000, 1], [5_000_000, 2], [10_000_000, 3], [null, 4]])
            ->map(fn (array $row) => new ApprovalRule(['limit_amount' => $row[0], 'levels' => $row[1]]));
    }

    /** @return array<string, array{int, int}> */
    public static function amounts(): array
    {
        return [
            '1 triệu cần 1 cấp' => [1_000_000, 1],
            '4 triệu cần 2 cấp' => [4_000_000, 2],
            '7 triệu cần 3 cấp' => [7_000_000, 3],
            '12 triệu cần 4 cấp' => [12_000_000, 4],
            '500 triệu cần 4 cấp' => [500_000_000, 4],
            // Mốc trên thuộc bậc thấp hơn; vượt 1 đồng là sang bậc kế
            '1 đồng cần 1 cấp' => [1, 1],
            'đúng 3 triệu cần 1 cấp' => [3_000_000, 1],
            '3 triệu lẻ 1 đồng cần 2 cấp' => [3_000_001, 2],
            'đúng 5 triệu cần 2 cấp' => [5_000_000, 2],
            '5 triệu lẻ 1 đồng cần 3 cấp' => [5_000_001, 3],
            'đúng 10 triệu cần 3 cấp' => [10_000_000, 3],
            '10 triệu lẻ 1 đồng cần 4 cấp' => [10_000_001, 4],
        ];
    }

    #[DataProvider('amounts')]
    public function test_picks_the_tier_for_the_amount(int $amount, int $levels): void
    {
        $this->assertSame($levels, ApprovalRule::levelsFor($amount, $this->rules()));
    }

    public function test_does_not_depend_on_the_order_the_rules_are_given_in(): void
    {
        $shuffled = $this->rules()->reverse()->values();

        $this->assertSame(2, ApprovalRule::levelsFor(4_000_000, $shuffled));
        $this->assertSame(4, ApprovalRule::levelsFor(99_000_000, $shuffled));
    }

    #[DataProvider('invalidAmounts')]
    public function test_rejects_amounts_that_are_not_positive(int $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        ApprovalRule::levelsFor($amount, $this->rules());
    }

    /** @return array<string, array{int}> */
    public static function invalidAmounts(): array
    {
        return ['bằng 0' => [0], 'số âm' => [-1_000_000]];
    }

    public function test_fails_loudly_when_there_is_no_unlimited_tier(): void
    {
        $withoutTop = $this->rules()->reject(fn (ApprovalRule $rule) => $rule->limit_amount === null);

        $this->expectException(LogicException::class);

        ApprovalRule::levelsFor(50_000_000, $withoutTop);
    }
}
