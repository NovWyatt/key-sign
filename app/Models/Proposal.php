<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use App\Enums\ProposalCategory;
use App\Enums\ProposalStatus;
use App\Exceptions\ProposalException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection as SupportCollection;

// Trạng thái, lượt nộp và chuỗi cấp duyệt cố ý không nằm trong $fillable:
// chỉ luồng duyệt (App\Services\ProposalWorkflow) được đặt chúng, dữ liệu từ form thì không.
#[Fillable(['project_id', 'requester_id', 'title', 'description', 'category', 'amount'])]
class Proposal extends Model
{
    /** Nội dung do người lập nhập; chỉ sửa được khi phiếu là nháp hoặc bị trả về. */
    private const CONTENT_ATTRIBUTES = ['project_id', 'requester_id', 'title', 'description', 'category', 'amount'];

    protected $attributes = [
        'status' => 'draft',
        'round' => 0,
    ];

    protected static function booted(): void
    {
        // Chốt cuối ở tầng model: dù màn hình nào gọi save(), phiếu đã nộp không đổi được nội dung
        static::updating(function (Proposal $proposal) {
            $before = ProposalStatus::from($proposal->getRawOriginal('status'));

            if (! $before->isEditable() && $proposal->isDirty(self::CONTENT_ATTRIBUTES)) {
                throw new ProposalException('Phiếu đã nộp nên không thể sửa nội dung.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'category' => ProposalCategory::class,
            'status' => ProposalStatus::class,
            'amount' => 'integer',
            'round' => 'integer',
            'required_levels' => 'integer',
            'current_level' => 'integer',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProposalAttachment::class);
    }

    public function quotations(): HasMany
    {
        return $this->attachments()->where('kind', 'quotation');
    }

    /** Nhật ký duyệt theo thứ tự thời gian. */
    public function approvals(): HasMany
    {
        return $this->hasMany(ProposalApproval::class)->orderBy('id');
    }

    /**
     * Những người đang được quyền duyệt phiếu này (đúng cấp hiện tại).
     *
     * @return Collection<int, User>
     */
    public function currentApprovers(): Collection
    {
        if ($this->status !== ProposalStatus::Pending) {
            return new Collection;
        }

        return $this->project->approverUsers($this->current_level);
    }

    /** Một nguồn sự thật cho "ai được duyệt": cùng điều kiện với scopeAwaitingDecisionBy. */
    public function canBeDecidedBy(User $user): bool
    {
        return static::query()->whereKey($this->getKey())->awaitingDecisionBy($user)->exists();
    }

    /**
     * $actor sẽ ký cấp hiện tại bằng quyền của ai: của chính mình nếu được giao cấp này, không thì
     * của người đang ủy quyền cho mình. null khi $actor không duyệt được, hoặc khi mọi quyền
     * $actor đang có đều đã dùng ở một cấp trước của lượt này (KEY_SIGN_DISTINCT_APPROVERS).
     */
    public function authorityFor(User $actor): ?User
    {
        if (! $this->canBeDecidedBy($actor)) {
            return null;
        }

        $used = config('key-sign.distinct_approvers') ? $this->signersThisRound() : collect();

        if ($used->contains($actor->id)) {
            return null;
        }

        $delegators = ApprovalDelegation::delegatorIdsFor($actor)->pluck('delegator_id');

        return $this->project->approverUsers($this->current_level)
            ->filter(fn (User $u) => $u->id === $actor->id || $delegators->contains($u->id))
            ->reject(fn (User $u) => $u->id === $this->requester_id || $used->contains($u->id))
            ->sortBy(fn (User $u) => [$u->id === $actor->id ? 0 : 1, $u->id])
            ->first();
    }

    /**
     * Id những người đã đặt quyền duyệt vào lượt nộp hiện tại: người bấm duyệt và người được ký thay.
     *
     * @return SupportCollection<int, int>
     */
    public function signersThisRound(): SupportCollection
    {
        return $this->approvals()
            ->where('round', $this->round)
            ->where('action', ApprovalAction::Approved->value)
            ->get()
            ->flatMap(fn (ProposalApproval $e) => array_filter([$e->actor_id, $e->onBehalfOf()['id'] ?? null]))
            ->unique()
            ->values();
    }

    /**
     * Phiếu mà $user được phép thấy: admin thấy hết; người lập thấy phiếu của mình (kể cả nháp);
     * thành viên dự án và người duyệt chỉ thấy phiếu đã nộp.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_admin) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('requester_id', $user->id)
                ->orWhere(function (Builder $q) use ($user) {
                    $q->where('status', '<>', ProposalStatus::Draft->value)
                        ->where(function (Builder $q) use ($user) {
                            $q->whereIn('project_id', $user->projects()->select('projects.id'))
                                ->orWhereExists(function (QueryBuilder $approvers) use ($user) {
                                    $approvers->from('approvers')
                                        ->where(fn (QueryBuilder $who) => $who->where('approvers.user_id', $user->id)
                                            ->orWhereIn('approvers.user_id', ApprovalDelegation::delegatorIdsFor($user)))
                                        ->where(function (QueryBuilder $scope) {
                                            $scope->whereNull('approvers.project_id')
                                                ->orWhereColumn('approvers.project_id', 'proposals.project_id');
                                        });
                                })
                                // Ai đã từng thao tác trên phiếu (kể cả ký thay rồi hết ủy quyền) vẫn xem lại được
                                ->orWhereExists(function (QueryBuilder $acted) use ($user) {
                                    $acted->from('proposal_approvals')
                                        ->whereColumn('proposal_approvals.proposal_id', 'proposals.id')
                                        ->where('proposal_approvals.actor_id', $user->id);
                                });
                        });
                });
        });
    }

    /**
     * Phiếu đang chờ $user duyệt ở đúng cấp hiện tại, bằng quyền của chính $user hoặc của người
     * đang ủy quyền cho $user. Người duyệt riêng của dự án thay thế hoàn toàn danh sách chung ở
     * cấp đó; người lập không bao giờ duyệt phiếu của mình, kể cả qua người ký thay.
     */
    public function scopeAwaitingDecisionBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('status', ProposalStatus::Pending->value)
            ->where('requester_id', '<>', $user->id)
            ->whereExists(function (QueryBuilder $assigned) use ($user) {
                $assigned->from('approvers as a')
                    ->whereColumn('a.level', 'proposals.current_level')
                    ->where(fn (QueryBuilder $who) => $who->where('a.user_id', $user->id)
                        ->orWhereIn('a.user_id', ApprovalDelegation::delegatorIdsFor($user)))
                    ->whereColumn('a.user_id', '<>', 'proposals.requester_id')
                    ->where(function (QueryBuilder $scope) {
                        $scope->whereColumn('a.project_id', 'proposals.project_id')
                            ->orWhere(function (QueryBuilder $shared) {
                                $shared->whereNull('a.project_id')
                                    ->whereNotExists(function (QueryBuilder $own) {
                                        $own->from('approvers as p')
                                            ->whereColumn('p.project_id', 'proposals.project_id')
                                            ->whereColumn('p.level', 'proposals.current_level');
                                    });
                            });
                    });
            });
    }
}
