<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="base-path" content="{{ rtrim(route('home', absolute: false), '/') }}">
        <meta name="asset-path" content="{{ rtrim(asset(''), '/') }}">
        <meta name="theme-color" content="#0E2A2B">
        {{-- Picks the dark theme before the first paint --}}
        <script nonce="{{ Vite::cspNonce() }}">
            if (@js($appearance ?? 'system') === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
            }
        </script>
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('icon-192.png') }}">
        <link rel="manifest" href="{{ route('manifest') }}">
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>Tender Match Engine</title>
            <meta name="description" content="{{ __('app.meta_description') }}">
            <meta property="og:title" content="Tender Match Engine">
            <meta property="og:description" content="{{ __('app.meta_description') }}">
            <meta property="og:image" content="{{ asset('social.png') }}">
            <meta property="og:type" content="website">
        </x-inertia::head>
        @unless (request()->routeIs('home', 'page', 'demo'))
            <meta name="robots" content="noindex">
        @endunless
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
