<?php

namespace App\Models;

use App\Exceptions\ProposalException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['proposal_id', 'kind', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by'])]
class ProposalAttachment extends Model
{
    protected static function booted(): void
    {
        // File đính kèm là bằng chứng đã được băm vào nhật ký: phiếu đã nộp thì không thêm/xóa được
        static::creating(fn (ProposalAttachment $a) => $a->assertProposalEditable());
        static::deleting(fn (ProposalAttachment $a) => $a->assertProposalEditable());
        static::deleted(fn (ProposalAttachment $a) => Storage::disk(config('key-sign.attachments.disk'))->delete($a->path));
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Đường dẫn tải file qua route có kiểm tra quyền (file không bao giờ nằm trong thư mục web). */
    public function url(bool $download = false): string
    {
        return route('filament.admin.attachments.show', ['attachment' => $this] + ($download ? ['download' => 1] : []));
    }

    private function assertProposalEditable(): void
    {
        if (! $this->proposal->status->isEditable()) {
            throw new ProposalException('Phiếu đã nộp nên không thể thêm hoặc xóa file đính kèm.');
        }
    }
}
