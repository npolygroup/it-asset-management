{{-- Full-page handover form (fallback for the modal on the Handover list). --}}
@php
    $editing = $handover->exists;
    $selectedEmployee = $handover->employee;
    $config = [
        'availableUrl' => route('handovers.available-devices'),
        'stockUrl' => route('handovers.stock-levels'),
        'storeUrl' => route('handovers.store'),
        'lookupScope' => 'handover-page',
        'employee' => $selectedEmployee ? app(\App\Services\Employee\EmployeeService::class)->present($selectedEmployee) : null,
        'lines' => $initialLines,
        'date' => $handover->handover_date?->toDateString(),
        'remarks' => $handover->remarks ?? '',
        'updateUrl' => $editing ? route('handovers.update', $handover) : null,
        'reference' => $editing ? $handover->reference_no : null,
    ];
@endphp
<x-layouts.app :title="$editing ? 'Edit '.$handover->reference_no : 'New handover'"
               :breadcrumbs="['Handover' => route('handovers.index'), ($editing ? $handover->reference_no : 'New handover') => null]">
    <x-ui.page-header :title="$editing ? 'Edit draft '.$handover->reference_no : 'New handover'"
                      description="Hand IT equipment to an employee. Devices become Assigned only when you complete the handover." />

    @include('transactions.handovers._form', [
        'inModal' => false,
        'lookupScope' => 'handover-page',
        'cancelUrl' => $editing ? route('handovers.show', $handover) : route('handovers.index'),
    ])
</x-layouts.app>
