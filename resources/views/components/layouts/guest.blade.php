@props(['title' => null])
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-ink-950">
<div class="auth-scene relative flex min-h-full items-center justify-center overflow-hidden px-4 py-8 short:py-4">
    {{-- Animated backdrop --}}
    <div class="auth-grid" aria-hidden="true"></div>
    <div class="auth-blob auth-blob--a" aria-hidden="true"></div>
    <div class="auth-blob auth-blob--b" aria-hidden="true"></div>
    <div class="auth-blob auth-blob--c" aria-hidden="true"></div>
    <div class="auth-target" aria-hidden="true"><span></span><span></span><span></span></div>
    <div class="auth-particles" aria-hidden="true">
        @for ($i = 0; $i < 18; $i++)<i style="--i: {{ $i }}"></i>@endfor
    </div>

    {{-- Glass card --}}
    <main class="auth-card relative w-full max-w-md">
        <div class="flex flex-col items-center text-center">
            <img src="{{ asset('images/npoly-logo.png') }}" alt="NPOLY — National Polymer"
                 class="auth-logo size-20 rounded-2xl shadow-lg shadow-black/30 ring-1 ring-white/20 short:size-16">
            <p class="mt-4 text-[11px] font-semibold tracking-[0.25em] text-brand-200 uppercase short:mt-3">IT Asset Management System</p>
        </div>

        <div class="mt-5 short:mt-4">
            {{ $slot }}
        </div>

        <p class="mt-6 text-center text-[11px] text-brand-300/80 short:mt-4">National Polymer Group PLC. · Department of IT &amp; MIS</p>
    </main>
</div>
</body>
</html>
