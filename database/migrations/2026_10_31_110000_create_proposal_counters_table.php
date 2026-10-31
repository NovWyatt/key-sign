<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bộ đếm mã phiếu DX-năm-số theo từng năm; tăng bằng một câu lệnh nguyên tử nên không trùng mã. */
    public function up(): void
    {
        Schema::create('proposal_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_counters');
    }
};
