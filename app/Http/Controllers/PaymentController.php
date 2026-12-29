<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /**
     * index() — Show all payments (admin sees all, student sees their own)
     */
    public function index()
    {
        $payments = Auth::user()->role === 'admin'
            ? Payment::with(['order', 'user'])->latest()->paginate(10)
            : Payment::where('user_id', Auth::id())->latest()->paginate(10);

        $view = Auth::user()->role === 'admin'
            ? 'admin.payments.index'
            : 'student.payments.index';

        return view($view, compact('payments'));
    }

    /**
     * create() — Show the payment form for a specific order
     */
    public function create(Request $request)
    {
        // Only students start payments themselves; staff record/confirm them.
        if (Auth::user()->role !== 'student') {
            abort(403);
        }

        $order = Order::findOrFail($request->order_id);

        // Student can only pay for their own orders
        if ($order->user_id !== Auth::id()) {
            abort(403, 'You can only pay for your own orders.');
        }

        return view('student.payments.create', compact('order'));
    }

    /**
     * store() — Record a new payment for an order (cash or bank QR).
     * Both start as "pending". Staff mark them paid after receiving the money
     * or verifying the bank record. The bank reference number is recorded by
     * staff, never by the student.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'method'   => 'required|in:cash,qr',
        ]);

        $isCash = $validated['method'] === 'cash';

        $order = DB::transaction(function () use ($validated) {
            $order = Order::whereKey($validated['order_id'])->lockForUpdate()->firstOrFail();

            // Student can only pay for their own orders
            if ($order->user_id !== Auth::id()) {
                abort(403, 'You can only pay for your own orders.');
            }

            // A cancelled order cannot be paid
            if ($order->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'order_id' => 'A cancelled order cannot be paid.',
                ]);
            }

            // Block a second payment if one is already pending or paid
            $alreadyPaid = Payment::where('order_id', $order->id)
                ->whereIn('status', ['pending', 'paid'])
                ->exists();

            if ($alreadyPaid) {
                throw ValidationException::withMessages([
                    'order_id' => 'This order already has a payment.',
                ]);
            }

            // Money has not been received yet, so every new payment starts as pending.
            // Any transaction_id sent by the client is ignored on purpose.
            Payment::create([
                'order_id'       => $order->id,
                'user_id'        => $order->user_id,
                'amount'         => $order->total_amount,   // always from the order, never from the form
                'method'         => $validated['method'],
                'status'         => 'pending',
                'transaction_id' => null,
                'paid_at'        => null,
            ]);

            return $order;
        });

        $message = $isCash
            ? 'Order saved. Please pay Rs. ' . number_format($order->total_amount, 2) . ' in cash at the counter when you collect it.'
            : 'Payment submitted. The canteen will verify the bank record and mark it paid.';

        return redirect()->route('student.payments.index')->with('success', $message);
    }

    /**
     * show() — Show details of a single payment
     */
    public function show(Payment $payment)
    {
        // Student can only view their own payments
        if (Auth::user()->role === 'student' && $payment->user_id !== Auth::id()) {
            abort(403);
        }

        if (Auth::user()->role === 'admin') {
            $payment->load(['order.orderItems.menuItem', 'user']);

            return view('admin.payments.show', compact('payment'));
        }

        // Students see payment status on their order page.
        return redirect()->route('student.orders.show', $payment->order_id);
    }

    /**
     * edit() — Show form to edit a payment (admin only)
     */
    public function edit(Payment $payment)
    {
        if (Auth::user()->role !== 'admin') {
            abort(403);
        }

        return view('admin.payments.edit', compact('payment'));
    }

    /**
     * update() — Update payment status (admin only)
     */
    public function update(Request $request, Payment $payment)
    {
        if (Auth::user()->role !== 'admin') {
            abort(403);
        }

        if ($request->filled('transaction_id')) {
            $request->merge([
                'transaction_id' => trim((string) $request->input('transaction_id')),
            ]);
        }

        $validated = $request->validate([
            'status'         => 'required|in:pending,paid,failed',
            'transaction_id' => 'nullable|string|max:100|unique:payments,transaction_id,' . $payment->id,
        ]);

        DB::transaction(function () use ($payment, $validated) {
            $lockedPayment = Payment::with('order')->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $reference = $validated['transaction_id'] ?? $lockedPayment->transaction_id;

            if ($validated['status'] === 'paid' && $lockedPayment->method === 'qr' && blank($reference)) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Enter the bank reference number before marking a QR payment as paid.',
                ]);
            }

            if ($validated['status'] === 'paid' && $lockedPayment->order?->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'Cannot mark a payment as paid for a cancelled order.',
                ]);
            }

            $lockedPayment->update([
                'status'         => $validated['status'],
                'transaction_id' => filled($reference) ? $reference : $lockedPayment->transaction_id,
                'paid_at'        => $validated['status'] === 'paid'
                    ? ($lockedPayment->paid_at ?? now())
                    : null,
            ]);
        });

        return redirect()->route('admin.payments.show', $payment)
                         ->with('success', 'Payment status updated.');
    }

    /**
     * updateStatus() — Kitchen or admin confirms a pending payment.
     * Cash: money was handed over at the counter.
     * QR:   staff verified the bank record and enter the reference number.
     */
    public function updateStatus(Request $request, Payment $payment)
    {
        abort_unless(in_array(Auth::user()->role, ['admin', 'kitchen']), 403);

        if ($request->filled('transaction_id')) {
            $request->merge([
                'transaction_id' => trim((string) $request->input('transaction_id')),
            ]);
        }

        $validated = $request->validate([
            'status'         => 'required|in:paid,failed',
            'transaction_id' => 'nullable|string|max:100|unique:payments,transaction_id,' . $payment->id,
        ]);

        $lockedPayment = DB::transaction(function () use ($payment, $validated) {
            $lockedPayment = Payment::with('order')->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            // Only a pending payment can be confirmed or rejected
            if ($lockedPayment->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'This payment is already marked as ' . $lockedPayment->status . '.',
                ]);
            }

            $reference = $validated['transaction_id'] ?? $lockedPayment->transaction_id;

            if ($validated['status'] === 'paid' && $lockedPayment->method === 'qr' && blank($reference)) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Enter the bank reference number before marking this QR payment as paid.',
                ]);
            }

            if ($validated['status'] === 'paid' && $lockedPayment->order?->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'Cannot mark a payment as paid for a cancelled order.',
                ]);
            }

            $lockedPayment->update([
                'status'         => $validated['status'],
                'transaction_id' => filled($reference) ? $reference : $lockedPayment->transaction_id,
                'paid_at'        => $validated['status'] === 'paid' ? now() : null,
            ]);

            return $lockedPayment;
        });

        return back()->with('success', 'Payment for ' . ($lockedPayment->order->order_number ?? '') . ' marked as ' . $validated['status'] . '.');
    }

    /**
     * destroy() — Delete a payment record (admin only).
     * Paid payments are financial records and must never be deleted.
     */
    public function destroy(Payment $payment)
    {
        if (Auth::user()->role !== 'admin') {
            abort(403);
        }

        if ($payment->status === 'paid') {
            return redirect()->route('admin.payments.index')
                             ->with('error', 'Paid payments are financial records and cannot be deleted.');
        }

        $payment->delete();

        return redirect()->route('admin.payments.index')
                         ->with('success', 'Payment deleted successfully.');
    }
}