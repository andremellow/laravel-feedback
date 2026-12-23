<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\ApprovalFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(ApprovalFactory::class)]
class Approval extends Model
{
    /** @use HasFactory<ApprovalFactory> */
    use HasFactory;

    protected $table = 'feedback_approvals';

    protected $fillable = [
        'draft_id',
        'body_hash',
        'approved_by',
        'approved_at',
        'expires_at',
        'consumed_at',
    ];

    /** @return BelongsTo<ReplyDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(ReplyDraft::class, 'draft_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function usable(Builder $query, CarbonImmutable $now): void
    {
        $query->whereNull('consumed_at')->where('expires_at', '>', $now);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
