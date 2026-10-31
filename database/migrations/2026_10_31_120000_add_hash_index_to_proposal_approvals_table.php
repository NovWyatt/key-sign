<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Trang kiểm tra bản in tìm dòng nhật ký theo mã băm in trong QR. */
    public function up(): void
    {
        DB::statement('create unique index proposal_approvals_hash_unique on proposal_approvals (hash)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists proposal_approvals_hash_unique');
    }
};
