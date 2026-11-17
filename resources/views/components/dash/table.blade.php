@props(['heads'])
{{-- Compact breakdown table inside a dashboard card; first column left, the rest right-aligned. --}}
<div {{ $attributes->merge(['class' => 'mt-4 overflow-hidden rounded-xl border border-slate-200/80']) }}>
    <div class="max-h-[11.5rem] overflow-y-auto">
        <table class="w-full text-sm">
            <thead class="sticky top-0 bg-slate-50/95 backdrop-blur">
                <tr>
                    @foreach ($heads as $i => $h)
                        <th class="px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-slate-500 uppercase {{ $i === 0 ? 'text-left' : 'text-right' }}">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                {{ $slot }}
            </tbody>
        </table>
    </div>
</div>
