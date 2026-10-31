<?php

namespace Tests\Concerns;

use App\Models\Approver;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\ProposalAttachment;
use App\Models\User;
use Database\Seeders\ApprovalRuleSeeder;
use PragmaRX\Google2FA\Google2FA;

trait BuildsProposals
{
    protected function seedRules(): void
    {
        $this->seed(ApprovalRuleSeeder::class);
    }

    /** Người dùng đã cài 2FA (panel bắt buộc 2FA nên người chưa cài sẽ bị đẩy sang trang cài đặt). */
    protected function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->saveAppAuthenticationSecret(app(Google2FA::class)->generateSecretKey());

        return $user->refresh();
    }

    protected function project(User ...$members): Project
    {
        $project = Project::create([
            'code' => 'P'.fake()->unique()->numerify('####'),
            'name' => 'Chung cư '.fake()->unique()->numerify('Số ###'),
            'is_active' => true,
        ]);
        $project->members()->attach(collect($members)->pluck('id'));

        return $project;
    }

    /** Giao $user duyệt cấp $level: dùng chung toàn công ty (project null) hoặc riêng một dự án. */
    protected function approver(User $user, int $level, ?Project $project = null): User
    {
        Approver::create(['project_id' => $project?->id, 'level' => $level, 'user_id' => $user->id]);

        return $user;
    }

    /** @return array<int, User> người duyệt dùng chung cấp 1..4 */
    protected function companyApprovers(): array
    {
        $approvers = [];
        foreach (range(1, 4) as $level) {
            $approvers[$level] = $this->approver($this->user(['name' => "Người duyệt cấp {$level}"]), $level);
        }

        return $approvers;
    }

    protected function draft(User $requester, Project $project, int $amount, bool $withQuotation = true): Proposal
    {
        $proposal = Proposal::create([
            'project_id' => $project->id,
            'requester_id' => $requester->id,
            'title' => 'Thay bơm nước sinh hoạt tầng hầm',
            'description' => "Bơm cũ cháy cuộn dây.\nCần thay trong tuần.",
            'category' => 'repair',
            'amount' => $amount,
        ]);

        if ($withQuotation) {
            $this->quotation($proposal, $requester);
        }

        return $proposal->refresh();
    }

    protected function quotation(Proposal $proposal, User $by): ProposalAttachment
    {
        return ProposalAttachment::create([
            'proposal_id' => $proposal->id,
            'kind' => 'quotation',
            'path' => "proposals/{$proposal->id}/bao-gia.pdf",
            'original_name' => 'bao-gia.pdf',
            'mime' => 'application/pdf',
            'size' => 1234,
            'sha256' => hash('sha256', 'bao-gia-'.$proposal->id),
            'uploaded_by' => $by->id,
        ]);
    }

    protected function otp(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp($user->getAppAuthenticationSecret());
    }

    protected function minimalPdf(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }
}
