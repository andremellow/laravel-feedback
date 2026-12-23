@php($stylesheet = (string) config('feedback.panel.stylesheet'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? __('feedback::panel.title') }}</title>
    @if (preg_match('~\A(/|https?://)~', $stylesheet) === 1)
        <link rel="stylesheet" href="{{ $stylesheet }}">
    @elseif ($stylesheet !== '')
        @vite($stylesheet)
    @endif
    @livewireStyles
</head>
<body class="min-h-screen bg-white text-zinc-900 antialiased">
    <main class="mx-auto max-w-4xl p-4 sm:p-8">{{ $slot }}</main>
    @livewireScripts
    @fluxScripts
</body>
</html>
