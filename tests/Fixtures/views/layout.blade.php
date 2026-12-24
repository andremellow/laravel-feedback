<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>Layout of the app: {{ $title }}</title>
    <link rel="stylesheet" href="/host-app.css">
</head>
<body class="host-shell">{{ $slot }}</body>
</html>
