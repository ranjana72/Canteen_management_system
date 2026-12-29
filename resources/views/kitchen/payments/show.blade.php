@extends('layouts.app')

@section('title','Payment Details')
@section('page-title', 'Payment Details')

@section('content')

@php
    $studentName = $payment->user->name ?? 'the student';
    $orderNo     = $payment->order->order_number ?? '';
    $amount      = number_format($payment->amount, 2);

    if ($payment->method === 'cash') {
        $paidMessage = "Did you receive Rs. {$amount} in cash from {$studentName} for order {$orderNo}?\n\nPress OK only after the money is in your hand.";
    } else {
        $paidMessage = "Have you checked the bank record and entered the correct reference number?\n\nAmount: Rs. {$amount}\nOrder: {$orderNo}\n\nPress OK to mark this payment as PAID.";
    }
    $failedMessage = "Mark this payment ({$orderNo}, Rs. {$amount}) as FAILED?\n\nThe student will have to pay again.";
@endphp

<div class="mb-5">
    <a href="{{ route('kitchen.payments.index') }}"
       class="inline-flex items-center gap-1 text-[13px] font-medium text-[#002147] hover:underline">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Back to Payments
    </a>
</div>

@if(session('success'))
    <div class="mb-4 max-w-lg px-4 py-3 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div class="mb-4 max-w-lg px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">
        @foreach($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="bg-white rounded-xl border border-slate-200 max-w-lg p-6">

    <h1 class="text-xl font-bold text-slate-800 mb-5">Payment Details</h1>

    <div class="space-y-4">

        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Payment ID</span>
            <span class="text-[13px] font-semibold text-slate-800">#{{ $payment->id }}</span>
        </div>

        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Order #</span>
            <span class="text-[13px] font-semibold text-slate-800">{{ $payment->order->order_number ?? '—' }}</span>
        </div>

        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Student</span>
            <span class="text-[13px] font-semibold text-slate-800">{{ $payment->user->name }}</span>
        </div>

        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Amount</span>
            <span class="text-[13px] font-bold text-slate-800">Rs. {{ $amount }}</span>
        </div>

        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Payment Method</span>
            @if($payment->method === 'cash')
                <span class="inline-flex items-center gap-1.5 bg-amber-50 text-amber-700 border border-amber-200 text-[12px] font-semibold px-2.5 py-1 rounded-full">
                    💵 Cash
                </span>
            @elseif($payment->method === 'qr')
                <span class="inline-flex items-center gap-1.5 bg-blue-50 text-blue-700 border border-blue-200 text-[12px] font-semibold px-2.5 py-1 rounded-full">
                    📱 Online Banking QR
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 bg-slate-100 text-slate-600 border border-slate-200 text-[12px] font-semibold px-2.5 py-1 rounded-full capitalize">
                    {{ $payment->method ?? 'Unknown' }}
                </span>
            @endif
        </div>

        @if($payment->transaction_id)
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <span class="text-[13px] text-slate-500">Reference No.</span>
            <span class="text-[13px] font-semibold text-slate-800">{{ $payment->transaction_id }}</span>
        </div>
        @endif

        <div class="flex items-center justify-between">
            <span class="text-[13px] text-slate-500">Status</span>
            @if($payment->status === 'paid')
                <span class="inline-flex items-center gap-1.5 bg-green-50 text-green-700 border border-green-200 text-[12px] font-semibold px-2.5 py-1 rounded-full capitalize">
                    ✓ {{ $payment->status }}
                </span>
            @elseif($payment->status === 'pending')
                <span class="inline-flex items-center gap-1.5 bg-amber-50 text-amber-700 border border-amber-200 text-[12px] font-semibold px-2.5 py-1 rounded-full capitalize">
                    {{ $payment->status }}
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 bg-red-50 text-red-600 border border-red-200 text-[12px] font-semibold px-2.5 py-1 rounded-full capitalize">
                    {{ $payment->status }}
                </span>
            @endif
        </div>

        @if($payment->paid_at)
        <div class="flex items-center justify-between border-t border-slate-100 pt-3">
            <span class="text-[13px] text-slate-500">Paid At</span>
            <span class="text-[13px] font-medium text-slate-600">{{ $payment->paid_at->format('d M Y, h:i A') }}</span>
        </div>
        @endif

    </div>

    {{-- Confirm / reject only while the payment is pending --}}
    @if($payment->status === 'pending')
        <div class="mt-6 pt-4 border-t border-slate-100">
            <p class="text-[12px] text-slate-500 mb-3">
                @if($payment->method === 'cash')
                    Mark this as paid only after the student has handed over Rs. {{ $amount }} at the counter.
                @else
                    Open your bank record, confirm that Rs. {{ $amount }} was received for order {{ $orderNo }},
                    then enter the bank reference number from that transaction below.
                @endif
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <form method="POST" action="{{ route('kitchen.payments.updateStatus', $payment) }}"
                      onsubmit="return confirm({{ Js::from($paidMessage) }})">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="paid">
                    @if($payment->method !== 'cash')
                        <div class="mb-3">
                            <label for="transaction_id" class="block text-[12px] font-medium text-slate-700 mb-1">
                                Bank Reference No. <span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="transaction_id" name="transaction_id"
                                   value="{{ old('transaction_id', $payment->transaction_id) }}"
                                   maxlength="100" required
                                   placeholder="Reference shown in bank statement"
                                   class="w-72 border border-slate-300 rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            @error('transaction_id')
                                <p class="text-[12px] text-red-500 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <button type="submit"
                        class="text-[13px] font-medium bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg transition">
                        Mark Paid
                    </button>
                </form>

                <form method="POST" action="{{ route('kitchen.payments.updateStatus', $payment) }}"
                      onsubmit="return confirm({{ Js::from($failedMessage) }})">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="failed">
                    <button type="submit"
                        class="text-[13px] font-medium bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg transition">
                        Mark Failed
                    </button>
                </form>
            </div>
        </div>
    @endif

</div>

@endsection