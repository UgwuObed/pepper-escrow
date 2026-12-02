@extends('merchant.layout')
@section('title', 'Holds')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold">Holds</h1>
        <p class="text-sm text-gray-500">Payments with rules you've set, held by your provider until your conditions are met.</p>
    </div>
    <a href="{{ route('merchant.holds.create') }}" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium">+ New hold</a>
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
    @foreach ([
        'awaiting_payment' => 'Awaiting payment',
        'held' => 'Held',
        'part_released' => 'Part released',
        'released' => 'Released',
        'disputed' => 'Disputed',
    ] as $status => $label)
        <a href="{{ route('merchant.holds', ['status' => $status]) }}" class="bg-white rounded-lg shadow p-4 hover:ring-2 hover:ring-blue-200 {{ request('status') === $status ? 'ring-2 ring-blue-500' : '' }}">
            <p class="text-xs uppercase tracking-wide text-gray-500">{{ $label }}</p>
            <p class="text-2xl font-bold mt-1">{{ $counts[$status] ?? 0 }}</p>
        </a>
    @endforeach
</div>

@if ($heldByCurrency->isNotEmpty())
    <div class="bg-white rounded-lg shadow p-4 mb-6 flex flex-wrap gap-6">
        <p class="text-sm text-gray-500">Currently held:</p>
        @foreach ($heldByCurrency as $currency => $amount)
            <p class="text-sm font-semibold">{{ $currency }} {{ number_format($amount, 2) }}</p>
        @endforeach
    </div>
@endif

<div class="bg-white rounded-lg shadow overflow-hidden">
    @if (request('status'))
        <div class="px-6 py-3 border-b text-sm text-gray-600 flex justify-between">
            <span>Showing: {{ str_replace('_', ' ', request('status')) }}</span>
            <a href="{{ route('merchant.holds') }}" class="text-blue-600 hover:underline">Show all</a>
        </div>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-600">
                <tr>
                    <th class="px-6 py-3">Reference</th>
                    <th class="px-6 py-3">Amount</th>
                    <th class="px-6 py-3">Paid by</th>
                    <th class="px-6 py-3">Status</th>
                    <th class="px-6 py-3">Participants</th>
                    <th class="px-6 py-3">Still held</th>
                    <th class="px-6 py-3">Release by</th>
                    <th class="px-6 py-3">Opened</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($holds as $hold)
                    <tr class="hover:bg-gray-50 cursor-pointer" onclick="window.location='{{ route('merchant.holds.show', $hold->reference) }}'">
                        <td class="px-6 py-3 font-medium text-blue-700">{{ $hold->reference }}</td>
                        <td class="px-6 py-3">{{ $hold->currency }} {{ number_format((float) $hold->amount, 2) }}</td>
                        <td class="px-6 py-3 text-gray-600">{{ $hold->isBankTransfer() ? 'Bank transfer' : ($hold->funding === 'split' ? 'Card' : 'Card (single account)') }}</td>
                        <td class="px-6 py-3">@include('merchant.holds._status', ['status' => $hold->status])</td>
                        <td class="px-6 py-3">{{ $hold->shares->count() ?: 1 }}</td>
                        <td class="px-6 py-3">{{ number_format($hold->remaining(), 2) }}</td>
                        <td class="px-6 py-3 text-gray-600">{{ $hold->hold_expires_at?->toDateString() ?? '—' }}</td>
                        <td class="px-6 py-3 text-gray-600">{{ $hold->created_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                            No holds yet. <a href="{{ route('merchant.holds.create') }}" class="text-blue-600 hover:underline">Open your first one</a>.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $holds->links() }}</div>
@endsection
