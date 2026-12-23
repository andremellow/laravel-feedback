<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\QuotaCounterFactory;
use Andremellow\Feedback\Enums\QuotaKind;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(QuotaCounterFactory::class)]
class QuotaCounter extends Model
{
    /** @use HasFactory<QuotaCounterFactory> */
    use HasFactory;

    protected $table = 'feedback_quota_counters';

    protected $fillable = [
        'period',
        'kind',
        'count',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => QuotaKind::class,
            'count' => 'integer',
        ];
    }
}
