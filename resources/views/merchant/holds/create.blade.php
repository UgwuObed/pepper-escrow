@extends('merchant.layout')
@section('title', 'New hold')
@section('content')
<div class="mb-6">
    <a href="{{ route('merchant.holds') }}" class="text-sm text-blue-600 hover:underline">&larr; Holds</a>
    <h1 class="text-2xl font-bold mt-2">New hold</h1>
    <p class="text-sm text-gray-500">The payer gets bank details for this payment alone. The money waits there until your release rules pay each participant.</p>
</div>

@if (!$modulrReady)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-lg mb-6 text-sm">
        Bank transfers are not switched on yet: Modulr's API keys are missing on this server.
    </div>
@elseif (empty($currencies))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-lg mb-6 text-sm">
        No currency is enabled yet: Modulr's product codes are missing on this server.
    </div>
@endif

@if ($participants->isEmpty())
    <div class="bg-white rounded-lg shadow p-8 text-center">
        <p class="text-gray-600 mb-4">Add the people who will be paid from your holds first.</p>
        <a href="{{ route('merchant.participants') }}" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm">Add participants</a>
    </div>
@else
<form method="POST" action="{{ route('merchant.holds.store') }}" class="space-y-6 max-w-4xl">
    @csrf
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-semibold mb-4">Payment</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Your reference</label>
                <input name="reference" value="{{ old('reference', $suggestedReference) }}" required class="w-full border rounded px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">Your order, invoice or contract number.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Amount</label>
                <input name="amount" type="number" step="0.01" min="1" value="{{ old('amount', '1000') }}" required class="w-full border rounded px-3 py-2" id="amount">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Currency</label>
                <select name="currency" class="w-full border rounded px-3 py-2">
                    @foreach ($currencies as $c)
                        <option value="{{ $c }}" @selected(old('currency') === $c)>{{ $c }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Flow <span class="text-gray-400">(optional)</span></label>
                <input name="flow" value="{{ old('flow') }}" placeholder="e.g. import" class="w-full border rounded px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">Only rules with this flow (or none) apply.</p>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">If nothing releases it by the latest release date</label>
                <select name="on_expiry" class="w-full border rounded px-3 py-2">
                    <option value="refund" @selected(old('on_expiry') !== 'release')>Refund the payer</option>
                    <option value="release" @selected(old('on_expiry') === 'release')>Pay every participant their remaining share</option>
                </select>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="font-semibold">Who gets what</h2>
                <p class="text-xs text-gray-500">Fixed amounts and percentages are taken first; one row can take whatever remains.</p>
            </div>
            <button type="button" onclick="addRow()" class="text-sm text-blue-600 hover:underline">+ Add participant</button>
        </div>
        <div class="grid grid-cols-12 gap-2 text-xs font-medium text-gray-500 mb-2 px-1">
            <div class="col-span-3">Role</div>
            <div class="col-span-3">Share</div>
            <div class="col-span-2">Value</div>
            <div class="col-span-3">Paid to</div>
            <div class="col-span-1"></div>
        </div>
        <div id="rows" class="space-y-2"></div>
        <p id="preview" class="text-sm text-gray-600 mt-4"></p>
    </div>

    <button type="submit" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium" @disabled(!$modulrReady || empty($currencies))>Open hold</button>
</form>

<template id="row-template">
    <div class="grid grid-cols-12 gap-2 items-center row">
        <input class="col-span-3 border rounded px-2 py-1.5 text-sm" data-field="role" placeholder="e.g. supplier" required>
        <select class="col-span-3 border rounded px-2 py-1.5 text-sm" data-field="type">
            <option value="percentage">Percentage</option>
            <option value="amount">Fixed amount</option>
            <option value="remainder">Whatever remains</option>
        </select>
        <input class="col-span-2 border rounded px-2 py-1.5 text-sm" data-field="value" type="number" step="0.01" min="0" placeholder="%">
        <select class="col-span-3 border rounded px-2 py-1.5 text-sm" data-field="participant">
            @foreach ($participants as $p)
                <option value="{{ $p->account_id }}">{{ $p->label ?: $p->payee_name }}</option>
            @endforeach
        </select>
        <button type="button" class="col-span-1 text-gray-400 hover:text-red-600" onclick="this.closest('.row').remove(); renumber()">&times;</button>
    </div>
</template>
@endif
@endsection

@push('scripts')
<script>
    const oldRows = @json(old('rows', []));
    const defaults = [
        { role: 'manufacturer', type: 'percentage', value: '60' },
        { role: 'freight', type: 'amount', value: '50' },
        { role: 'supplier', type: 'remainder', value: '' },
    ];

    function addRow(data = {}) {
        const tpl = document.getElementById('row-template');
        if (!tpl) return;
        const row = tpl.content.firstElementChild.cloneNode(true);
        for (const [k, v] of Object.entries(data)) {
            const el = row.querySelector(`[data-field="${k}"]`);
            if (el && v !== null && v !== undefined) el.value = v;
        }
        row.querySelector('[data-field="type"]').addEventListener('change', () => { toggleValue(row); preview(); });
        row.querySelectorAll('input,select').forEach(el => el.addEventListener('input', preview));
        document.getElementById('rows').appendChild(row);
        toggleValue(row);
        renumber();
    }

    function toggleValue(row) {
        const type = row.querySelector('[data-field="type"]').value;
        const value = row.querySelector('[data-field="value"]');
        value.disabled = type === 'remainder';
        value.placeholder = type === 'percentage' ? '%' : (type === 'amount' ? 'amount' : '—');
        if (type === 'remainder') value.value = '';
    }

    function renumber() {
        document.querySelectorAll('#rows .row').forEach((row, i) => {
            row.querySelectorAll('[data-field]').forEach(el => el.name = `rows[${i}][${el.dataset.field}]`);
        });
        preview();
    }

    function preview() {
        const total = parseFloat(document.getElementById('amount')?.value || 0);
        let taken = 0, parts = [], remainderRole = null;
        document.querySelectorAll('#rows .row').forEach(row => {
            const role = row.querySelector('[data-field="role"]').value || '?';
            const type = row.querySelector('[data-field="type"]').value;
            const value = parseFloat(row.querySelector('[data-field="value"]').value || 0);
            if (type === 'remainder') { remainderRole = role; return; }
            const amt = type === 'percentage' ? total * value / 100 : value;
            taken += amt;
            parts.push(`${role} ${amt.toFixed(2)}`);
        });
        if (remainderRole) parts.push(`${remainderRole} ${(total - taken).toFixed(2)}`);
        const el = document.getElementById('preview');
        if (el) el.textContent = parts.length ? 'Shares: ' + parts.join(' · ') : '';
    }

    document.getElementById('amount')?.addEventListener('input', preview);
    (oldRows.length ? oldRows : defaults).forEach(addRow);
</script>
@endpush
