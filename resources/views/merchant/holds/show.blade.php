@extends('merchant.layout')
@section('title', 'Hold ' . $hold->reference)
@section('content')
@php
    $open = in_array($hold->status, ['held', 'part_released'], true);
    $details = $hold->bank_details ?? [];
    $received = $hold->amountReceived();
@endphp

<div class="mb-6">
    <a href="{{ route('merchant.holds') }}" class="text-sm text-blue-600 hover:underline">&larr; Holds</a>
    <div class="flex flex-wrap items-center gap-3 mt-2">
        <h1 class="text-2xl font-bold">{{ $hold->reference }}</h1>
        @include('merchant.holds._status', ['status' => $hold->status])
        @if ($hold->flow)<span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded">flow: {{ $hold->flow }}</span>@endif
    </div>
    <p class="text-3xl font-semibold mt-2">{{ $hold->currency }} {{ number_format((float) $hold->amount, 2) }}</p>
</div>

@if ($hold->hold_expires_at && $open && $hold->expiresWithin(14))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-lg mb-6 text-sm">
        This hold must be released by <strong>{{ $hold->hold_expires_at->toDateString() }}</strong>. If nothing releases it, it will be {{ ($hold->on_expiry ?? 'refund') === 'release' ? 'paid out to every participant' : 'refunded to the payer' }}.
    </div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    {{-- Money summary --}}
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-semibold mb-4">Money</h2>
        <dl class="text-sm space-y-2">
            @if ($hold->isBankTransfer())
                <div class="flex justify-between"><dt class="text-gray-500">Received</dt><dd>{{ number_format($received, 2) }} of {{ number_format((float) $hold->amount, 2) }}</dd></div>
            @endif
            <div class="flex justify-between"><dt class="text-gray-500">Released</dt><dd>{{ number_format((float) $hold->amount_released, 2) }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Refunded</dt><dd>{{ number_format((float) $hold->amount_refunded, 2) }}</dd></div>
            <div class="flex justify-between font-semibold border-t pt-2"><dt>Still held</dt><dd>{{ $hold->status === 'awaiting_payment' ? '—' : number_format($hold->remaining(), 2) }}</dd></div>
            <div class="flex justify-between pt-2"><dt class="text-gray-500">Held since</dt><dd>{{ $hold->held_at?->format('j M Y, H:i') ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Release by</dt><dd>{{ $hold->hold_expires_at?->format('j M Y') ?? '—' }}</dd></div>
        </dl>
    </div>

    {{-- Payer instructions --}}
    @if ($hold->isBankTransfer())
    <div class="bg-white rounded-lg shadow p-6 xl:col-span-2">
        <div class="flex items-start justify-between gap-4 mb-4">
            <div>
                <h2 class="font-semibold">Payer pays to</h2>
                <p class="text-xs text-gray-500">An account opened for this payment alone. Anything paid into it belongs to this hold.</p>
            </div>
            @if ($hold->status === 'awaiting_payment')
                <span id="live" class="text-xs text-amber-700 flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span> Waiting for payment</span>
            @else
                <span class="text-xs text-green-700 flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-green-500"></span> Payment received</span>
            @endif
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            @if (!empty($details['iban']))
                <div class="col-span-2"><p class="text-gray-500 text-xs">IBAN</p><p class="font-mono font-semibold">{{ trim(chunk_split($details['iban'], 4, ' ')) }}</p></div>
                <div><p class="text-gray-500 text-xs">BIC</p><p class="font-mono font-semibold">{{ $details['bic'] ?? '—' }}</p></div>
            @else
                <div><p class="text-gray-500 text-xs">Sort code</p><p class="font-mono font-semibold">{{ isset($details['sort_code']) ? implode('-', str_split($details['sort_code'], 2)) : '—' }}</p></div>
                <div><p class="text-gray-500 text-xs">Account number</p><p class="font-mono font-semibold">{{ $details['account_number'] ?? '—' }}</p></div>
            @endif
            <div><p class="text-gray-500 text-xs">Reference</p><p class="font-mono font-semibold">{{ $hold->reference }}</p></div>
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-5 pt-4 border-t">
            <input id="payer-link" readonly value="{{ $payerLink }}" class="flex-1 min-w-0 text-xs font-mono bg-gray-50 border rounded px-2 py-1.5 text-gray-600">
            <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('payer-link').value); this.textContent='Copied'" class="text-sm bg-gray-100 hover:bg-gray-200 px-3 py-1.5 rounded">Copy payer link</button>
            <a href="{{ $payerLink }}" target="_blank" class="text-sm text-blue-600 hover:underline">Open payer page &nearr;</a>
        </div>
        @if ($canSimulate)
            <form method="POST" action="{{ route('merchant.holds.simulate', $hold->reference) }}" class="mt-4 bg-indigo-50 border border-indigo-100 rounded-lg p-3 flex flex-wrap items-center justify-between gap-3">
                @csrf
                <p class="text-xs text-indigo-800"><strong>Test mode.</strong> Send the payer's transfer from Modulr's test account to see the payment arrive.</p>
                <button class="text-sm bg-indigo-600 text-white px-3 py-1.5 rounded hover:bg-indigo-700">Simulate payer's transfer</button>
            </form>
        @endif
    </div>
    @endif
</div>

{{-- Actions --}}
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <h2 class="font-semibold mb-1">Actions</h2>
    @if ($hold->status === 'awaiting_payment')
        <p class="text-sm text-gray-500">Actions become available once the payment has arrived.</p>
    @elseif ($hold->status === 'disputed')
        <p class="text-sm text-gray-500 mb-4">This hold is frozen: no rule will release it until the dispute is resolved.</p>
        <form method="POST" action="{{ route('merchant.holds.resolve', $hold->reference) }}" class="flex flex-wrap gap-2">
            @csrf
            <button name="outcome" value="resume" class="text-sm bg-gray-100 hover:bg-gray-200 px-3 py-2 rounded">Resume (rules apply again)</button>
            <button name="outcome" value="release" class="text-sm bg-green-600 text-white hover:bg-green-700 px-3 py-2 rounded" onclick="return confirm('Release every participant\'s remaining share?')">Release everything</button>
            <button name="outcome" value="refund" class="text-sm bg-red-600 text-white hover:bg-red-700 px-3 py-2 rounded" onclick="return confirm('Refund everything still held to the payer?')">Refund everything</button>
        </form>
    @elseif ($open)
        <p class="text-sm text-gray-500 mb-4">Report what has happened. Your release rules decide what, if anything, it releases.</p>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <form method="POST" action="{{ route('merchant.holds.milestone', $hold->reference) }}" class="space-y-2">
                @csrf
                <label class="block text-sm font-medium text-gray-700">Report a milestone</label>
                <div class="flex gap-2">
                    <input name="milestone" list="milestones" required placeholder="e.g. delivered" class="flex-1 border rounded px-3 py-2 text-sm">
                    <datalist id="milestones">@foreach ($milestones as $m)<option value="{{ $m }}">@endforeach</datalist>
                    <input name="confirmed_by" placeholder="confirmed by (optional)" class="w-44 border rounded px-3 py-2 text-sm">
                    <button class="text-sm bg-blue-600 text-white hover:bg-blue-700 px-4 py-2 rounded">Report</button>
                </div>
                @if ($milestones->isNotEmpty())
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach ($milestones as $m)
                            <button name="milestone" value="{{ $m }}" formnovalidate class="text-xs bg-blue-50 text-blue-700 hover:bg-blue-100 px-2.5 py-1 rounded-full">{{ $m }}</button>
                        @endforeach
                    </div>
                @endif
            </form>
            <div class="space-y-3">
                @if ($hasApprovalRule)
                    <form method="POST" action="{{ route('merchant.holds.approve', $hold->reference) }}">
                        @csrf
                        <button class="text-sm bg-green-600 text-white hover:bg-green-700 px-4 py-2 rounded">Approve release</button>
                    </form>
                @endif
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-700 font-medium">Raise a dispute</summary>
                    <form method="POST" action="{{ route('merchant.holds.dispute', $hold->reference) }}" class="flex gap-2 mt-2">
                        @csrf
                        <input name="reason" required placeholder="What went wrong?" class="flex-1 border rounded px-3 py-2">
                        <button class="bg-red-50 text-red-700 hover:bg-red-100 px-3 py-2 rounded">Freeze hold</button>
                    </form>
                </details>
                @if ($hold->isBankTransfer())
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-700 font-medium">Refund the payer</summary>
                    <form method="POST" action="{{ route('merchant.holds.refund', $hold->reference) }}" class="flex gap-2 mt-2">
                        @csrf
                        <input name="amount" type="number" step="0.01" min="0.01" max="{{ $hold->remaining() }}" placeholder="all {{ number_format($hold->remaining(), 2) }}" class="w-36 border rounded px-3 py-2">
                        <input name="reason" placeholder="reason" class="flex-1 border rounded px-3 py-2">
                        <button class="bg-gray-100 hover:bg-gray-200 px-3 py-2 rounded" onclick="return confirm('Send this refund to the payer?')">Refund</button>
                    </form>
                </details>
                @endif
            </div>
        </div>
    @else
        <p class="text-sm text-gray-500">This hold is closed: nothing is left to release.</p>
    @endif

    @if ($failedMovements > 0)
        <form method="POST" action="{{ route('merchant.holds.retry', $hold->reference) }}" class="mt-4 bg-red-50 border border-red-100 rounded-lg p-3 flex items-center justify-between">
            @csrf
            <p class="text-sm text-red-800">{{ $failedMovements }} payout(s) failed and will be retried automatically every hour.</p>
            <button class="text-sm bg-red-600 text-white hover:bg-red-700 px-3 py-1.5 rounded">Retry now</button>
        </form>
    @endif
</div>

{{-- Shares --}}
@if ($hold->shares->isNotEmpty())
<div class="bg-white rounded-lg shadow overflow-hidden mb-6">
    <h2 class="font-semibold px-6 py-4 border-b">Who gets what</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-600">
                <tr>
                    <th class="px-6 py-3">Role</th>
                    <th class="px-6 py-3">Paid to</th>
                    <th class="px-6 py-3 text-right">Share</th>
                    <th class="px-6 py-3 text-right">Released</th>
                    <th class="px-6 py-3 text-right">Paid out</th>
                    <th class="px-6 py-3 text-right">Refunded</th>
                    <th class="px-6 py-3 text-right">Held</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach ($hold->shares as $share)
                    @php $acct = $share->connectedAccount; @endphp
                    <tr>
                        <td class="px-6 py-3 font-medium">{{ $share->destination }}</td>
                        <td class="px-6 py-3 text-gray-600">
                            @if ($share->isPlatform())
                                Your fee
                            @elseif ($acct)
                                {{ $acct->label ?: $acct->payee_name ?: $acct->account_id }}
                                @if ($acct->isBankPayee())
                                    <span class="block text-xs text-gray-400 font-mono">{{ $acct->iban ? \App\Support\BankDetails::mask($acct->iban) : implode('-', str_split((string) $acct->sort_code, 2)) . ' ' . \App\Support\BankDetails::mask($acct->bank_account_number) }}</span>
                                @endif
                            @else
                                {{ $share->account_id }}
                            @endif
                        </td>
                        <td class="px-6 py-3 text-right">{{ number_format((float) $share->amount, 2) }}</td>
                        <td class="px-6 py-3 text-right">{{ number_format((float) $share->amount_released, 2) }}</td>
                        <td class="px-6 py-3 text-right {{ (float) $share->amount_paid_out > 0 ? 'text-green-700 font-medium' : '' }}">{{ number_format((float) $share->amount_paid_out, 2) }}</td>
                        <td class="px-6 py-3 text-right">{{ number_format((float) $share->amount_refunded, 2) }}</td>
                        <td class="px-6 py-3 text-right font-semibold">{{ number_format($share->remaining(), 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- Movements --}}
@if ($hold->transfers->isNotEmpty())
<div class="bg-white rounded-lg shadow overflow-hidden mb-6">
    <h2 class="font-semibold px-6 py-4 border-b">Money movements</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-600">
                <tr><th class="px-6 py-3">Type</th><th class="px-6 py-3">To</th><th class="px-6 py-3 text-right">Amount</th><th class="px-6 py-3">Status</th><th class="px-6 py-3">Bank reference</th><th class="px-6 py-3">When</th></tr>
            </thead>
            <tbody class="divide-y">
                @foreach ($hold->transfers as $t)
                    <tr>
                        <td class="px-6 py-3">{{ ['payout' => 'Payout', 'refund' => 'Refund to payer', 'transfer' => 'Share placed', 'reversal' => 'Pulled back'][$t->kind] ?? $t->kind }}</td>
                        <td class="px-6 py-3">{{ $t->destination }}</td>
                        <td class="px-6 py-3 text-right">{{ $t->currency }} {{ number_format((float) $t->amount, 2) }}</td>
                        <td class="px-6 py-3">
                            <span class="text-xs px-2 py-0.5 rounded-full {{ ['paid' => 'bg-green-100 text-green-800', 'pending' => 'bg-amber-100 text-amber-800', 'failed' => 'bg-red-100 text-red-800'][$t->status] ?? 'bg-gray-100' }}">{{ $t->status === 'paid' ? 'sent' : $t->status }}</span>
                            @if ($t->error)<span class="block text-xs text-red-600 mt-1">{{ $t->error }}</span>@endif
                        </td>
                        <td class="px-6 py-3 font-mono text-xs text-gray-500">{{ $t->provider_id ?? '—' }}</td>
                        <td class="px-6 py-3 text-gray-500">{{ $t->updated_at?->format('j M, H:i:s') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- Timeline --}}
<div class="bg-white rounded-lg shadow p-6">
    <h2 class="font-semibold mb-4">Why this money moved</h2>
    <ol class="relative border-l border-gray-200 ml-2 space-y-5">
        @forelse ($hold->events->sortByDesc('id') as $event)
            @php
                $dot = match (true) {
                    in_array($event->event_type, ['released', 'held']) => 'bg-green-500',
                    in_array($event->event_type, ['dispute_raised', 'release_failed', 'payout_failed', 'refund_incomplete', 'payment_rejected']) => 'bg-red-500',
                    $event->event_type === 'release_blocked' => 'bg-amber-500',
                    default => 'bg-gray-400',
                };
            @endphp
            <li class="ml-5">
                <span class="absolute -left-1.5 mt-1.5 w-3 h-3 rounded-full {{ $dot }}"></span>
                <p class="text-sm">
                    <span class="font-medium">{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</span>
                    @if ($event->amount !== null)<span class="text-gray-600">· {{ $hold->currency }} {{ number_format((float) $event->amount, 2) }}</span>@endif
                    <span class="text-gray-400 text-xs">· {{ $event->actor }}</span>
                </p>
                @if ($event->note)<p class="text-sm text-gray-600">{{ $event->note }}</p>@endif
                @if (!empty($event->detail['shares']))
                    <p class="text-xs text-gray-500">@foreach ($event->detail['shares'] as $s){{ $s['to'] }} {{ number_format($s['amount'], 2) }}@if (!$loop->last) · @endif @endforeach</p>
                @endif
                <p class="text-xs text-gray-400">{{ $event->created_at?->format('j M Y, H:i:s') }}</p>
            </li>
        @empty
            <li class="ml-5 text-sm text-gray-500">Nothing has happened yet.</li>
        @endforelse
    </ol>
</div>
@endsection

@push('scripts')
@if ($hold->status === 'awaiting_payment')
<script>
    // Reload when the payment arrives, so the demo shows it land.
    (function poll(last) {
        setTimeout(async () => {
            try {
                const r = await fetch(@json(route('merchant.holds.status', $hold->reference)), { headers: { Accept: 'application/json' } });
                const s = await r.json();
                if (s.status !== 'awaiting_payment' || s.events !== last) return window.location.reload();
                poll(s.events);
            } catch (e) { poll(last); }
        }, 3000);
    })({{ $hold->events->count() }});
</script>
@endif
@endpush
