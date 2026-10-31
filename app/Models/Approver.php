<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'level', 'user_id'])]
class Approver extends Model
{
    protected function casts(): array
    {
        return [
            'level' => 'integer',
        ];
    }

    /** NULL nghĩa là người duyệt dùng chung toàn công ty. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
