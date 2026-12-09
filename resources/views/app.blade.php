<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">

        <title inertia>{{ config('app.name', 'Seratus Art') }}</title>

        {{-- Default: no remote font or analytics requests. Opt in only in production. --}}
        @php($measurementId = config('seratus.analytics.measurement_id'))
        @if(app()->environment('production') && config('seratus.analytics.enabled') && is_string($measurementId) && preg_match('/\AG-[A-Z0-9]{4,20}\z/', $measurementId))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $measurementId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());

            gtag('config', @json($measurementId));
        </script>
        @endif
        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased scrollbar bg-slate-100 dark:bg-slate-900">
        @inertia
    </body>
</html>
