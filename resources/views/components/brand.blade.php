@props(['dark' => false])
<div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    <div class="flex size-10 items-center justify-center rounded-lg {{ $dark ? 'bg-white' : 'bg-brand-800' }}">
        <span class="text-sm font-black tracking-tight {{ $dark ? 'text-brand-800' : 'text-white' }}">IT<span class="text-accent-500">A</span></span>
    </div>
    <div class="leading-tight">
        <p class="text-sm font-bold tracking-wide {{ $dark ? 'text-white' : 'text-slate-900' }}">ITAMS</p>
        <p class="text-[11px] {{ $dark ? 'text-brand-300' : 'text-slate-500' }}">National Polymer Group PLC.</p>
    </div>
</div>
