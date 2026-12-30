<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        @if(request()->is('mobile-admin', 'mobile-admin/*'))
        <link rel="manifest" href="/mobile-admin-assets/manifest.webmanifest">
        <meta name="theme-color" content="#0b1220">
        @endif
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="{{ request()->is('mobile-admin', 'mobile-admin/*') ? '/mobile-admin-assets/icon-192.png' : '/apple-touch-icon.png' }}">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @php($seo = \App\Support\PageSeo::current())
        <x-inertia::head>
            <title>{{ $seo['title'] }}</title>
            @if($seo['description'])
                <meta name="description" content="{{ $seo['description'] }}">
            @endif
        </x-inertia::head>
        <meta name="robots" content="{{ $seo['robots'] }}">
        @if($seo['canonical'])
            <link rel="canonical" href="{{ $seo['canonical'] }}">
        @endif
        @php($structuredData = \App\Support\PageSeo::structuredData())
        @if($structuredData)
            <script type="application/ld+json" data-chipaxia-seo>{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        @endif
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
        <noscript>
            @include('seo.fallback')
        </noscript>
    </body>
</html>
