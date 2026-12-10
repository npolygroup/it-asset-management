<x-layouts.guest title="Sign in">
    <div class="text-center">
        <h1 class="text-2xl font-semibold tracking-tight !text-white">Welcome back</h1>
        <p class="mt-1 text-sm text-brand-200">Sign in with your ITAMS username or email address.</p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4 short:mt-5 short:space-y-3.5" x-data="{ reveal: false, busy: false }" @submit="busy = true">
        @csrf

        @php($idError = $errors->first('identifier'))
        <div>
            <label for="identifier" class="auth-label">Username or email</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-brand-200">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-3.5 4.5-5 8-5s6.5 1.5 8 5"/></svg>
                </span>
                <input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" required autofocus
                       autocomplete="username" maxlength="150" placeholder="e.g. 10234"
                       @if ($idError) aria-invalid="true" aria-describedby="identifier_error" @endif
                       class="auth-input pl-10 {{ $idError ? 'is-invalid' : '' }}">
            </div>
            @if ($idError)<p id="identifier_error" class="auth-error">{{ $idError }}</p>@endif
        </div>

        @php($pwError = $errors->first('password'))
        <div>
            <label for="password" class="auth-label">Password</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-brand-200">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                </span>
                <input id="password" name="password" :type="reveal ? 'text' : 'password'" type="password" required
                       autocomplete="current-password" maxlength="255" placeholder="••••••••"
                       @if ($pwError) aria-invalid="true" aria-describedby="password_error" @endif
                       class="auth-input pr-10 pl-10 {{ $pwError ? 'is-invalid' : '' }}">
                <button type="button" @click="reveal = !reveal" class="absolute inset-y-0 right-0 flex items-center px-3 text-brand-200 transition-colors hover:text-white"
                        :aria-label="reveal ? 'Hide password' : 'Show password'">
                    <x-icon name="eye" class="size-4" />
                </button>
            </div>
            @if ($pwError)<p id="password_error" class="auth-error">{{ $pwError }}</p>@endif
        </div>

        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-brand-100">
            <input type="checkbox" name="remember" value="1" class="size-4 rounded accent-accent-500">
            Keep me signed in on this computer
        </label>

        <button type="submit" class="auth-submit" :disabled="busy">
            <span x-show="!busy">Sign in</span>
            <span x-cloak x-show="busy" class="inline-flex items-center gap-2">
                <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                Signing in…
            </span>
        </button>
    </form>

    <p class="mt-5 text-center text-xs text-brand-200/80 short:mt-4">
        Forgot your password? Contact the IT department to have it reset.
    </p>
</x-layouts.guest>
