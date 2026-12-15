@props(['title' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @include('partials.pwa-head')
    @vite('resources/js/app.js')
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background: var(--pos-sidebar)">
    {{ $slot }}
</body>
</html>
