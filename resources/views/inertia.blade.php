<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111311">
    <link rel="icon" href="{{ asset('clubarr-icon.svg') }}">
    @vite('resources/js/clubarr.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
