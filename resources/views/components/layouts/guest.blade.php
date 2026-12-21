<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <main class="flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6">
        <a href="{{ url('/') }}" class="mb-6 text-2xl font-semibold tracking-tight text-indigo-700">{{ config('app.name') }}</a>

        <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8">
            {{ $slot }}
        </div>
    </main>
</body>
</html>
