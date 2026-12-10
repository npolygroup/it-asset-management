@php
    // Full class names so Tailwind can see them.
    $signal = [
        'available' => 'bg-signal-available', 'assigned' => 'bg-signal-assigned', 'under_maintenance' => 'bg-signal-maintenance',
        'damaged' => 'bg-signal-damaged', 'lost' => 'bg-signal-lost', 'retired' => 'bg-signal-retired', 'disposed' => 'bg-signal-disposed',
    ];
    $firstName = Str::before($user->name, ' ') ?: $user->name;
    $canListDevices = Route::has('devices.index') && $user->can('device.view');
    $filtered = ! $filters->isEmpty();
    $deviceLink = fn ($status) => $canListDevices ? route('devices.index', array_filter(['status' => $status, 'unit' => $filters->unitId])) : null;

    $count = fn (string $status) => (int) ($fleet->first(fn ($f) => $f['status']->value === $status)['count'] ?? 0);
    $assigned = $count('assigned');
    $available = $count('available');
    $inRepair = $count('under_maintenance');
    $damagedLost = $count('damaged') + $count('lost');
    $outOfService = $count('retired') + $count('disposed');
    $inService = $fleetTotal - $outOfService;
    $utilization = $inService > 0 ? round($assigned / $inService * 100, 1) : 0;

    $rows = collect($breakdown['rows']);
    $placeLabel = $breakdown['label'];
    $todayRows = $rows->filter(fn ($r) => $r['handovers'] + $r['takeovers'] > 0)->values();
    $attentionRows = $rows->filter(fn ($r) => $r['attention'] > 0)->sortByDesc('attention')->values();
    $attentionTotal = max(1, $rows->sum('attention'));

    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $handoverUrl = Route::has('handovers.index') && $user->can('handover.view') ? route('handovers.index') : null;
    $takeoverUrl = Route::has('takeovers.index') && $user->can('takeover.view') ? route('takeovers.index') : null;
    $employeeUrl = $user->can('employee.view') ? route('employees.index') : null;
    $warrantyUrl = $canListDevices ? route('devices.index', ['warranty' => 'expiring']) : null;
@endphp
<x-layouts.app title="Dashboard">
    {{-- Hero: greeting + shortcuts --}}
    <section class="dash-hero relative mb-5 overflow-hidden rounded-2xl px-6 py-6 text-white sm:px-8">
        <div class="pointer-events-none absolute inset-0 opacity-[0.08]"
             style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 18px 18px;"></div>
        <div class="pointer-events-none absolute -top-16 -right-10 size-64 rounded-full bg-sky-400/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-accent-500/20 blur-3xl"></div>

        <div class="relative flex flex-wrap items-end justify-between gap-5">
            <div>
                <p class="flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-sky-200 uppercase">
                    <x-icon name="calendar" class="size-3.5" />{{ now()->format('l, j F Y') }}
                </p>
                <h1 class="mt-2 text-[1.9rem] leading-tight font-semibold tracking-[-0.015em] !text-white">{{ $greeting }}, {{ $firstName }}</h1>
                <p class="mt-1.5 text-sm text-brand-200">Figures cover {{ $scopeLabel }}{{ $filtered ? ', filtered' : '' }}.</p>
            </div>
            <div class="flex flex-col items-start gap-4 lg:items-end">
                <p class="text-xl font-bold tracking-[0.12em] text-white uppercase sm:text-2xl lg:text-right"
                   style="text-shadow: 0 2px 12px rgba(0,0,0,.25)">IT Asset Management System</p>
            @if ($actions)
                <div class="flex flex-wrap gap-2 lg:justify-end">
                    @foreach ($actions as $i => [$label, $url, $icon, $click])
                        <a href="{{ $url }}" @if ($click) @click.prevent="{{ $click }}" @endif
                           @class([
                               'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-4 focus-visible:ring-white/30',
                               'bg-white text-brand-800 shadow-lg shadow-black/20 hover:bg-brand-50' => $i === 0,
                               'border border-white/20 bg-white/10 text-white backdrop-blur hover:bg-white/20' => $i !== 0,
                           ])>
                            <x-icon :name="$icon" class="size-4" />{{ $label }}
                        </a>
                    @endforeach
                </div>
            @endif
            </div>
        </div>
    </section>

    {{-- Filters --}}
    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 lg:flex-nowrap rounded-2xl border border-slate-200/70 bg-white px-5 py-4 shadow-[0_1px_2px_rgba(20,33,61,0.04)]" aria-label="Dashboard filters">
        <span class="mr-1 hidden size-9 items-center justify-center self-end rounded-lg bg-brand-50 text-brand-600 sm:flex"><x-icon name="filter" class="size-4" /></span>
        @if ($options['organizations']->count() > 1)
            <x-ui.select name="organization_id" label="Organization" :options="$options['organizations']" :selected="$filters->organizationId" placeholder="All" class="min-w-36 flex-1 lg:min-w-0" />
        @endif
        <x-ui.select name="unit_id" label="Unit" :options="$options['units']" :selected="$filters->unitId" placeholder="All units" class="min-w-36 flex-1 lg:min-w-0" />
        <x-ui.select name="department_id" label="Department" :options="$options['departments']" :selected="$filters->departmentId" placeholder="All departments" class="min-w-36 flex-1 lg:min-w-0" />
        <div class="min-w-36 flex-1 lg:min-w-0">
            <label for="d_from" class="form-label">Activity from</label>
            <input id="d_from" type="month" name="from" value="{{ $filters->from ? substr($filters->from, 0, 7) : '' }}" class="form-control w-full">
        </div>
        <div class="min-w-36 flex-1 lg:min-w-0">
            <label for="d_to" class="form-label">to</label>
            <input id="d_to" type="month" name="to" value="{{ $filters->to ? substr($filters->to, 0, 7) : '' }}" class="form-control w-full">
        </div>
        <div class="flex shrink-0 gap-2">
            <x-ui.button type="submit" icon="filter">Apply</x-ui.button>
            @if ($filtered)<x-ui.button variant="ghost" :href="route('dashboard')">Reset</x-ui.button>@endif
        </div>
    </form>

    {{-- Summary cards --}}
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        {{-- 1. Asset status --}}
        <x-dash.card :title="'Asset status ('.$placeLabel.' wise)'" icon="cpu" tone="brand">
            <div class="grid grid-cols-2 gap-3">
                <x-dash.tile label="Assigned" :value="number_format($assigned)" icon="check-circle" tone="brand" :href="$deviceLink('assigned')" />
                <x-dash.tile label="Available" :value="number_format($available)" icon="box" tone="emerald" :href="$deviceLink('available')" />
            </div>
            <x-dash.table :heads="[$placeLabel, 'Assigned', 'Available', 'Total']">
                @forelse ($rows->where('total', '>', 0) as $r)
                    <tr class="transition-colors hover:bg-slate-50/80">
                        <td class="max-w-[8rem] truncate px-3 py-2.5 font-semibold text-ink-900" title="{{ $r['label'] }}">{{ $r['label'] }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-brand-700 num">{{ number_format($r['assigned']) }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-emerald-600 num">{{ number_format($r['available']) }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-slate-700 num">{{ number_format($r['total']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-6 text-center text-xs text-slate-400">No devices registered yet.</td></tr>
                @endforelse
            </x-dash.table>
            <x-slot:footer>
                <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Total assets</span>
                <span class="text-xl font-bold text-brand-700 num">{{ number_format($fleetTotal) }}</span>
            </x-slot:footer>
        </x-dash.card>

        {{-- 2. Today's activity --}}
        <x-dash.card :title="'Today’s live ('.$placeLabel.' wise)'" icon="bolt" tone="violet" live>
            <div class="grid grid-cols-2 gap-3">
                <x-dash.tile label="Handovers" :value="number_format($kpis['handovers_today'])" icon="arrow-up" tone="indigo" :href="$handoverUrl" />
                <x-dash.tile label="Takeovers" :value="number_format($kpis['takeovers_today'])" icon="arrow-down" tone="orange" :href="$takeoverUrl" />
            </div>
            <x-dash.table :heads="[$placeLabel, 'Handover', 'Takeover']">
                @forelse ($todayRows as $r)
                    <tr class="transition-colors hover:bg-slate-50/80">
                        <td class="max-w-[8rem] truncate px-3 py-2.5 font-semibold text-ink-900" title="{{ $r['label'] }}">{{ $r['label'] }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-indigo-600 num">{{ number_format($r['handovers']) }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-orange-600 num">{{ number_format($r['takeovers']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-3 py-6 text-center text-xs text-slate-400">No handovers or takeovers yet today.</td></tr>
                @endforelse
            </x-dash.table>
            <x-slot:footer>
                <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Date</span>
                <span class="text-xl font-bold text-violet-700">{{ now()->format('j M Y') }}</span>
            </x-slot:footer>
        </x-dash.card>

        {{-- 3. Needs attention --}}
        <x-dash.card title="Needs attention" icon="alert" tone="amber-light">
            <div class="grid grid-cols-2 gap-3">
                <x-dash.tile label="In repair" :value="number_format($inRepair)" icon="wrench" tone="amber" :href="$deviceLink('under_maintenance')" />
                <x-dash.tile label="Damaged / Lost" :value="number_format($damagedLost)" icon="alert" tone="red" :href="$deviceLink('damaged')" />
            </div>
            <x-dash.table :heads="[$placeLabel, 'Devices', 'Share']">
                @forelse ($attentionRows as $r)
                    <tr class="transition-colors hover:bg-slate-50/80">
                        <td class="max-w-[8rem] truncate px-3 py-2.5 font-semibold text-ink-900" title="{{ $r['label'] }}">{{ $r['label'] }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-amber-600 num">{{ number_format($r['attention']) }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-red-600 num">{{ round($r['attention'] / $attentionTotal * 100) }}%</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-3 py-6 text-center text-xs text-emerald-600">
                        <x-icon name="check-circle" class="mx-auto mb-1 size-5" />Every device is in working order.
                    </td></tr>
                @endforelse
            </x-dash.table>
            <x-slot:footer>
                <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Warranty ending ≤ 60 days</span>
                @if ($warrantyUrl)
                    <a href="{{ $warrantyUrl }}" class="text-xl font-bold text-amber-600 num hover:underline">{{ number_format($kpis['warranty']) }}</a>
                @else
                    <span class="text-xl font-bold text-amber-600 num">{{ number_format($kpis['warranty']) }}</span>
                @endif
            </x-slot:footer>
        </x-dash.card>

        {{-- 4. Utilization --}}
        <x-dash.card title="Asset utilization" icon="trending-up" tone="emerald">
            <p class="rounded-xl border border-brand-200/80 bg-brand-50/70 py-2 text-center text-sm font-medium text-brand-700">
                Overall ({{ $filtered ? 'filtered' : $scopeLabel }})
            </p>
            <div class="py-5 text-center">
                <p class="text-5xl leading-none font-extrabold tracking-tight num {{ $utilization >= 70 ? 'text-emerald-600' : ($utilization >= 40 ? 'text-amber-500' : 'text-accent-500') }}">
                    {{ rtrim(rtrim(number_format($utilization, 1), '0'), '.') }}%
                </p>
                <p class="mt-2 text-xs font-bold tracking-[0.2em] text-slate-500 uppercase">In use</p>
            </div>
            <div class="flex justify-between text-sm font-medium text-slate-600">
                <span><span class="font-bold text-ink-900 num">{{ number_format($assigned) }}</span> assigned</span>
                <span><span class="font-bold text-ink-900 num">{{ number_format($inService) }}</span> in service</span>
            </div>
            <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100">
                <div class="dash-progress h-full rounded-full bg-linear-to-r from-brand-600 via-sky-500 to-emerald-500" style="--w: {{ $utilization }}%"></div>
            </div>
            <p class="mt-2 mb-4 text-xs text-slate-400">Retired and disposed devices ({{ number_format($outOfService) }}) are excluded.</p>
            <x-slot:footer>
                <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Active employees</span>
                @if ($employeeUrl)
                    <a href="{{ $employeeUrl }}" class="text-xl font-bold text-emerald-600 num hover:underline">{{ number_format($kpis['employees']) }}</a>
                @else
                    <span class="text-xl font-bold text-emerald-600 num">{{ number_format($kpis['employees']) }}</span>
                @endif
            </x-slot:footer>
        </x-dash.card>
    </div>

    {{-- Fleet status strip --}}
    <section class="relative mt-6 overflow-hidden rounded-2xl bg-ink-900 px-6 py-6 text-white shadow-[0_20px_40px_-24px_rgba(13,22,41,0.7)] sm:px-8" aria-labelledby="fleet-title">
        <div class="pointer-events-none absolute inset-y-0 right-0 w-1/2 opacity-[0.06]"
             style="background-image: repeating-linear-gradient(90deg, #fff 0 1px, transparent 1px 14px);"></div>

        <div class="relative grid gap-6 lg:grid-cols-[13rem_1fr] lg:items-center">
            <div class="flex items-center gap-4">
                <span class="flex size-12 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15"><x-icon name="monitor" class="size-6 text-sky-300" /></span>
                <div>
                    <h2 id="fleet-title" class="text-xs font-semibold tracking-[0.14em] !text-ink-200 uppercase">Fleet status</h2>
                    <p class="mt-1 text-4xl leading-none font-semibold tracking-tight num">{{ number_format($fleetTotal) }}</p>
                </div>
            </div>

            <div>
                <div class="flex h-4 w-full gap-[2px] overflow-hidden rounded-full" role="img"
                     aria-label="Device status breakdown: {{ $fleet->map(fn ($f) => $f['status']->label().' '.$f['count'])->implode(', ') }}">
                    @if ($fleetTotal === 0)
                        <div class="h-full w-full rounded-full bg-white/[0.07]"
                             style="background-image: repeating-linear-gradient(135deg, rgba(255,255,255,.08) 0 6px, transparent 6px 12px);"></div>
                    @else
                        @foreach ($fleet->where('count', '>', 0) as $f)
                            <div class="h-full {{ $signal[$f['status']->value] }}" style="flex-grow: {{ $f['count'] }}" title="{{ $f['status']->label() }}: {{ $f['count'] }}"></div>
                        @endforeach
                    @endif
                </div>

                <ul class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2.5 sm:grid-cols-4 xl:grid-cols-7">
                    @foreach ($fleet as $f)
                        @php $pct = $fleetTotal ? round($f['count'] / $fleetTotal * 100) : 0; @endphp
                        <li>
                            @if ($canListDevices)<a href="{{ $deviceLink($f['status']->value) }}" class="group block">@endif
                            <span class="flex items-center gap-2 text-xs text-ink-200 group-hover:text-white">
                                <span class="size-2.5 rounded-full {{ $signal[$f['status']->value] }}"></span>{{ $f['status']->label() }}
                            </span>
                            <span class="mt-0.5 block text-lg font-semibold num">{{ number_format($f['count']) }}
                                <span class="text-xs font-normal text-ink-300">{{ $pct }}%</span>
                            </span>
                            @if ($canListDevices)</a>@endif
                        </li>
                    @endforeach
                </ul>

                @if ($fleetTotal === 0)
                    <p class="mt-4 text-sm text-ink-200">No devices registered yet. Once devices are added, this bar shows how many are available, assigned or in repair.</p>
                @endif
            </div>
        </div>
        
    </section>

    {{-- Secondary figures --}}
    <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-dash.stat label="Organizations" :value="number_format($kpis['organizations'])" icon="building" tone="brand" />
        <x-dash.stat label="Units" :value="number_format($kpis['units'])" icon="factory" tone="sky" />
        <x-dash.stat label="Active employees" :value="number_format($kpis['employees'])" icon="users" tone="violet" :href="$employeeUrl" />
        <x-dash.stat label="Out of service" :value="number_format($outOfService)" icon="power" tone="rose" hint="Retired or disposed" />
    </div>

    <x-chart.monthly :months="$monthly" icon="activity" class="dash-card mt-6 !rounded-2xl" />

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-chart.bars :rows="$byCategory" title="Assets by category" icon="layers" class="dash-card !rounded-2xl" />
        <x-chart.bars :rows="$byPlacement['rows']" :title="$byPlacement['title']" icon="building" class="dash-card !rounded-2xl" />
        <x-chart.bars :rows="$byCondition" title="Device condition" icon="shield" class="dash-card !rounded-2xl" description="Physical condition recorded at registration, takeover or repair." />
    </div>

    {{-- Recent activity --}}
    <x-ui.card title="Recent activity" icon="clock" :padding="false" class="dash-card mt-6 !rounded-2xl">
        <x-slot:actions>
            @can('activity-log.view')
                <a href="{{ route('admin.activity-logs.index') }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-brand-700 hover:underline">View all <x-icon name="chevron-right" class="size-3.5" /></a>
            @endcan
        </x-slot:actions>
        @if ($activity->isEmpty())
            <x-ui.empty-state icon="clock" title="Nothing recorded yet" description="Changes to users, employees and devices will be listed here." />
        @else
            <ol class="grid gap-x-10 px-5 py-4 md:grid-cols-2">
                @foreach ($activity as $log)
                    <li class="flex gap-3 border-b border-slate-100 py-2.5 last:border-0 md:[&:nth-last-child(2)]:border-0">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-[11px] font-bold text-brand-700">
                            {{ Str::upper(Str::substr($log->causer?->name ?? 'S', 0, 1)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm text-slate-800" title="{{ $log->description }}">{{ $log->description }}</p>
                            <p class="text-xs text-slate-500">{{ $log->causer?->name ?? 'System' }} · {{ $log->created_at->diffForHumans() }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-ui.card>
</x-layouts.app>
