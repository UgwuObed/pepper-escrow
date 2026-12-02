@extends('merchant.layout')
@section('title', 'Participants')
@section('content')
<h1 class="text-2xl font-bold">Participants</h1>
<p class="text-sm text-gray-500 mb-6">The parties your provider pays from your holds, on your rules: suppliers, carriers, agents, authorities. Add each one once.</p>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white p-6 rounded-lg shadow">
        <h2 class="text-lg font-bold mb-4">Add a participant</h2>
        <form method="POST" action="{{ route('merchant.participants.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Name for them</label>
                <input name="label" value="{{ old('label') }}" required placeholder="e.g. Rotterdam freight forwarder" class="w-full border rounded px-3 py-2">
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input name="email" type="email" value="{{ old('email') }}" required class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Country</label>
                    <input name="country" value="{{ old('country', 'GB') }}" maxlength="2" required class="w-full border rounded px-3 py-2 uppercase">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Name on the bank account</label>
                <input name="name" value="{{ old('name') }}" required class="w-full border rounded px-3 py-2">
            </div>
            <div class="flex gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="method" value="uk" @checked(old('method', 'uk') === 'uk') onchange="toggleMethod()"> UK account</label>
                <label class="flex items-center gap-2"><input type="radio" name="method" value="iban" @checked(old('method') === 'iban') onchange="toggleMethod()"> IBAN</label>
            </div>
            <div id="uk-fields" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sort code</label>
                    <input name="sort_code" value="{{ old('sort_code') }}" placeholder="04-00-04" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Account number</label>
                    <input name="account_number" value="{{ old('account_number') }}" placeholder="12345678" class="w-full border rounded px-3 py-2">
                </div>
            </div>
            <div id="iban-fields" class="space-y-3 hidden">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">IBAN</label>
                    <input name="iban" value="{{ old('iban') }}" placeholder="DE89 3704 0044 0532 0130 00" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">BIC <span class="text-gray-400">(optional)</span></label>
                    <input name="bic" value="{{ old('bic') }}" class="w-full border rounded px-3 py-2">
                </div>
            </div>
            <p class="text-xs text-gray-500">Bank details are checked now, so your provider's payout never bounces when it releases a share.</p>
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 w-full">Add participant</button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-lg shadow overflow-hidden">
        <h2 class="text-lg font-bold px-6 py-4 border-b">Your participants</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-600">
                    <tr><th class="px-6 py-3">Name</th><th class="px-6 py-3">Paid to by provider</th><th class="px-6 py-3">ID for the API</th><th class="px-6 py-3">Ready</th></tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($participants as $p)
                        <tr>
                            <td class="px-6 py-3"><p class="font-medium">{{ $p->label ?: $p->payee_name }}</p><p class="text-xs text-gray-500">{{ $p->seller_email }} · {{ $p->country }}</p></td>
                            <td class="px-6 py-3 text-gray-600">
                                @if ($p->isBankPayee())
                                    {{ $p->payee_name }}
                                    <span class="block text-xs font-mono text-gray-400">{{ $p->iban ? \App\Support\BankDetails::mask($p->iban) : implode('-', str_split((string) $p->sort_code, 2)) . ' ' . \App\Support\BankDetails::mask($p->bank_account_number) }}</span>
                                @else
                                    Stripe account
                                @endif
                            </td>
                            <td class="px-6 py-3 font-mono text-xs text-gray-500">{{ $p->account_id }}</td>
                            <td class="px-6 py-3">
                                @if ($p->canHoldShares())
                                    <span class="text-xs bg-green-100 text-green-800 px-2 py-0.5 rounded-full">Ready</span>
                                @else
                                    <span class="text-xs bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full" title="{{ implode(' ', $p->shareBlockers()) }}">Not ready</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-12 text-center text-gray-500">No participants yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleMethod() {
        const iban = document.querySelector('input[name=method]:checked').value === 'iban';
        document.getElementById('iban-fields').classList.toggle('hidden', !iban);
        document.getElementById('uk-fields').classList.toggle('hidden', iban);
    }
    toggleMethod();
</script>
@endpush
