{{-- Single confirmation modal for the page; opened by <x-ui.confirm-form>. --}}
<div x-data="confirmDialog" @confirm.window="show($event.detail)" @keydown.escape.window="open = false">
    <div x-cloak x-show="open" class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-slate-900/50" @click="open = false"></div>
        <div x-show="open" x-transition class="relative w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <div class="flex gap-4">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full"
                      :class="tone === 'danger' ? 'bg-red-50 text-red-600' : 'bg-brand-50 text-brand-700'">
                    <x-icon name="alert" />
                </span>
                <div>
                    <h3 id="confirm-title" class="text-base font-semibold text-slate-900" x-text="title"></h3>
                    <p class="mt-1 text-sm text-slate-600" x-text="message"></p>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-ui.button variant="secondary" x-ref="cancel" @click="open = false">Cancel</x-ui.button>
                <button type="button" @click="confirm()" x-text="confirmLabel"
                        class="inline-flex items-center rounded-md px-3.5 py-2 text-sm font-medium text-white shadow-xs focus:outline-none focus-visible:ring-4"
                        :class="tone === 'danger' ? 'bg-red-600 hover:bg-red-700 focus-visible:ring-red-500/40' : 'bg-brand-700 hover:bg-brand-800 focus-visible:ring-brand-500/40'"></button>
            </div>
        </div>
    </div>
</div>
