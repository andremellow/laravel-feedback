<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\RecipientFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(RecipientFactory::class)]
class Recipient extends Model
{
    /** @use HasFactory<RecipientFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_recipients';

    protected $fillable = [
        'public_code',
        'subject_id',
        'address_hash',
        'locale',
    ];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_code'];
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'recipient_id');
    }

    /**
     * The account still exists.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withAccount(Builder $query): void
    {
        $query->whereNotNull('subject_id');
    }
}
