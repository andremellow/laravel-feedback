<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\AccessTokenFactory;
use Andremellow\Feedback\Enums\TokenScope;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\Authorizable;

/**
 * The principal of an assistant call. The Gate sees the token itself, never its owner,
 * so an ability kept for administrators cannot be reached with a token. Its id is a ULID:
 * a rule of the app that compares ids can never mistake it for a numbered account.
 */
#[UseFactory(AccessTokenFactory::class)]
class AccessToken extends Model implements AuthenticatableContract, AuthorizableContract
{
    use Authenticatable, Authorizable;

    /** @use HasFactory<AccessTokenFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_access_tokens';

    protected $fillable = [
        'name',
        'token_hash',
        'scope',
        'admin_id',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];

    protected $hidden = ['token_hash'];

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => TokenScope::class,
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
        ];
    }
}
