{{-- Centralized Hosting & Billing Widget (HostLedger) --}}
@php
    $hlUrl = rtrim((string) config('services.hostledger.url'), '/');
    $hlKey = trim((string) config('services.hostledger.key'));
    $hlSim = trim((string) config('services.hostledger.simulate_date', ''));
@endphp
@if ($hlUrl !== '' && $hlKey !== '')
    <script
        src="{{ $hlUrl }}/js/billing-widget.js"
        data-key="{{ $hlKey }}"
        @if ($hlSim !== '') data-simulate-date="{{ $hlSim }}" @endif
    ></script>
@endif
