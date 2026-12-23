<?php

/*
 * The rules of andremellow/laravel-standard, applied to this package: the test it
 * ships only looks at App. Do not weaken a rule here to make a change pass.
 */

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

arch('debugging calls never ship')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'die', 'print_r'])
    ->not->toBeUsed();

arch('environment values are read through config()')
    ->expect('env')
    ->not->toBeUsedIn('Andremellow\Feedback');

arch('the container is only asked in the service provider')
    ->expect(['app', 'resolve'])
    ->not->toBeUsedIn('Andremellow\Feedback');

arch('Actions have one public handle() method')
    ->expect('Andremellow\Feedback\Actions')
    ->classes()
    ->toHaveMethod('handle')
    ->not->toHavePublicMethodsBesides(['__construct', 'handle']);

arch('Services are named for their domain')
    ->expect('Andremellow\Feedback\Services')
    ->classes()
    ->toHaveSuffix('Service');

arch('Models are Eloquent models')
    ->expect('Andremellow\Feedback\Models')
    ->classes()
    ->toExtend(Model::class);

arch('Enums are enums')
    ->expect('Andremellow\Feedback\Enums')
    ->toBeEnums();

arch('Contracts are interfaces')
    ->expect('Andremellow\Feedback\Contracts')
    ->toBeInterfaces();

arch('Form Requests extend FormRequest')
    ->expect('Andremellow\Feedback\Http\Requests')
    ->classes()
    ->toExtend(FormRequest::class)
    ->toHaveSuffix('Request');

arch('Controllers are named Controller')
    ->expect('Andremellow\Feedback\Http\Controllers')
    ->classes()
    ->toHaveSuffix('Controller');

arch('Jobs are queued')
    ->expect('Andremellow\Feedback\Jobs')
    ->classes()
    ->toImplement(ShouldQueue::class);

arch('transactions belong to Actions')
    ->expect(DB::class)
    ->toOnlyBeUsedIn('Andremellow\Feedback\Actions');

arch('the package never reads the app')
    ->expect('Andremellow\Feedback')
    ->not->toUse(['App', 'Workbench']);

/** @return array<string, string> Contents by path. A folder that does not exist yet has none. */
function sources(string ...$folders): array
{
    $sources = [];

    foreach ($folders as $folder) {
        $path = __DIR__.'/../src/'.$folder;

        foreach (is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) : [] as $file) {
            if ($file->getExtension() === 'php') {
                $sources[substr($file->getPathname(), strlen(__DIR__.'/../src/'))] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    return $sources;
}

/** Finds a query, also one that starts at a relation. The list of models comes from the folder. */
function queryPattern(): string
{
    $models = implode('|', array_map(fn (string $path): string => basename($path, '.php'), array_keys(sources('Models'))));

    return '/\b('.$models.')::(?!class\b)'
        .'|::query\(|newQuery|DB::(?!transaction\()'
        .'|->(where\w*|orWhere\w*|firstOrFail|findOrFail|firstOrCreate|updateOrCreate|insertOrIgnore|lockForUpdate|getConnection|save|saveQuietly|forceDelete|createMany)\('
        .'|->\w+\(\)->(create|update|delete|get|first|find|pluck|exists|count|sync|attach|detach)\(/';
}

it('keeps queries out of everything but Services', function () {
    expect(array_keys(preg_grep(queryPattern(), sources('Actions', 'Livewire', 'Mcp', 'Http', 'Jobs', 'Listeners', 'Console', 'Gateways', 'Support', 'Data'))))->toBe([]);
});

it('recognises every way of writing a query', function (string $code) {
    expect(preg_match(queryPattern(), $code))->toBe(1);
})->with(['Setting::where("id", 1)', 'Setting::find(1)', 'Setting::create([])', 'Setting::query()', 'DB::table("x")', '$row->drafts()->where("x", 1)', '$row->getConnection()->transaction(fn () => 1)', '$row->drafts()->create([])', '$row->drafts()->get()', '$row->save()']);

it('names policies for what they are', function () {
    expect(array_filter(array_keys(sources('Policies')), fn (string $path): bool => ! str_ends_with($path, 'Policy.php')))->toBe([]);
});

it('authorizes inside every Action that a person or a token can start', function () {
    // Nobody is signed in for these: their proof is a signature, the queue or the server console.
    $withoutPerson = [
        'AbandonInbound', // Queue, when a message could not be fetched.
        'CancelOutbound', // Queue or server schedule. A person rejects through an Action of its own.
        'DispatchOutbound', // Queue. The message was authorized when its row was written.
        'FlagUncertainDelivery', // Queue, when a send died halfway.
        'ForgetSubject', // Called by the app when an account is removed, often by a job.
        'IngestInbound', // Queue.
        'IssueToken', // Server console.
        'PurgeContent', // Server schedule.
        'ReceiveMailNotice', // Signature of the provider.
        'ReconcileInbound', // Server schedule.
        'RecordAppMail', // Listener of mail the app already sent.
        'RegisterInbound', // Signed notice or server schedule.
        'ReviewStuckMessages', // Server schedule.
        'RevokeToken', // Server console.
        'Unsubscribe', // Signed link.
    ];
    $missing = array_filter(
        sources('Actions'),
        fn (string $code, string $path): bool => ! in_array(basename($path, '.php'), $withoutPerson, true) && ! str_contains($code, 'authorize(FeedbackAbility::'),
        ARRAY_FILTER_USE_BOTH,
    );

    expect(array_keys($missing))->toBe([]);
});
