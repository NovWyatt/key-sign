<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique(); // cấp khi nộp lần đầu
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description');
            $table->string('category', 20);
            $table->unsignedBigInteger('amount'); // đồng, số nguyên
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('round')->default(0); // số lần đã nộp
            $table->unsignedSmallInteger('required_levels')->nullable(); // chụp lúc nộp
            $table->unsignedSmallInteger('current_level')->nullable(); // cấp đang chờ duyệt
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['status', 'current_level']);
        });

        DB::statement('alter table proposals add constraint proposals_amount_check check (amount > 0)');
        DB::statement("alter table proposals add constraint proposals_status_check check (status in ('draft','pending','approved','rejected','returned','cancelled'))");
        // Đang chờ duyệt thì bắt buộc đã chụp chuỗi cấp, và cấp hiện tại nằm trong chuỗi đó
        DB::statement("alter table proposals add constraint proposals_pending_check check (
            (status = 'pending') = (current_level is not null)
            and (current_level is null or (required_levels is not null and current_level between 1 and required_levels))
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
