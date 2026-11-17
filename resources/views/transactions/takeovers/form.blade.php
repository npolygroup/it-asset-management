{{-- Full-page takeover form (fallback for the modal on the Takeover list). --}}
@php
    $config = [
        'holdingsUrl' => route('takeovers.holdings', ['employee' => '__ID__']),
        'storeUrl' => route('takeovers.store'),
        'lookupScope' => 'takeover-page',
        'employee' => $employee ? app(\App\Services\Employee\EmployeeService::class)->present($employee) : null,
    ];
@endphp
<x-layouts.app title="New takeover" :breadcrumbs="['Takeover' => route('takeovers.index'), 'New takeover' => null]">
    <x-ui.page-header title="New takeover" description="Record equipment returned by an employee, for example on resignation or transfer." />

    @include('transactions.takeovers._form', ['inModal' => false, 'lookupScope' => 'takeover-page', 'cancelUrl' => route('takeovers.index')])
</x-layouts.app>
