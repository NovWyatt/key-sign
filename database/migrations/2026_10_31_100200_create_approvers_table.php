<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Người duyệt theo cấp. project_id = NULL là người duyệt dùng chung toàn công ty;
     * dự án nào có người duyệt riêng ở một cấp thì cấp đó dùng danh sách riêng,
     * không có thì dùng danh sách chung. Một cấp có thể có nhiều người, ai duyệt trước thì tính.
     */
    public function up(): void
    {
        Schema::create('approvers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('level');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('alter table approvers add constraint approvers_level_check check (level >= 1)');
        // NULLS NOT DISTINCT: dòng dùng chung (project_id NULL) cũng không được trùng
        DB::statement('create unique index approvers_project_level_user_unique on approvers (project_id, level, user_id) nulls not distinct');
    }

    public function down(): void
    {
        Schema::dropIfExists('approvers');
    }
};
