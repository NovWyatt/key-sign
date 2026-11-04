<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ủy quyền duyệt khi vắng: trong [starts_on, ends_on] (ngày theo giờ Việt Nam, tính cả hai đầu)
     * delegate được ký thay delegator ở mọi cấp, mọi dự án mà delegator đang được giao.
     * Không sửa, không xóa: muốn dừng sớm thì thu hồi (revoked_at), để biết ai từng có quyền ký thay.
     */
    public function up(): void
    {
        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegator_id')->constrained('users');
            $table->foreignId('delegate_id')->constrained('users');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['delegate_id', 'starts_on', 'ends_on']);
            $table->index(['delegator_id', 'starts_on', 'ends_on']);
        });

        DB::statement('alter table approval_delegations add constraint approval_delegations_parties_check check (delegator_id <> delegate_id)');
        DB::statement('alter table approval_delegations add constraint approval_delegations_dates_check check (ends_on >= starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_delegations');
    }
};
