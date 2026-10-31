<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ngưỡng số tiền -> số cấp duyệt. limit_amount là mốc trên của bậc (đồng);
     * NULL là bậc cuối, không giới hạn. Cách so sánh đúng mốc nằm ở ApprovalRule::levelsFor().
     */
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('limit_amount')->nullable();
            $table->unsignedSmallInteger('levels');
            $table->timestamps();
        });

        DB::statement('alter table approval_rules add constraint approval_rules_levels_check check (levels >= 1)');
        DB::statement('create unique index approval_rules_limit_amount_unique on approval_rules (limit_amount) nulls not distinct');
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_rules');
    }
};
