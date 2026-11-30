@php
    $styles = [
        'awaiting_payment' => ['Awaiting payment', 'bg-amber-100 text-amber-800'],
        'held' => ['Held', 'bg-blue-100 text-blue-800'],
        'part_released' => ['Part released', 'bg-indigo-100 text-indigo-800'],
        'released' => ['Released', 'bg-green-100 text-green-800'],
        'disputed' => ['Disputed', 'bg-red-100 text-red-800'],
        'refunded' => ['Refunded', 'bg-gray-200 text-gray-700'],
        'expired' => ['Expired', 'bg-gray-200 text-gray-700'],
    ];
    [$label, $class] = $styles[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'bg-gray-100 text-gray-700'];
@endphp
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $class }}">{{ $label }}</span>
