# andremellow/laravel-feedback

Ask people for feedback by email, keep the conversation, and reply only after a person
approves the text. Each app installs the package and writes one class that says who
belongs to each group.

- **First contact:** one email per account, once, with a published text and a daily cap.
- **Replies:** arrive by webhook, are filtered, and wait in the panel.
- **Assistant (MCP):** reads totals or filtered conversations and proposes replies. It never
  sees a list of people, a name or an address, and it cannot approve or send.
- **Panel:** Livewire, in English and Brazilian Portuguese.

This version sends email only. The specs live in `specs/001-feedback-pilot` (in Portuguese).

## Requirements

| What | Which |
| --- | --- |
| PHP / Laravel | 8.3 / 13 |
| Database | PostgreSQL or SQLite |
| Provider | Resend, with sending and receiving |
| Server | Scheduler, one queue worker, HTTPS |
| Cache | `database`, `redis`, `memcached` or `dynamodb`, the same for every server |
| App | A web login and a Gate that says who administers it |

## Install

### 1. Require it

The repository is public, so the build needs no credential to read it.

```bash
composer config repositories.laravel-feedback vcs https://github.com/andremellow/laravel-feedback.git
composer require andremellow/laravel-feedback
php artisan vendor:publish --tag=feedback-config
php artisan migrate
```

### 2. Write the audience provider

It implements `Andremellow\Feedback\Contracts\AudienceProvider`. Put its queries in a service of the app.

```php
final readonly class AppAudienceProvider implements AudienceProvider
{
    public function __construct(private AccountActivityService $activity) {}

    public function segments(): array
    {
        return [
            new SegmentDefinition(
                key: 'never_started',
                label: 'Never started',
                description: 'Accounts older than 15 days that never created anything.',
                contact: ContactPolicy::Email,
                templateKey: 'welcome',
            ),
        ];
    }

    public function candidates(string $segmentKey, CarbonImmutable $now): iterable
    {
        return $this->activity->candidateIds($segmentKey, $now);
    }

    public function evaluate(string $subjectId, string $segmentKey, CarbonImmutable $now): Evaluation
    {
        return $this->activity->isQuiet($subjectId, $now)
            ? Evaluation::eligible(['has_app' => $this->activity->hasApp($subjectId)])
            : Evaluation::notEligible('recent_activity');
    }

    public function contact(string $subjectId): ?Contact
    {
        return $this->activity->contact($subjectId);
    }

    public function activatedBetween(string $subjectId, string $segmentKey, CarbonImmutable $from, CarbonImmutable $until): bool
    {
        return $this->activity->cameBack($subjectId, $from, $until);
    }
}
```

Rules worth knowing:

- `description` is what the assistant reads to understand the group. Write fixed text, without
  anybody's data. The package refuses addresses, links and long numbers, but it cannot recognise a name.
- `candidates` may be broad. `evaluate` decides, and runs again right before each send.
- When the app is not sure about the signal, answer `Evaluation::reportOnly('some_reason')`, never eligible.
- The report evaluates every candidate and keeps the result for 5 minutes. Keep `evaluate` cheap.
- The panel shows your own codes, such as `has_app` and `recent_activity`, as plain words. To name
  them in your language, create `lang/vendor/feedback/{locale}/panel.php` (for example `pt_BR`) with
  only what you want to add:

  ```php
  return ['codes' => ['has_app' => 'tem o app', 'recent_activity' => 'atividade recente']];
  ```

### 3. Configure

In `config/feedback.php`:

| Key | What to set |
| --- | --- |
| `audience_provider` | The class above |
| `admin_guard` | The guard administrators use. Change it together with `panel.middleware` |
| `panel.prefix`, `mcp.path` | Where the panel and the MCP live |
| `timezone`, `window`, `default_locale` | Hours in which first contacts may leave, and the language used when a person's has no text |
| `caps`, `quota`, `alerts` | Match the Resend plan. Apps on the same Resend account share its quota and do not see each other's use |

In the environment:

| Variable | What it is |
| --- | --- |
| `FEEDBACK_ADMIN_GATE` | Name of the Gate. Missing or undefined denies everything |
| `FEEDBACK_FROM` | Sender people see, such as `Ana from Example <hello@reply.example.com>` |
| `FEEDBACK_REPLY_DOMAIN` | Subdomain that receives replies |
| `FEEDBACK_RESEND_SEND_KEY` | Sending-only key, restricted to the domain |
| `FEEDBACK_RESEND_READ_KEY` | Full access key: Resend offers no smaller one that reads received mail. Server only |
| `FEEDBACK_RESEND_WEBHOOK_SECRET` | Signing secret of the webhook |
| `FEEDBACK_HASH_KEY`, `FEEDBACK_UNSUBSCRIBE_KEY` | Two different secrets of 32 characters or more. Never change them: old blocks and old unsubscribe links would stop working |

`APP_URL` must be the public address of the app. The unsubscribe links are built from it.

### 4. Show the panel in the app

The package ships a default look. The host does not create a CSS file.

To keep the panel inside the app, set `panel.layout` to a Blade component layout, for example
`components.layouts.admin`. It receives `title` and the slot. Livewire adds its scripts when the
layout leaves them out. The screens of the panel then live in the menu of the app:

```blade
@foreach (\Andremellow\Feedback\Facades\Feedback::panelItems() as $item)
    <a href="{{ $item->url }}" @if ($item->active) aria-current="page" @endif>{{ $item->label }}</a>
@endforeach
```

Each item has `key`, `label`, `route`, `url` and `active`. Overview, Conversations, Approvals and
Texts are the four screens. A conversation marks Conversations; a text marks Texts.

When `panel.layout` is set, the panel uses the CSS already loaded by that layout. The default look
of the package still loads, with a low weight, so a host that styles `button`, `input` and headings
keeps its own appearance.

To replace the default look, set `panel.stylesheet` to a URL, a path that starts with `/`, or a Vite
entry.

To change only a few rules, create `public/css/feedback.css` with those overrides. The package loads
that file when it exists. `panel.override_stylesheet` names another file, in the same shapes as
`panel.stylesheet`.

### 5. Forget removed accounts

Call this where the app deletes an account. It may run inside the same transaction.

```php
use Andremellow\Feedback\Facades\Feedback;

Feedback::forget($user->id);
```

It erases the texts and keeps only what stops the package from writing to that address again.

### 6. Run the scheduler and the worker

The package schedules its own three commands. The server must run `php artisan schedule:run` every minute, and a worker must listen to the `feedback` queue:

```bash
php artisan queue:work --queue=default,feedback
```

- `retry_after` of the queue connection must be 90 seconds or more. The jobs stop at 60.
- To use the default queue, set `queue.name` to `null`.

### 7. Set up Resend

1. Add one subdomain only for this, such as `reply.example.com`, with sending and receiving. Do not put the MX on the root domain.
2. Turn open and click tracking off for it.
3. Create the two keys listed above.
4. Add a webhook to `https://<app>/feedback/webhooks/resend` with `email.received`, `email.delivered`, `email.bounced` and `email.complained`.

### 8. Go live

1. Open the panel, write and publish the text of each group, in each language, and use "Send test to me".
2. Run the first contact while sending is off. It only simulates and shows the totals.
3. In the first real test, confirm that a reply from another address is held. Resend's documentation does not say outright that `from` is the address in the header.
4. Update the privacy policy of the app.
5. Turn sending on.

## Approvals on your iPhone (odkey)

Optional. With it on, publishing a text and turning sending on wait until the administrator approves
them on their iPhone, in the odkey app. A leaked password is not enough to change what people receive.

1. Install odkey in the app, once (every package in the app shares it): see `odkey/laravel`.
   ```bash
   php artisan odkey:install
   ```
2. Turn it on: `FEEDBACK_ODKEY_ENABLED=true`.
3. Link the iPhone in the panel, under Security, right after signing in.

If the app already has its own screen to link the iPhone (`<x-odkey::devices />`), hide this one:

```php
'odkey' => ['pairing_ui' => false],
```

The actions that wait are in `feedback.odkey.actions`: `template.publish` and `sending.on` by default;
add `sending.off` to guard turning it off too (left out so stopping is never held up). The iPhone shows
"Publish the text "welcome" (pt)"; an approval works once, for that text, within `feedback.odkey.ttl`
seconds.

## Assistants

The package never starts a first contact by itself. An assistant calls the MCP at `POST /feedback/mcp`, with a token in the `Authorization: Bearer` header.

| Token | May do | May not do |
| --- | --- | --- |
| `routine` | Read totals, groups and published texts; run the first contact | Read conversations |
| `support` | Read filtered conversations; propose a reply | Run the first contact, approve or send |

```bash
php artisan feedback:token-issue routine --admin=<account id> --name="Daily routine"
php artisan feedback:token-list
php artisan feedback:token-revoke <id>
```

A token is shown once, lasts 30 days and stops when its owner is no longer an administrator.

**Security rules for the operator:**

- Never give both tokens to the same assistant. Use separate assistants, routines and vaults. A person can hide an instruction in a reply, and whoever reads replies must not be able to start sends.
- Never let an assistant use a browser that is signed in to the panel. There it could approve its own text.
- The filter hides addresses, links and long numbers. It does not recognise names, so an assistant may read a name that a person wrote.
- If a token leaks, revoke it and turn sending off.

## Daily use

- **Approvals:** open the conversation, read it whole, then approve, edit or reject. An approval lasts 10 minutes and covers exactly the text on the screen.
- **Uncertain send:** the provider did not confirm. Look for it in Resend and say in the panel if it left. The package never tries again by itself.
- **Held message:** it came from another address or failed the email checks. The assistant does not see it until an administrator accepts it. The panel does not store the other address; look for it in Resend when the text is not enough.
- **Try to fetch again:** a text that arrives after a newer message of the same person joins the history. It does not reopen a closed or answered conversation, so read the history there.
- **Asked to stop:** one button blocks the person for good, also for replies.
- **Writing a reply from nothing:** there is no screen for it. Edit a proposal instead.

| Command | When | What it does |
| --- | --- | --- |
| `feedback:review-stuck` | every 5 minutes | Sends interrupted messages to review |
| `feedback:reconcile-inbound` | every 30 minutes | Finds replies whose notice was lost. After a long stop use `--days=30` |
| `feedback:purge` | daily | Erases old texts |

## Good to know

- **Public routes:** the webhook, the unsubscribe page, the default panel stylesheet and the MCP answer without a session. Livewire also registers its own (`livewire-*/…`, including file upload and preview). The package does not use uploads.
- **Panel middleware:** whatever is in `panel.middleware` also runs on the later requests of Livewire.
- **Count of the app's mail:** a message sent inside a transaction that rolls back is not counted. Mail sent without Laravel's mailer, or by another app on the same account, is not counted either.
- **SQLite with more than one process:** in the connection, set `transaction_mode` to `IMMEDIATE`, `journal_mode` to `wal` and `busy_timeout` to `5000`. With Laravel's defaults, an MCP client that opens two requests at once already fails with "database is locked".
- **Caches of the deploy:** `config:cache`, `route:cache` and `view:cache` work with the package. Run them after changing `config/feedback.php`.
- **After the first release,** the tables change only through new migrations.

## Develop

```bash
composer install
composer test          # SQLite
composer test:pgsql    # PostgreSQL
composer lint
```

The PostgreSQL suite **drops every table** of its database. Use a throwaway one and point
`FEEDBACK_TEST_PG_HOST`, `_PORT`, `_DATABASE`, `_USERNAME` and `_PASSWORD` to it. No test reaches the network.
