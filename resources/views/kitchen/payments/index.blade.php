@extends('layouts.app')

@section('title', 'Kitchen Payments')

@section('content')

@php
    $methodLabels = ['cash' => '💵 Cash', 'qr' => '📱 Online Banking QR'];
@endphp

<div class="mb-5">
    <h1 class="text-xl font-bold text-slate-800">Kitchen Payments</h1>
    <p class="text-[13px] text-slate-400 mt-0.5">Mark a payment as paid only after you have the money or have checked the bank record</p>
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

<div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">

    <table class="w-full text-[13px]">

        <thead class="bg-slate-50 text-[11px] text-slate-500 uppercase tracking-wider">
            <tr>
                <th class="px-4 py-2.5 text-left font-semibold">Payment ID</th>
                <th class="px-4 py-2.5 text-left font-semibold">Student</th>
                <th class="px-4 py-2.5 text-left font-semibold">Phone</th>
                <th class="px-4 py-2.5 text-left font-semibold">Order</th>
                <th class="px-4 py-2.5 text-left font-semibold">Method</th>
                <th class="px-4 py-2.5 text-left font-semibold">Reference No.</th>
                <th class="px-4 py-2.5 text-left font-semibold">Amount</th>
                <th class="px-4 py-2.5 text-left font-semibold">Status</th>
                <th class="px-4 py-2.5 text-left font-semibold">Action</th>
            </tr>
        </thead>

        <tbody class="divide-y divide-slate-100">

        @forelse($payments as $payment)

            @php
                $studentName = $payment->user->name ?? 'the student';
                $orderNo     = $payment->order->order_number ?? '';
                $amount      = number_format($payment->amount, 2);

                // Text shown in the confirmation dialog
                if ($payment->method === 'cash') {
                    $paidMessage = "Did you receive Rs. {$amount} in cash from {$studentName} for order {$orderNo}?\n\nPress OK only after the money is in your hand.";
                } else {
                    $paidMessage = "Have you checked the bank record?\n\nAmount: Rs. {$amount}\nOrder: {$orderNo}\n\nPress OK to mark this payment as PAID.";
                }
                $failedMessage = "Mark this payment ({$orderNo}, Rs. {$amount}) as FAILED?\n\nThe student will have to pay again.";
            @endphp

            <tr class="hover:bg-slate-50/60">

                <td class="px-4 py-2.5 text-slate-500 whitespace-nowrap">
                    #{{ $payment->id }}
                </td>

                <td class="px-4 py-2.5 text-slate-700 whitespace-nowrap">
                    {{ $payment->user->name ?? '-' }}
                </td>

                <td class="px-4 py-2.5 text-slate-400 text-[12px] whitespace-nowrap">
                    {{ $payment->order->phone ?? '—' }}
                </td>

                <td class="px-4 py-2.5 text-slate-600 font-medium whitespace-nowrap">
                    {{ $payment->order->order_number ?? '-' }}
                </td>

                <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">
                    {{ $methodLabels[$payment->method] ?? ucfirst($payment->method ?? 'Unknown') }}
                </td>

                <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">
                    {{ $payment->transaction_id ?? '—' }}
                </td>

                <td class="px-4 py-2.5 font-semibold text-slate-800 whitespace-nowrap">
                    Rs. {{ $amount }}
                </td>

                <td class="px-4 py-2.5">
                    @if($payment->status === 'paid')
                        <span class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Paid
                        </span>
                    @elseif($payment->status === 'pending')
                        <span class="inline-flex items-center gap-1 text-[11px] font-medium text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-full">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            Pending
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 text-[11px] font-medium text-red-600 bg-red-50 border border-red-200 px-2 py-0.5 rounded-full">
                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                            {{ ucfirst($payment->status) }}
                        </span>
                    @endif
                </td>

                <td class="px-4 py-2.5 whitespace-nowrap">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('kitchen.payments.show', $payment) }}"
                           class="text-[12px] font-medium text-[#002147] hover:underline">
                            View
                        </a>

                        {{-- Confirm / reject only while the payment is pending --}}
                        @if($payment->status === 'pending')
                            @if($payment->method === 'cash')
                                <form method="POST" action="{{ route('kitchen.payments.updateStatus', $payment) }}"
                                      onsubmit="return confirm({{ Js::from($paidMessage) }})">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="paid">
                                    <button type="submit"
                                        class="text-[12px] font-medium bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-md transition">
                                        Mark Paid
                                    </button>
                                </form>
                            @else
                                {{-- QR: reference number must be entered on the details page --}}
                                <a href="{{ route('kitchen.payments.show', $payment) }}"
                                   class="text-[12px] font-medium bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-md transition">
                                    Verify &amp; Mark Paid
                                </a>
                            @endif

                            <form method="POST" action="{{ route('kitchen.payments.updateStatus', $payment) }}"
                                  onsubmit="return confirm({{ Js::from($failedMessage) }})">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="failed">
                                <button type="submit"
                                    class="text-[12px] font-medium bg-red-500 hover:bg-red-600 text-white px-2.5 py-1 rounded-md transition">
                                    Mark Failed
                                </button>
                            </form>
                        @endif
                    </div>
                </td>

            </tr>

        @empty

            <tr>
                <td colspan="9" class="text-center py-10 text-slate-400 text-[13px]">
                    No payments found.
                </td>
            </tr>

        @endforelse

        </tbody>

    </table>

    @if($payments->hasPages())
    <div class="px-4 py-3 border-t border-slate-100">
        {{ $payments->links() }}
    </div>
    @endif

</div>

@endsection