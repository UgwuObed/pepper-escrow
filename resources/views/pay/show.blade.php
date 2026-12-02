<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Pay {{ $merchant->business_name ?? '' }} · {{ $hold->reference }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
@php
    $d = $hold->bank_details ?? [];
    $paid = $hold->status !== 'awaiting_payment';
    $received = $hold->amountReceived();
    $due = max(0, round((float) $hold->amount - $received, 2));
@endphp
<body class="bg-gray-100 min-h-screen flex items-start sm:items-center justify-center p-4">
    <main class="w-full max-w-md bg-white rounded-2xl shadow-lg overflow-hidden">
        <div class="px-6 pt-6 pb-4 border-b">
            <p class="text-sm text-gray-500">Payment to</p>
            <p class="text-lg font-semibold">{{ $merchant->business_name ?? 'Merchant' }}</p>
        </div>

        <div id="paid" class="{{ $paid ? '' : 'hidden' }} px-6 py-10 text-center">
            <div class="mx-auto w-14 h-14 rounded-full bg-green-100 flex items-center justify-center mb-4">
                <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
            <p class="text-xl font-semibold">Payment received</p>
            <p class="text-sm text-gray-500 mt-2">{{ $hold->currency }} {{ number_format((float) $hold->amount, 2) }} for {{ $hold->reference }}. It is held by the payment provider until the agreed conditions are met.</p>
        </div>

        <div id="unpaid" class="{{ $paid ? 'hidden' : '' }}">
            <div class="px-6 py-6 text-center bg-gray-50">
                <p class="text-sm text-gray-500">Amount to pay</p>
                <p class="text-4xl font-bold mt-1"><span id="due">{{ number_format($due, 2) }}</span> <span class="text-2xl text-gray-500">{{ $hold->currency }}</span></p>
                <p id="partial" class="text-xs text-amber-700 mt-2 {{ $received > 0 ? '' : 'hidden' }}">{{ number_format($received, 2) }} of {{ number_format((float) $hold->amount, 2) }} received so far</p>
            </div>

            <div class="px-6 py-6 space-y-4">
                <p class="text-sm text-gray-600">Send a bank transfer to the account below. It is set up for this payment only.</p>
                @php
                    $rows = !empty($d['iban'])
                        ? [['IBAN', trim(chunk_split($d['iban'], 4, ' ')), $d['iban']], ['BIC', $d['bic'] ?? '—', $d['bic'] ?? '']]
                        : [['Sort code', isset($d['sort_code']) ? implode('-', str_split($d['sort_code'], 2)) : '—', $d['sort_code'] ?? ''], ['Account number', $d['account_number'] ?? '—', $d['account_number'] ?? '']];
                    $rows[] = ['Reference', $hold->reference, $hold->reference];
                @endphp
                @foreach ($rows as [$label, $shown, $copy])
                    <div class="flex items-center justify-between border rounded-lg px-4 py-3">
                        <div>
                            <p class="text-xs text-gray-500">{{ $label }}</p>
                            <p class="font-mono font-semibold">{{ $shown }}</p>
                        </div>
                        @if ($copy)
                            <button type="button" onclick="navigator.clipboard.writeText(@js($copy)); this.textContent='Copied'" class="text-xs text-blue-600 hover:underline">Copy</button>
                        @endif
                    </div>
                @endforeach
                <p class="text-xs text-gray-500">Use the reference exactly as shown. This page updates by itself when your payment arrives, usually within a minute of sending it.</p>
                <p class="flex items-center justify-center gap-2 text-sm text-amber-700 pt-2"><span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span> Waiting for your transfer</p>
            </div>
        </div>

        <div class="px-6 py-3 bg-gray-50 border-t text-center text-xs text-gray-400">Secured by Peppa conditional settlements</div>
    </main>

    @unless ($paid)
    <script>
        (function poll() {
            setTimeout(async () => {
                try {
                    const r = await fetch(@json($statusUrl), { headers: { Accept: 'application/json' } });
                    const s = await r.json();
                    if (s.paid) {
                        document.getElementById('unpaid').classList.add('hidden');
                        document.getElementById('paid').classList.remove('hidden');
                        return;
                    }
                    if (s.received > 0) {
                        document.getElementById('due').textContent = (s.amount - s.received).toFixed(2);
                        const p = document.getElementById('partial');
                        p.textContent = `${s.received.toFixed(2)} of ${s.amount.toFixed(2)} received so far`;
                        p.classList.remove('hidden');
                    }
                } catch (e) {}
                poll();
            }, 4000);
        })();
    </script>
    @endunless
</body>
</html>
