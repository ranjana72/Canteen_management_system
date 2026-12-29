<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Feedback;
use App\Models\MenuItem;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KitchenController extends Controller
{
    /**
     * Kitchen dashboard — stat cards + active orders + ratings + feedback + popular items + low stock
     * Route: GET /kitchen/dashboard
     */
    public function dashboard()
    {
        // ---------------------------------------------------
        // Active orders (pending + confirmed + ready), newest first
        // ---------------------------------------------------
        $activeOrders = Order::with(['orderItems.menuItem', 'user'])
                             ->whereIn('status', ['pending', 'confirmed', 'ready'])
                             ->latest()
                             ->paginate(8);

        $pendingCount   = Order::where('status', 'pending')->count();
        $preparingCount = Order::where('status', 'confirmed')->count();
        $readyCount     = Order::where('status', 'ready')->count();
        $activeCount    = $pendingCount + $preparingCount + $readyCount;

        // ---------------------------------------------------
        // Today's sales — sum of non-cancelled orders placed today
        // ---------------------------------------------------
        $todaysOrders = Order::whereDate('created_at', today())
                             ->where('status', '!=', 'cancelled')
                             ->get();
        $todaysSales  = $todaysOrders->sum('total_amount');
        $todaysCount  = $todaysOrders->count();

        // ---------------------------------------------------
        // Average prep time — time between order creation and ready_at, today only
        // ---------------------------------------------------
        $avgPrepSeconds = Order::whereDate('created_at', today())
                               ->whereNotNull('ready_at')
                               ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, created_at, ready_at)) as avg_seconds')
                               ->value('avg_seconds');

        $avgPrepMinutes = $avgPrepSeconds ? round($avgPrepSeconds / 60) : 0;

        // ---------------------------------------------------
        // Ratings summary
        // ---------------------------------------------------
        $avgRating     = round(Feedback::avg('rating') ?? 0, 1);
        $totalRatings  = Feedback::count();

        $recentFeedback = Feedback::with(['user', 'menuItem'])
                                  ->latest()
                                  ->take(3)
                                  ->get();

        // ---------------------------------------------------
        // Popular items today — most ordered items today, by quantity
        // ---------------------------------------------------
        $popularItems = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereDate('orders.created_at', today())
            ->where('orders.status', '!=', 'cancelled')
            ->select('menu_items.name', DB::raw('SUM(order_items.quantity) as total_qty'))
            ->groupBy('menu_items.name')
            ->orderByDesc('total_qty')
            ->take(5)
            ->get();

        // ---------------------------------------------------
        // Low stock alert — items with stock <= 5 (includes out of stock)
        // ---------------------------------------------------
        $lowStockItems = MenuItem::where('stock', '<=', 5)
                                 ->orderBy('stock')
                                 ->take(5)
                                 ->get();

        // View file is named Dashboard.blade.php — keep exact case so it also
        // resolves on case-sensitive Linux servers.
        return view('kitchen.Dashboard', compact(
            'activeOrders',
            'pendingCount',
            'preparingCount',
            'readyCount',
            'activeCount',
            'todaysSales',
            'todaysCount',
            'avgPrepMinutes',
            'avgRating',
            'totalRatings',
            'recentFeedback',
            'popularItems',
            'lowStockItems'
        ));
    }

    /**
     * All active orders — paginated table view
     * Route: GET /kitchen/orders
     */
    public function orders()
    {
        $orders = Order::with(['orderItems.menuItem', 'user'])
                       ->whereIn('status', ['pending', 'confirmed', 'ready'])
                       ->latest()
                       ->paginate(20);

        return view('kitchen.orders.index', compact('orders'));
    }

    /**
     * Accept order — mark as confirmed (kitchen is preparing)
     * Route: PATCH /kitchen/orders/{order}/confirm
     */
    public function confirm(Order $order)
    {
        $updated = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== 'pending') {
                return false;
            }

            $lockedOrder->update(['status' => 'confirmed']);
            return true;
        });

        if (!$updated) {
            return back()->with('error', "Order {$order->order_number} can only be accepted while pending.");
        }

        return back()->with('success', "Order {$order->order_number} accepted — now preparing.");
    }

    /**
     * Mark order as ready — food is prepared, and the student gets a
     * personal notification in their bell icon.
     * Route: PATCH /kitchen/orders/{order}/ready
     */
    public function markReady(Order $order)
    {
        $result = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            // Already ready? Don't send the same notification twice.
            if ($lockedOrder->status === 'ready') {
                return 'already_ready';
            }

            if ($lockedOrder->status !== 'confirmed') {
                return 'invalid';
            }

            $lockedOrder->update([
                'status'   => 'ready',
                'ready_at' => now(),
            ]);

            Notification::create([
                'created_by' => auth()->id(),          // the kitchen user who clicked Ready
                'user_id'    => $lockedOrder->user_id, // only this student will see it
                'order_id'   => $lockedOrder->id,
                'title'      => 'Your food is ready!',
                'message'    => "Your order {$lockedOrder->order_number} is ready. Please collect it from the counter.",
                'is_active'  => true,
            ]);

            return 'ok';
        });

        if ($result === 'already_ready') {
            return back()->with('success', "Order {$order->order_number} is already marked ready.");
        }

        if ($result === 'invalid') {
            return back()->with('error', "Order {$order->order_number} must be confirmed before marking ready.");
        }

        return back()->with('success', "Order {$order->order_number} is ready for pickup! Student notified.");
    }

    /**
     * Mark order as delivered — student has picked it up
     * Route: PATCH /kitchen/orders/{order}/delivered
     */
    public function markDelivered(Order $order)
    {
        $updated = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== 'ready') {
                return false;
            }

            $lockedOrder->update([
                'status' => 'delivered',
            ]);

            return true;
        });

        if (!$updated) {
            return back()->with('error', "Order {$order->order_number} must be ready before marking delivered.");
        }

        return back()->with('success', "Order {$order->order_number} marked as delivered.");
    }

    /**
     * View all payments — kitchen checks if student has paid
     * Route: GET /kitchen/payments
     */
    public function payments()
    {
        $payments = Payment::with(['order', 'user'])
                           ->latest()
                           ->paginate(20);

        return view('kitchen.payments.index', compact('payments'));
    }

    /**
     * View a single payment detail
     * Route: GET /kitchen/payments/{payment}
     */
    public function showPayment(Payment $payment)
    {
        $payment->load(['order.orderItems.menuItem', 'user']);

        return view('kitchen.payments.show', compact('payment'));
    }
}