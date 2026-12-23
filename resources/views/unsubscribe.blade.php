<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('feedback::unsubscribe.title', [], $locale) }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { font: 1.0625rem/1.5 system-ui, sans-serif; margin: 0; min-height: 100vh; display: grid; place-items: center; }
        main { max-width: 26rem; padding: 2rem 1.5rem; }
        h1 { font-size: 1.375rem; margin: 0 0 .75rem; }
        button { font: inherit; font-weight: 600; min-height: 2.75rem; padding: 0 1.25rem; border: 0; border-radius: .5rem; background: #1f2937; color: #fff; cursor: pointer; }
        button:focus-visible { outline: 3px solid #60a5fa; outline-offset: 2px; }
        @media (prefers-color-scheme: dark) { button { background: #f3f4f6; color: #111827; } }
    </style>
</head>
<body>
    <main>
        @if ($done)
            <h1>{{ __('feedback::unsubscribe.done_title', [], $locale) }}</h1>
            <p>{{ __('feedback::unsubscribe.done_text', [], $locale) }}</p>
        @else
            <h1>{{ __('feedback::unsubscribe.title', [], $locale) }}</h1>
            <p>{{ __('feedback::unsubscribe.text', [], $locale) }}</p>
            <form method="post">
                <button type="submit">{{ __('feedback::unsubscribe.confirm', [], $locale) }}</button>
            </form>
        @endif
    </main>
</body>
</html>
