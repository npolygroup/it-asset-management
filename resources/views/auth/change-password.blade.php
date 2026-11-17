<x-layouts.app title="Change password" :breadcrumbs="['Change password' => null]">
    <x-ui.page-header title="Change password" description="Use at least 10 characters with upper and lower case letters, a number and a symbol." />

    @if (session('warning'))
        <x-ui.alert type="warning" class="mb-6 max-w-xl">{{ session('warning') }}</x-ui.alert>
    @endif

    <x-ui.card class="max-w-xl">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            @method('PUT')
            <x-ui.input type="password" name="current_password" label="Current password" required autocomplete="current-password" />
            <x-ui.input type="password" name="password" label="New password" required autocomplete="new-password" />
            <x-ui.input type="password" name="password_confirmation" label="Confirm new password" required autocomplete="new-password" />
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-5">
                <x-ui.button type="submit" icon="key">Update password</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.app>
