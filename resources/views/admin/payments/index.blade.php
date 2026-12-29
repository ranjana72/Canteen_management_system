@extends('layouts.app')
@section('title', 'Payments')

@section('content')

@php
    $methodLabels = ['cash' => 'Cash', 'qr' => 'Online Banking QR'];
@endphp

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Payments</h1>
    <p class="text-sm text-gray-400 mt-1">Check the bank record, then mark QR payments as paid or failed</p>
</div>

{{-- Quick stats --}}
<div class="grid grid-cols-3 gap-4 mb-6">
    <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-center">
        <p class="text-2xl font-bold text-green-600">
            {{ \App\Models\Payment::where('status', 'paid')->count() }}
        </p>
        <p class="text-xs text-green-600 font-medium mt-1">✅ Paid</p>
    </div>
    <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4 text-center">
        <p class="text-2xl font-bold text-yellow-600">
            {{ \App\Models\Payment::where('status', 'pending')->count() }}
        </p>
        <p class="text-xs text-yellow-600 font-medium mt-1">⏳ Pending</p>
    </div>
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-center">
        <p class="text-2xl font-bold text-red-500">
            {{ \App\Models\Payment::where('status', 'failed')->count() }}
        </p>
        <p class="text-xs text-red-500 font-medium mt-1">❌ Failed</p>
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wider">
            <tr>
                <th class="px-6 py-3 text-left">Order #</th>
                <th class="px-6 py-3 text-left">Student</th>
                <th class="px-6 py-3 text-left">Method</th>
                <th class="px-6 py-3 text-left">Reference No.</th>
                <th class="px-6 py-3 text-left">Status</th>
                <th class="px-6 py-3 text-left">Amount</th>
                <th class="px-6 py-3 text-left">Paid At</th>
                <th class="px-6 py-3 text-left">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($payments as $payment)
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3 font-medium text-gray-800">
                    {{ $payment->order->order_number }}
                </td>
                <td class="px-6 py-3 text-gray-600">{{ $payment->user->name }}</td>
                <td class="px-6 py-3 text-gray-600">
                    {{ $methodLabels[$payment->method] ?? ucfirst($payment->method) }}
                </td>
                <td class="px-6 py-3 text-gray-600">{{ $payment->transaction_id ?? '—' }}</td>
                <td class="px-6 py-3">
                    @include('components.status-badge', ['status' => $payment->status])
                </td>
                <td class="px-6 py-3 font-medium text-gray-800">
                    Rs. {{ number_format($payment->amount, 2) }}
                </td>
                <td class="px-6 py-3 text-gray-400">
                    {{ $payment->paid_at ? $payment->paid_at->format('d M Y, h:i A') : '—' }}
                </td>
                <td class="px-6 py-3">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.payments.show', $payment) }}"
                           class="text-xs text-orange-500 hover:underline">View</a>

                        @if($payment->status === 'pending')
                            @if($payment->method === 'cash')
                                <form method="POST" action="{{ route('admin.payments.markPaid', $payment) }}"
                                      onsubmit="return confirm('Mark this payment as PAID? Please check the bank record first.')">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="paid">
                                    <button type="submit"
                                        class="text-xs bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded-lg transition">
                                        Mark Paid
                                    </button>
                                </form>
                            @else
                                {{-- QR: reference number must be entered on the details page --}}
                                <a href="{{ route('admin.payments.show', $payment) }}"
                                   class="text-xs bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded-lg transition">
                                    Verify &amp; Mark Paid
                                </a>
                            @endif

                            <form method="POST" action="{{ route('admin.payments.markPaid', $payment) }}"
                                  onsubmit="return confirm('Mark this payment as FAILED?')">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="failed">
                                <button type="submit"
                                    class="text-xs bg-red-500 hover:bg-red-600 text-white px-3 py-1 rounded-lg transition">
                                    Mark Failed
                                </button>
                            </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="px-6 py-10 text-center text-gray-400">
                    No payments found.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    @if($payments->hasPages())
    <div class="px-6 py-4 border-t border-gray-100">
        {{ $payments->links() }}
    </div>
    @endif
</div>

@endsection