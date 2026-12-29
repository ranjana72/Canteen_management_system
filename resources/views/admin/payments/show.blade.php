@extends('layouts.app')
@section('title', 'Payment Details')

@section('content')

@php
    $methodLabels = ['cash' => 'Cash', 'qr' => 'Online Banking QR'];
@endphp

<div class="mb-6">
    <a href="{{ route('admin.payments.index') }}" class="text-sm text-gray-400 hover:text-gray-600">← Back to Payments</a>
    <h1 class="text-2xl font-bold text-gray-800 mt-2">Payment for {{ $payment->order->order_number }}</h1>
</div>

@if(session('success'))
    <div class="mb-4 px-4 py-3 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div class="mb-4 px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">
        @foreach($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Payment details --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="font-semibold text-gray-700 mb-4">Payment</h2>
        <dl class="space-y-3 text-sm">
            <div>
                <dt class="text-gray-400">Order</dt>
                <dd>
                    <a href="{{ route('admin.orders.show', $payment->order) }}" class="text-orange-500 hover:underline">
                        {{ $payment->order->order_number }}
                    </a>
                </dd>
            </div>
            <div>
                <dt class="text-gray-400">Student</dt>
                <dd class="font-medium text-gray-800">{{ $payment->user->name }}</dd>
            </div>
            <div>
                <dt class="text-gray-400">Method</dt>
                <dd class="text-gray-800">{{ $methodLabels[$payment->method] ?? ucfirst($payment->method) }}</dd>
            </div>
            <div>
                <dt class="text-gray-400">Reference number</dt>
                <dd class="font-medium text-gray-800">{{ $payment->transaction_id ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-gray-400">Amount</dt>
                <dd class="font-bold text-gray-800">Rs. {{ number_format($payment->amount, 2) }}</dd>
            </div>
            <div>
                <dt class="text-gray-400">Status</dt>
                <dd>@include('components.status-badge', ['status' => $payment->status])</dd>
            </div>
            <div>
                <dt class="text-gray-400">Paid at</dt>
                <dd class="text-gray-800">
                    {{ $payment->paid_at ? $payment->paid_at->format('d M Y, h:i A') : '—' }}
                </dd>
            </div>
        </dl>

        {{-- Confirm / reject — only for pending payments --}}
        @if($payment->status === 'pending')
            <div class="mt-6 pt-4 border-t border-gray-100">
                <p class="text-xs text-gray-500 mb-3">
                    @if($payment->method === 'cash')
                        Mark this as paid only after receiving Rs. {{ number_format($payment->amount, 2) }} in cash.
                    @else
                        Open your bank record, confirm that Rs. {{ number_format($payment->amount, 2) }} was received,
                        then enter the bank reference number below before marking it as paid.
                    @endif
                </p>
                <div class="flex flex-wrap items-end gap-3">
                    <form method="POST" action="{{ route('admin.payments.markPaid', $payment) }}"
                          onsubmit="return confirm('Mark this payment as PAID?')">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="paid">
                        @if($payment->method !== 'cash')
                            <div class="mb-3">
                                <label for="transaction_id" class="block text-xs font-medium text-gray-700 mb-1">
                                    Bank Reference No. <span class="text-red-500">*</span>
                                </label>
                                <input type="text" id="transaction_id" name="transaction_id"
                                       value="{{ old('transaction_id', $payment->transaction_id) }}"
                                       maxlength="100" required placeholder="Reference shown in bank statement"
                                       class="w-64 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-400">
                                @error('transaction_id')
                                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif
                        <button type="submit"
                            class="text-sm bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg transition">
                            Mark Paid
                        </button>
                    </form>

                    <form method="POST" action="{{ route('admin.payments.markPaid', $payment) }}"
                          onsubmit="return confirm('Mark this payment as FAILED?')">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="failed">
                        <button type="submit"
                            class="text-sm bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg transition">
                            Mark Failed
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <div class="mt-5">
            <a href="{{ route('admin.payments.edit', $payment) }}"
               class="text-xs text-gray-400 hover:text-gray-600 underline">Edit payment</a>
        </div>
    </div>

    {{-- Order items --}}
    <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-700">Items in this order</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wider">
                <tr>
                    <th class="px-6 py-3 text-left">Item</th>
                    <th class="px-6 py-3 text-left">Qty</th>
                    <th class="px-6 py-3 text-left">Unit Price</th>
                    <th class="px-6 py-3 text-left">Subtotal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($payment->order->orderItems as $item)
                <tr>
                    <td class="px-6 py-3 text-gray-800">{{ $item->menuItem->name }}</td>
                    <td class="px-6 py-3 text-gray-600">{{ $item->quantity }}</td>
                    <td class="px-6 py-3 text-gray-600">Rs. {{ number_format($item->unit_price, 2) }}</td>
                    <td class="px-6 py-3 font-medium text-gray-800">Rs. {{ number_format($item->subtotal, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-6 py-4 border-t border-gray-100 flex justify-between font-bold text-gray-800">
            <span>Order total</span>
            <span>Rs. {{ number_format($payment->order->total_amount, 2) }}</span>
        </div>
    </div>

</div>

@endsection