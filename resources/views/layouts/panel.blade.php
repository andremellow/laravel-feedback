<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? __('feedback::panel.title') }}</title>
    @include('feedback::panel.styles')
    @livewireStyles
</head>
<body>
    <main class="feedback-shell">{{ $slot }}</main>
    @livewireScripts
</body>
</html>
