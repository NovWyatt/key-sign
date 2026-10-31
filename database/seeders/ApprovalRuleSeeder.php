<?php

namespace Database\Seeders;

use App\Models\ApprovalRule;
use Illuminate\Database\Seeder;

class ApprovalRuleSeeder extends Seeder
{
    /** Ngưỡng ban đầu theo yêu cầu: 3 triệu, 5 triệu, 10 triệu. Sửa sau trong bảng approval_rules. */
    public function run(): void
    {
        foreach ([[3_000_000, 1], [5_000_000, 2], [10_000_000, 3], [null, 4]] as [$limit, $levels]) {
            ApprovalRule::updateOrCreate(['limit_amount' => $limit], ['levels' => $levels]);
        }
    }
}
