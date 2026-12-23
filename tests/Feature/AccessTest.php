<?php

use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Models\AccessToken;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Workbench\App\Models\User;

/** @return list<string> */
function abilitiesOf(mixed $user): array
{
    return array_values(array_map(
        fn (FeedbackAbility $ability) => $ability->name,
        array_filter(FeedbackAbility::cases(), fn (FeedbackAbility $ability) => Gate::forUser($user)->allows($ability)),
    ));
}

it('gives an administrator session only what a person decides', function () {
    expect(abilitiesOf(administrator()))->toBe(['Approve', 'Publish', 'Sending']);
});

it('gives nothing to guests and ordinary people', function () {
    expect(abilitiesOf(null))->toBe([])->and(abilitiesOf(User::factory()->create()))->toBe([]);
});

it('gives a token only its own scope', function () {
    $admin = administrator();

    expect(abilitiesOf(AccessToken::factory()->create(['admin_id' => (string) $admin->id])))->toBe(['Routine'])
        ->and(abilitiesOf(AccessToken::factory()->support()->create(['admin_id' => (string) $admin->id])))->toBe(['Support']);
});

it('gives nothing to a token that is revoked, expired or whose owner lost the access', function () {
    $admin = administrator();
    $owner = ['admin_id' => (string) $admin->id];
    $token = AccessToken::factory()->create($owner);

    expect(abilitiesOf(AccessToken::factory()->revoked()->create($owner)))->toBe([])
        ->and(abilitiesOf(AccessToken::factory()->expired()->create($owner)))->toBe([])
        ->and(abilitiesOf($token))->toBe(['Routine']);

    $admin->update(['is_admin' => false]);
    expect(abilitiesOf($token))->toBe([]);

    $admin->delete();
    expect(abilitiesOf($token))->toBe([]);
});

it('denies everyone when the administrator gate is missing', function (mixed $gate) {
    $admin = administrator();
    config(['feedback.admin_gate' => $gate]);

    expect(abilitiesOf($admin))->toBe([])
        ->and(abilitiesOf(AccessToken::factory()->create(['admin_id' => (string) $admin->id])))->toBe([]);
})->with(['not set' => null, 'empty' => '', 'never defined' => 'unknown-gate', 'one of ours' => 'feedback.approve']);

it('answers before any shortcut the app registers', function (Closure $shortcut) {
    Gate::before($shortcut);
    $owner = ['admin_id' => (string) administrator()->id];

    expect(abilitiesOf(AccessToken::factory()->create($owner)))->toBe(['Routine'])
        ->and(abilitiesOf(AccessToken::factory()->support()->create($owner)))->toBe(['Support'])
        ->and(abilitiesOf(AccessToken::factory()->revoked()->create($owner)))->toBe([])
        ->and(Gate::forUser(AccessToken::factory()->create($owner))->allows('administer'))->toBeFalse()
        ->and(abilitiesOf(null))->toBe([]);
})->with([
    'first account is super admin' => fn ($user) => $user->getAuthIdentifier() == 1 ? true : null,
    'everyone is' => fn () => true,
    'typed for its own user' => fn (User $user) => $user->is_admin ? true : null,
]);

it('leaves the other abilities of the app alone', function () {
    Gate::define('app-ability', fn (User $user): bool => true);

    expect(Gate::forUser(User::factory()->create())->allows('app-ability'))->toBeTrue();
});

it('never gives a token the id of an account', function () {
    expect(Str::isUlid(AccessToken::factory()->create()->id))->toBeTrue();
});
