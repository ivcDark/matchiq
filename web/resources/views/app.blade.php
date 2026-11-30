<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'PickStat') }}</title>
        <meta name="description" content="PickStat — вероятности футбольных событий и рейтинг прогнозистов.">
        <meta name="theme-color" content="#0d2b1d">
        <meta property="og:site_name" content="PickStat">
        <meta property="og:title" content="{{ config('app.name', 'PickStat') }}">
        <meta property="og:image" content="{{ asset('icon-512.png') }}">

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
        <link rel="manifest" href="{{ asset('site.webmanifest') }}">

        <!-- Fonts: Syne (brand/titles) + Manrope (UI + lining numerals) -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800|syne:600,700,800&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased text-miq-ink">
        @inertia
    </body>
</html>
