@props(['title' => null, 'breadcrumbs' => []])
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-backdrop h-full" x-data="{ sidebar: false }">
<div class="min-h-full">
    {{-- Mobile overlay --}}
    <div x-cloak x-show="sidebar" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" @click="sidebar = false"></div>

    <x-sidebar />

    <div class="lg:pl-64">
        <x-header :breadcrumbs="$breadcrumbs" />

        <main class="px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-7xl">
                {{ $slot }}
            </div>
        </main>
    </div>
</div>

<x-ui.flash />
<x-ui.confirm-dialog />
@if (auth()->user()->can('employee.create') || auth()->user()->can('employee.update'))
    <x-employee-modal />
@endif
</body>
</html>
