<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\SuppressionFactory;
use Andremellow\Feedback\Enums\SuppressionReason;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(SuppressionFactory::class)]
class Suppression extends Model
{
    /** @use HasFactory<SuppressionFactory> */
    use HasFactory;

    protected $table = 'feedback_suppressions';

    protected $fillable = [
        'address_hash',
        'reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reason' => SuppressionReason::class,
        ];
    }
}
