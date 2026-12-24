<?php

return [
    /*
     * The one class every app writes. It implements
     * Andremellow\Feedback\Contracts\AudienceProvider.
     */
    'audience_provider' => null,

    /*
     * Name of the Gate that says who administers the app. Without it, or when
     * the app never defined it, everything is denied.
     */
    'admin_gate' => env('FEEDBACK_ADMIN_GATE'),

    /* Session guard used by administrators, the same as in panel.middleware. Also resolves the owner of a token. */
    'admin_guard' => 'web',

    'panel' => [
        'enabled' => true,
        'prefix' => 'feedback',
        'middleware' => ['web', 'auth:web'],
        /* Blade component layout of the app. It receives title and the slot. Null uses the layout of the package. Livewire adds its own scripts when the layout leaves them out. */
        'layout' => null,
        /* Host stylesheet that replaces the default look of the package: a URL, a path that starts with /, or a Vite entry. Null uses the default look. */
        'stylesheet' => null,
        /* Optional overrides, loaded after the stylesheet above. A URL, a path that starts with /, or a Vite entry. Null loads public/css/feedback.css when that file exists. */
        'override_stylesheet' => null,
    ],

    'mcp' => [
        'enabled' => true,
        'path' => 'feedback/mcp',
        'per_minute' => 30,
    ],

    'webhook' => ['path' => 'feedback/webhooks/resend'],

    'unsubscribe' => ['path' => 'feedback/unsubscribe'],

    'default_locale' => 'pt',

    /* Sender shown to people, for example "Ana from Example <hello@reply.example.com>". */
    'from' => env('FEEDBACK_FROM'),

    /* Dedicated subdomain that receives the replies. */
    'reply_domain' => env('FEEDBACK_REPLY_DOMAIN'),

    /* Time zone of the sending window. Quotas are always counted in UTC, as Resend does. */
    'timezone' => 'America/Sao_Paulo',

    /* Hours [from, until) in which automatic messages may leave. */
    'window' => [9, 18],

    'caps' => [
        /* Automatic messages per day: 1 to 25. */
        'automatic' => 5,
        /* Everything the package sends per day. */
        'total' => 40,
    ],

    'quota' => [
        /* Limits of the Resend plan. A null daily limit means the plan has none. */
        'daily' => 100,
        'monthly' => 3000,
        /* Kept free for the app's own mail. Automatic messages stop before it. */
        'app_reserve' => 40,
        'app_reserve_monthly' => 1200,
        /* Count mail the app sends through Resend. */
        'count_app_mail' => true,
        /* Mailer names to count. Null counts every mailer that uses Resend. */
        'mailers' => null,
    ],

    'alerts' => [
        'inbound_day' => 20,
        'account_day' => 60,
        'account_month' => 1800,
    ],

    'queue' => [
        'connection' => null,
        /* Null uses the default queue of the app. */
        'name' => 'feedback',
    ],

    'schedule' => ['enabled' => true],

    'approval_minutes' => 10,

    'token_days' => 30,

    /* How often to look for replies whose notice was lost: 5 to 60. */
    'reconcile_minutes' => 30,

    'retention' => [
        'raw_days' => 30,
        'content_days' => 180,
    ],

    'resend' => [
        /* Sending-only key, restricted to the domain. */
        'send_key' => env('FEEDBACK_RESEND_SEND_KEY'),
        /* Full access key, needed to read received mail. Server only. */
        'read_key' => env('FEEDBACK_RESEND_READ_KEY'),
        'webhook_secret' => env('FEEDBACK_RESEND_WEBHOOK_SECRET'),
        'timeout' => 15,
    ],

    /* Secret of the address and token fingerprints. Never change it: old blocks would stop matching. */
    'hash_key' => env('FEEDBACK_HASH_KEY'),

    /* Secret of the unsubscribe links. Never change it: links already sent would stop working. */
    'unsubscribe_key' => env('FEEDBACK_UNSUBSCRIBE_KEY'),

    /*
     * Approvals on the administrator's iPhone (odkey/laravel). The app installs odkey once
     * (php artisan odkey:install); this package uses that identity.
     */
    'odkey' => [
        'enabled' => (bool) env('FEEDBACK_ODKEY_ENABLED', false),
        /* Actions that wait for the iPhone: template.publish, sending.on, sending.off. */
        'actions' => ['template.publish', 'sending.on'],
        /* Seconds an approval may be used for, once. */
        'ttl' => 300,
        /* Show the panel screen to link an iPhone. Off when the app already has one. */
        'pairing_ui' => true,
    ],
];
