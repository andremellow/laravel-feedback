<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Support\Administrators;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Records who did what, by codes and counts only. */
final readonly class AuditService
{
    /** Above any real count and below any phone number. */
    private const int MAX_COUNT = 9_999_999;

    public function __construct(private Auth $auth, private Administrators $administrators, private Config $config) {}

    /** @param  array<string, bool|int|string|null>  $meta */
    public function record(AuditAction $action, ?string $subjectCode = null, array $meta = []): AuditEvent
    {
        foreach ([$subjectCode, ...array_keys($meta), ...array_values($meta)] as $value) {
            if ((is_string($value) && ! self::isCode($value)) || (is_int($value) && abs($value) > self::MAX_COUNT)) {
                // The value stays out of the message: it could be personal data.
                throw new InvalidArgumentException('The audit accepts only codes and counts.');
            }
        }

        [$type, $ref] = $this->actor();

        return AuditEvent::query()->create([
            'actor_type' => $type,
            'actor_ref' => $ref,
            'action' => $action,
            'subject_code' => $subjectCode,
            'meta' => $meta,
        ]);
    }

    public function lastFirstContact(): ?AuditEvent
    {
        return AuditEvent::query()->where('action', AuditAction::FirstContactRun)->latest('id')->first();
    }

    /** @return array{ActorType, ?string} */
    public function actor(): array
    {
        $current = $this->auth->guard()->user();

        if ($current instanceof AccessToken) {
            return [ActorType::Token, $current->id];
        }

        $person = $this->auth->guard($this->config->get('feedback.admin_guard'))->user();

        return $person !== null && $this->administrators->includes($person)
            ? [ActorType::Admin, (string) $person->getAuthIdentifier()]
            : [ActorType::System, null];
    }

    private static function isCode(string $value): bool
    {
        // A public code may have a long run of digits by chance; a phone number is never one.
        return Str::isUlid($value) || (preg_match('/\A[A-Za-z0-9_.:-]{1,64}\z/', $value) === 1 && preg_match('/\d{8,}/', $value) === 0);
    }
}
