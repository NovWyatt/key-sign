<?php

namespace Tests\Feature;

use App\Enums\ApprovalAction;
use App\Models\ApprovalRule;
use App\Notifications\ProposalMailNotification;
use App\Services\ProposalWorkflow;
use Exception;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

/** Những gì bộ triển khai (deploy/) dựa vào: tách role database, /up, seed lặp lại, cảnh báo đêm. */
class DeploymentTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    /**
     * Role giả lập role của app trên máy chủ. Tạo một lần bằng superuser trên máy dev:
     *   CREATE ROLE key_sign_runtime_test NOLOGIN;
     *   GRANT key_sign_runtime_test TO key_sign WITH INHERIT FALSE, SET TRUE;
     */
    private const RUNTIME_ROLE = 'key_sign_runtime_test';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
    }

    public function test_the_app_role_cannot_rewrite_or_erase_the_approval_log(): void
    {
        $this->grantRuntimeRole();
        $this->approvedProposal();

        $attempts = [
            'update proposal_approvals set comment = \'sửa lén\'',
            'delete from proposal_approvals',
            'truncate proposal_approvals',
            'alter table proposal_approvals disable trigger proposal_approvals_no_update_delete',
            'drop trigger proposal_approvals_no_update_delete on proposal_approvals',
            'set session_replication_role = replica', // cách tắt mọi trigger, chỉ superuser làm được
            'insert into migrations (migration, batch) values (\'gia_mao\', 99)',
        ];

        foreach ($attempts as $sql) {
            $this->assertSame('42501', $this->runAsAppRole($sql), "Role của app không được phép: {$sql}");
        }
    }

    public function test_the_app_role_can_still_run_the_whole_workflow(): void
    {
        $requester = $this->user();
        $approvers = $this->companyApprovers();
        $draft = $this->draft($requester, $this->project($requester), 4_000_000);
        $this->grantRuntimeRole();

        // Từ đây tới hết test, mọi câu lệnh chạy bằng role của app (RefreshDatabase rollback sẽ trả lại role cũ)
        DB::statement('set local role '.self::RUNTIME_ROLE);
        $workflow = app(ProposalWorkflow::class);
        $proposal = $workflow->approve($workflow->submit($draft, $requester), $approvers[1], 'Đồng ý');
        $proposal = $workflow->returnForRevision($proposal, $approvers[2], 'Bổ sung báo giá thứ hai');

        $this->assertSame(['submitted', 'approved', 'returned'], $proposal->approvals()->pluck('action')->map(fn ($a) => $a->value)->all());
        $this->assertNull($this->runAsAppRole('insert into proposal_counters (year, last_number) values (1999, 1)'));
        $this->artisan('approvals:verify')->assertSuccessful();
    }

    public function test_granting_to_the_owner_role_itself_is_refused(): void
    {
        $owner = DB::selectOne('select current_user as name')->name;

        $this->artisan('db:grant-runtime', ['role' => $owner, '--database' => 'pgsql'])->assertFailed();
        $this->artisan('db:grant-runtime', ['role' => 'x"; drop table users; --', '--database' => 'pgsql'])->assertFailed();
    }

    public function test_health_check_answers_when_the_database_is_reachable(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_seeding_again_on_each_deploy_keeps_thresholds_edited_by_admins(): void
    {
        ApprovalRule::query()->where('levels', 1)->update(['limit_amount' => 2_000_000]);

        $this->seed();

        $this->assertSame(2_000_000, ApprovalRule::query()->where('levels', 1)->value('limit_amount'));
        $this->assertSame(4, ApprovalRule::query()->count());
    }

    public function test_nightly_check_alerts_admins_when_the_log_was_tampered_with(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $retired = $this->user(['is_admin' => true, 'is_active' => false]);
        $proposal = $this->approvedProposal();

        DB::statement('alter table proposal_approvals disable trigger proposal_approvals_no_update_delete');
        DB::table('proposal_approvals')
            ->where('proposal_id', $proposal->id)
            ->where('action', ApprovalAction::Approved->value)
            ->update(['comment' => 'Đồng ý (sửa lén)']);
        DB::statement('alter table proposal_approvals enable trigger proposal_approvals_no_update_delete');

        $this->artisan('approvals:verify')->assertFailed();

        Notification::assertSentTo($admin, DatabaseNotification::class);
        Notification::assertSentTo($admin, ProposalMailNotification::class);
        Notification::assertNotSentTo($retired, ProposalMailNotification::class);
    }

    private function approvedProposal()
    {
        $requester = $this->user();
        $approvers = $this->companyApprovers();
        $workflow = app(ProposalWorkflow::class);

        return $workflow->approve($workflow->submit($this->draft($requester, $this->project($requester), 2_000_000), $requester), $approvers[1]);
    }

    private function grantRuntimeRole(): void
    {
        $exists = DB::selectOne('select exists (select from pg_roles where rolname = ?) as ok', [self::RUNTIME_ROLE])->ok;
        if (! $exists || ! DB::selectOne("select pg_has_role(current_user, ?, 'SET') as ok", [self::RUNTIME_ROLE])->ok) {
            $this->markTestSkipped('Chưa có role '.self::RUNTIME_ROLE.' (xem docblock của RUNTIME_ROLE để tạo).');
        }

        $this->artisan('db:grant-runtime', ['role' => self::RUNTIME_ROLE, '--database' => 'pgsql'])->assertSuccessful();
    }

    /** Chạy $sql bằng role của app trong một savepoint rồi hủy; trả về SQLSTATE nếu bị từ chối, null nếu được phép. */
    private function runAsAppRole(string $sql): ?string
    {
        $sqlState = null;
        $rollback = new Exception('rollback');

        try {
            DB::transaction(function () use ($sql, &$sqlState, $rollback) {
                DB::statement('set local role '.self::RUNTIME_ROLE);
                try {
                    DB::statement($sql);
                } catch (QueryException $e) {
                    $sqlState = $e->errorInfo[0] ?? (string) $e->getCode();
                }
                throw $rollback;
            });
        } catch (Exception $e) {
            if ($e !== $rollback) {
                throw $e;
            }
        }

        return $sqlState;
    }
}
