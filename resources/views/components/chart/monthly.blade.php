@props(['months', 'icon' => 'chart'])
{{--
    Grouped columns: handovers vs takeovers per month. Two series on ONE axis (same unit: documents).
    Legend always present for 2 series; series colours validated (see app.css). Hover a month for exact values.
--}}
@php
    $max = max(1, collect($months)->max(fn ($m) => max($m['handovers'], $m['takeovers'])));
    // Nice axis ceiling and 4 gridlines.
    $step = max(1, (int) ceil($max / 4));
    $top = $step * 4;
    $n = count($months);
    $W = 720; $H = 220; $padL = 32; $padB = 26; $padT = 10;
    $plotW = $W - $padL - 8; $plotH = $H - $padB - $padT;
    $groupW = $plotW / max(1, $n);
    $barW = min(16, ($groupW - 10) / 2);
    $y = fn ($v) => $padT + $plotH - ($v / $top * $plotH);
    $totals = ['handovers' => collect($months)->sum('handovers'), 'takeovers' => collect($months)->sum('takeovers')];
@endphp
<x-ui.card title="Handovers and takeovers per month" :description="'Completed documents, '.$months[0]['long'].' to '.end($months)['long'].'.'" :padding="false" :icon="$icon" {{ $attributes }}>
    <x-slot:actions>
        <ul class="flex gap-4 text-xs text-slate-600" aria-label="Legend">
            <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-series-1"></span>Handovers <span class="font-semibold text-ink-900 num">{{ $totals['handovers'] }}</span></li>
            <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-series-2"></span>Takeovers <span class="font-semibold text-ink-900 num">{{ $totals['takeovers'] }}</span></li>
        </ul>
    </x-slot:actions>

    <div class="relative px-3 pt-4 pb-2" x-data="{ hover: null, months: @js($months) }">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-auto w-full" role="img"
             aria-label="Monthly handovers and takeovers. {{ collect($months)->map(fn ($m) => $m['long'].': '.$m['handovers'].' handovers, '.$m['takeovers'].' takeovers')->implode('; ') }}">
            {{-- recessive grid + axis labels --}}
            @for ($i = 0; $i <= 4; $i++)
                @php $gy = $y($step * $i); @endphp
                <line x1="{{ $padL }}" x2="{{ $W - 8 }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="#e3e8f0" stroke-width="1" />
                <text x="{{ $padL - 6 }}" y="{{ $gy + 3.5 }}" text-anchor="end" font-size="10" fill="#6b7a97">{{ $step * $i }}</text>
            @endfor

            @foreach ($months as $i => $m)
                @php
                    $gx = $padL + $i * $groupW;
                    $cx = $gx + $groupW / 2;
                    $x1 = $cx - $barW - 1; // 2px surface gap between the pair
                    $x2 = $cx + 1;
                @endphp
                <rect x="{{ $gx }}" y="{{ $padT }}" width="{{ $groupW }}" height="{{ $plotH }}" fill="#14213d" :opacity="hover === {{ $i }} ? 0.04 : 0" />
                @foreach (['handovers' => ['#2a78d6', $x1], 'takeovers' => ['#eb6834', $x2]] as $series => [$color, $bx])
                    @if ($m[$series] > 0)
                        @php $by = $y($m[$series]); $bh = $padT + $plotH - $by; $r = min(4, $bh, $barW / 2); @endphp
                        {{-- 4px rounded data end, square at the baseline --}}
                        <path fill="{{ $color }}" d="M{{ $bx }},{{ $padT + $plotH }} V{{ $by + $r }} Q{{ $bx }},{{ $by }} {{ $bx + $r }},{{ $by }} H{{ $bx + $barW - $r }} Q{{ $bx + $barW }},{{ $by }} {{ $bx + $barW }},{{ $by + $r }} V{{ $padT + $plotH }} Z" />
                    @endif
                @endforeach
                <text x="{{ $cx }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="10.5" fill="#4a5876">{{ $m['label'] }}</text>
                {{-- hit target: the whole month column, bigger than the bars --}}
                <rect x="{{ $gx }}" y="0" width="{{ $groupW }}" height="{{ $H }}" fill="transparent"
                      @mouseenter="hover = {{ $i }}" @mouseleave="hover = null" />
            @endforeach
            <line x1="{{ $padL }}" x2="{{ $W - 8 }}" y1="{{ $padT + $plotH }}" y2="{{ $padT + $plotH }}" stroke="#97a3bb" stroke-width="1" />
        </svg>

        <div x-cloak x-show="hover !== null" class="pointer-events-none absolute top-2 rounded-md bg-ink-900 px-3 py-2 text-xs text-white shadow-lg"
             :style="`left: calc(${((hover ?? 0) + 0.5) / months.length * 100}% - 4rem)`">
            <p class="font-semibold" x-text="months[hover ?? 0]?.long"></p>
            <p class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-series-1"></span>Handovers <span class="ml-auto pl-3 font-semibold num" x-text="months[hover ?? 0]?.handovers"></span></p>
            <p class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-series-2"></span>Takeovers <span class="ml-auto pl-3 font-semibold num" x-text="months[hover ?? 0]?.takeovers"></span></p>
        </div>
    </div>
</x-ui.card>
