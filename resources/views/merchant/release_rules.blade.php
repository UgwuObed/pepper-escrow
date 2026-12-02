@extends('merchant.layout')
@section('title', 'Release Rules')
@section('content')
<h1 class="text-2xl font-bold">Release rules</h1>
<p class="text-sm text-gray-500 mb-6">What tells your provider to release money held by it, how much, and to whom. Rules apply to every hold that matches them.</p>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white p-6 rounded-lg shadow">
        <h2 class="text-lg font-bold mb-4">New rule</h2>
        <form method="POST" action="{{ route('merchant.release-rules.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                <input name="name" value="{{ old('name') }}" required placeholder="e.g. Delivered: release everyone" class="w-full border rounded px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">Shown on every release this rule instructs, so write it to explain the decision.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Releases when</label>
                <select name="condition_type" id="condition" onchange="toggleCondition()" class="w-full border rounded px-3 py-2">
                    <option value="milestone" @selected(old('condition_type', 'milestone') === 'milestone')>A milestone is reported</option>
                    <option value="elapsed_days" @selected(old('condition_type') === 'elapsed_days')>A number of days pass after payment</option>
                    <option value="manual_approval" @selected(old('condition_type') === 'manual_approval')>Someone approves it</option>
                </select>
            </div>
            <div id="milestone-fields" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Milestone</label>
                    <input name="milestone" value="{{ old('milestone') }}" placeholder="delivered" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Confirmed by <span class="text-gray-400">(opt.)</span></label>
                    <input name="confirmed_by" value="{{ old('confirmed_by') }}" placeholder="freight" class="w-full border rounded px-3 py-2">
                </div>
            </div>
            <div id="days-fields" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Days after payment</label>
                <input name="days" type="number" min="1" max="89" value="{{ old('days', 30) }}" class="w-full border rounded px-3 py-2">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Release %</label>
                    <input name="release_percentage" type="number" min="1" max="100" value="{{ old('release_percentage', 100) }}" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Priority</label>
                    <input name="priority" type="number" min="1" max="1000" value="{{ old('priority', 100) }}" class="w-full border rounded px-3 py-2">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Only these roles <span class="text-gray-400">(optional)</span></label>
                <input name="parties" value="{{ old('parties') }}" placeholder="manufacturer, freight" class="w-full border rounded px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">Leave empty to instruct your provider to release every participant's share.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Flow <span class="text-gray-400">(optional)</span></label>
                <input name="flow" value="{{ old('flow') }}" placeholder="import" class="w-full border rounded px-3 py-2">
            </div>
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 w-full">Create rule</button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-lg shadow overflow-hidden">
        <h2 class="text-lg font-bold px-6 py-4 border-b">Your rules</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-600">
                    <tr><th class="px-6 py-3">Rule</th><th class="px-6 py-3">Releases when</th><th class="px-6 py-3">How much</th><th class="px-6 py-3">Priority</th><th class="px-6 py-3"></th></tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($rules as $rule)
                        <tr class="{{ $rule->is_active ? '' : 'opacity-50' }}">
                            <td class="px-6 py-3"><p class="font-medium">{{ $rule->name }}</p>@if ($rule->flow)<p class="text-xs text-gray-500">flow: {{ $rule->flow }}</p>@endif</td>
                            <td class="px-6 py-3 text-gray-600">
                                @switch($rule->condition_type)
                                    @case('milestone')
                                        <span class="font-mono text-xs bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded">{{ $rule->milestone() }}</span> is reported
                                        @if ($rule->confirmedBy()) by <strong>{{ $rule->confirmedBy() }}</strong>@endif
                                        @break
                                    @case('elapsed_days') {{ $rule->days() }} days after payment @break
                                    @case('manual_approval') Someone approves it @break
                                    @default {{ str_replace('_', ' ', $rule->condition_type) }}
                                @endswitch
                            </td>
                            <td class="px-6 py-3 text-gray-600">{{ $rule->release_percentage }}% of {{ $rule->parties ? implode(', ', $rule->parties) : 'every share' }}</td>
                            <td class="px-6 py-3">{{ $rule->priority }}</td>
                            <td class="px-6 py-3 text-right">
                                @if ($rule->is_active)
                                    <form method="POST" action="{{ route('merchant.release-rules.deactivate', $rule->id) }}" onsubmit="return confirm('Deactivate this rule? Holds it already released keep the record.')">
                                        @csrf
                                        <button class="text-red-600 hover:underline text-xs">Deactivate</button>
                                    </form>
                                @else
                                    <span class="text-xs text-gray-500">Inactive</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500">No rules yet. Without one, your provider never releases anything.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleCondition() {
        const c = document.getElementById('condition').value;
        document.getElementById('milestone-fields').classList.toggle('hidden', c !== 'milestone');
        document.getElementById('days-fields').classList.toggle('hidden', c !== 'elapsed_days');
    }
    toggleCondition();
</script>
@endpush
