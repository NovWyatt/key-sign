<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nhật ký duyệt: chỉ ghi thêm. Mỗi dòng chứa snapshot nội dung phiếu lúc đó và băm nối
     * với dòng trước của cùng phiếu, nên sửa hay chèn một dòng cũ sẽ làm gãy chuỗi.
     */
    public function up(): void
    {
        Schema::create('proposal_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('level')->nullable(); // NULL với nộp phiếu và hủy
            $table->string('action', 20);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('comment')->nullable();
            $table->jsonb('snapshot');
            $table->char('content_hash', 64);
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64);
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at'); // không có updated_at: bản ghi không bao giờ đổi

            $table->index(['proposal_id', 'id']);
        });

        DB::statement("alter table proposal_approvals add constraint proposal_approvals_action_check check (action in ('submitted','approved','rejected','returned','cancelled'))");

        // Mỗi cấp chỉ quyết định một lần trong mỗi lượt nộp: chặn duyệt đúp khi hai người bấm cùng lúc
        DB::statement("create unique index proposal_approvals_one_decision_per_level on proposal_approvals (proposal_id, round, level) where action in ('approved','rejected','returned')");
        // Mỗi dòng chỉ có một dòng kế tiếp: chuỗi băm không thể rẽ nhánh
        DB::statement('create unique index proposal_approvals_prev_hash_unique on proposal_approvals (proposal_id, prev_hash) nulls not distinct');

        DB::unprepared(<<<'SQL'
            create or replace function proposal_approvals_immutable() returns trigger
            language plpgsql as $$
            begin
                raise exception 'proposal_approvals là nhật ký chỉ ghi thêm, không được %', tg_op
                    using errcode = 'restrict_violation';
            end
            $$
        SQL);
        DB::unprepared('create trigger proposal_approvals_no_update_delete before update or delete on proposal_approvals for each row execute function proposal_approvals_immutable()');
        DB::unprepared('create trigger proposal_approvals_no_truncate before truncate on proposal_approvals for each statement execute function proposal_approvals_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_approvals');
        DB::unprepared('drop function if exists proposal_approvals_immutable()');
    }
};
