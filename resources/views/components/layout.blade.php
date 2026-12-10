@props(['title', 'description' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($description)
            <meta name="description" content="{{ $description }}">
        @endif

        <title>{{ $title }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-black antialiased dark:bg-zinc-950 dark:text-white">
        <x-community-banner />

        <div class="mx-auto flex max-w-7xl flex-col px-5 pb-16 lg:px-12 lg:pb-30">
            <x-site-nav />

            {{ $slot }}
        </div>
    </body>
</html>
