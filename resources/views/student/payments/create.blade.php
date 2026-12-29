@extends('layouts.app')
@section('title', 'Pay for Order')

@section('content')

@php
    // If the QR form failed validation, reopen the QR section instead of cash.
    $startQr = old('method') === 'qr';

    // Use the first QR image file that really exists inside /public.
    $qrCandidates = [
        'images/payment-qr.jpeg',
        'images/payment/payment-qr.png.jpeg',
        'images/payment/payment-qr.jpeg',
        'images/payment-qr.png',
        'images/payment-qr.jpg',
    ];
    $qrPath = collect($qrCandidates)->first(fn ($p) => file_exists(public_path($p)));
@endphp

<div class="mb-6">
    <a href="{{ route('student.orders.show', $order) }}" class="text-sm text-gray-400 hover:text-gray-600">← Back to Order</a>
    <h1 class="text-2xl font-bold text-gray-800 mt-2">Pay for {{ $order->order_number }}</h1>
</div>

<div class="max-w-md">

    {{-- Order summary --}}
    <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 mb-4">
        <h2 class="font-semibold text-gray-700 mb-3">Order Summary</h2>
        @foreach($order->orderItems as $item)
        <div class="flex justify-between text-sm text-gray-600 py-1">
            <span>{{ $item->menuItem->name }} ×{{ $item->quantity }}</span>
            <span>Rs. {{ number_format($item->subtotal, 2) }}</span>
        </div>
        @endforeach
        <div class="mt-3 pt-3 border-t border-gray-200 flex justify-between font-bold text-gray-800">
            <span>Total Due</span>
            <span class="text-orange-600">Rs. {{ number_format($order->total_amount, 2) }}</span>
        </div>
    </div>

    @if(session('error'))
        <div class="mb-4 px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- Payment method selection --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6">

        <label class="block text-sm font-medium text-gray-700 mb-3">Choose Payment Method</label>

        <div class="flex flex-col gap-3">

            {{-- Cash option --}}
            <label class="flex items-center gap-3 p-4 border-2 rounded-xl cursor-pointer transition
                          has-[:checked]:border-orange-500 has-[:checked]:bg-orange-50 border-gray-200">
                <input type="radio" name="method-selector" value="cash" {{ $startQr ? '' : 'checked' }} class="text-orange-500"
                    onclick="document.getElementById('cash-form').classList.remove('hidden'); document.getElementById('qr-section').classList.add('hidden');">
                <div>
                    <div class="font-medium text-sm text-gray-800">💵 Cash on Pickup</div>
                    <div class="text-xs text-gray-400">Pay in cash when you collect your order</div>
                </div>
            </label>

            {{-- Online banking QR option --}}
            <label class="flex items-center gap-3 p-4 border-2 rounded-xl cursor-pointer transition
                          has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 border-gray-200">
                <input type="radio" name="method-selector" value="qr" {{ $startQr ? 'checked' : '' }} class="text-blue-600"
                    onclick="document.getElementById('cash-form').classList.add('hidden'); document.getElementById('qr-section').classList.remove('hidden');">
                <div>
                    <div class="font-medium text-sm text-gray-800">📱 Online Banking QR</div>
                    <div class="text-xs text-gray-400">Scan the Fonepay QR with your mobile banking app</div>
                </div>
            </label>

        </div>

        {{-- Cash form --}}
        <form id="cash-form" method="POST" action="{{ route('student.payments.store') }}"
              class="mt-5 {{ $startQr ? 'hidden' : '' }}">
            @csrf
            <input type="hidden" name="order_id" value="{{ $order->id }}">
            <input type="hidden" name="method" value="cash">

            <button type="submit"
                class="w-full bg-orange-500 hover:bg-orange-600 text-white font-semibold py-3 rounded-xl transition">
                Confirm Cash Payment — Rs. {{ number_format($order->total_amount, 2) }}
            </button>
        </form>

        {{-- Online banking QR section --}}
        <div id="qr-section" class="mt-5 {{ $startQr ? '' : 'hidden' }}">

            <div class="text-center">
                <p class="text-sm text-gray-500">Pay exactly</p>
                <p class="text-3xl font-bold text-blue-700 my-1">Rs. {{ number_format($order->total_amount, 2) }}</p>
                <p class="text-xs text-gray-400 mb-4">Open your mobile banking app, scan the QR and enter this amount.</p>

                @if($qrPath)
                    <img src="{{ asset($qrPath) }}" alt="Online banking QR code"
                         class="w-56 h-56 object-contain mx-auto border border-gray-200 rounded-xl p-2 bg-white">
                @else
                    <div class="w-56 h-56 mx-auto border border-dashed border-red-300 rounded-xl p-4 bg-red-50
                                flex items-center justify-center text-xs text-red-600 text-center">
                        QR image not found.<br>Put it in public/images/payment-qr.jpeg
                    </div>
                @endif

                <p class="text-xs text-gray-500 mt-3">Account name: <span class="font-semibold">My Lunch Box</span></p>
                <p class="text-xs text-gray-500">Pay with: <span class="font-semibold">Fonepay QR</span></p>
            </div>

            <form method="POST" action="{{ route('student.payments.store') }}" class="mt-5">
                @csrf
                <input type="hidden" name="order_id" value="{{ $order->id }}">
                <input type="hidden" name="method" value="qr">

                <p class="text-xs text-gray-500 mb-3">
                    After paying, show your banking app's payment confirmation at the counter.
                    Canteen staff will verify the payment and record the bank reference number themselves.
                </p>

                <button type="submit"
                    class="w-full bg-blue-700 hover:bg-blue-800 text-white font-semibold py-3 rounded-xl transition">
                    I Have Paid — Notify Canteen
                </button>
                <p class="text-xs text-gray-400 mt-2 text-center">The canteen will check the bank record and mark your payment as paid.</p>
            </form>
        </div>

    </div>
</div>

@endsection