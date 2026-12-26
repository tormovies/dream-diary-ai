<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>@yield('title', config('app.name', 'Сновидец.ру'))</title>

        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}">

        {{-- Без Метрики и внешних скриптов: заблокированные/лимитированные не должны считаться посетителями --}}
        <style>
            .blocked-card { max-width: 40rem; margin: 8vh auto; padding: 2rem 1.5rem; text-align: center;
                background: #fff; border: 1px solid #e5e7eb; border-radius: 1rem; box-shadow: 0 10px 25px rgba(0,0,0,.08); }
            .blocked-icon { width: 5rem; height: 5rem; margin: 0 auto 1.5rem; display: flex; align-items: center; justify-content: center;
                background: #f3f4f6; border-radius: 9999px; font-size: 2.25rem; }
            .blocked-h1 { font-size: 1.875rem; font-weight: 700; color: #111827; margin: 0 0 1rem; }
            .blocked-p { font-size: 1.05rem; color: #374151; margin: 0 0 1rem; line-height: 1.6; }
            .blocked-muted { font-size: .95rem; color: #6b7280; }
            .blocked-btn { display: inline-block; margin: .25rem; padding: .7rem 1.4rem; border-radius: .5rem;
                font-weight: 600; text-decoration: none; color: #fff !important; background: #7c3aed; }
            .blocked-btn:hover { background: #6d28d9; }
            .blocked-btn-secondary { background: #e5e7eb; color: #1f2937 !important; }
            .blocked-btn-secondary:hover { background: #d1d5db; }
            .blocked-link { color: #7c3aed; }
            @media (prefers-color-scheme: dark) {
                body { background: #111827; color: #f3f4f6; }
                .blocked-card { background: #1f2937; border-color: #374151; }
                .blocked-icon { background: #374151; }
                .blocked-h1 { color: #f9fafb; }
                .blocked-p { color: #d1d5db; }
                .blocked-muted { color: #9ca3af; }
                .blocked-btn-secondary { background: #374151; color: #e5e7eb !important; }
                .blocked-btn-secondary:hover { background: #4b5563; }
                .blocked-link { color: #a78bfa; }
            }
        </style>
    </head>
    <body class="font-sans antialiased">
        @yield('content')
    </body>
</html>
