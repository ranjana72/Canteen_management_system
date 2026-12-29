<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * Daily Report — today's orders broken down by status, with totals
     * Route: GET /kitchen/reports/daily
     */
    public function daily(Request $request)
    {
        $validated = $request->validate([
            'date' => 'nullable|date',
        ]);

        $date = !empty($validated['date'])
            ? \Carbon\Carbon::parse($validated['date'])
            : today();

        $orders = Order::with(['orderItems.menuItem', 'user'])
                       ->whereDate('created_at', $date)
                       ->latest()
                       ->get();

        $activeOrders = $orders->where('status', '!=', 'cancelled');
        $totalOrders  = $orders->count();
        $totalRevenue = $activeOrders->sum('total_amount');

        $statusBreakdown = $orders->groupBy('status')->map->count();

        $itemsSold = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereDate('orders.created_at', $date)
            ->where('orders.status', '!=', 'cancelled')
            ->select('menu_items.name', DB::raw('SUM(order_items.quantity) as total_qty'), DB::raw('SUM(order_items.subtotal) as total_revenue'))
            ->groupBy('menu_items.name')
            ->orderByDesc('total_qty')
            ->get();

        return view('kitchen.reports.daily', compact(
            'date',
            'orders',
            'totalOrders',
            'totalRevenue',
            'statusBreakdown',
            'itemsSold'
        ));
    }

    /**
     * Sales Report — revenue over a date range, grouped by day
     * Route: GET /kitchen/reports/sales
     */
    public function sales(Request $request)
    {
        $validated = $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date|after_or_equal:from',
        ]);

        $from = !empty($validated['from'])
            ? \Carbon\Carbon::parse($validated['from'])
            : today()->subDays(6);

        $to = !empty($validated['to'])
            ? \Carbon\Carbon::parse($validated['to'])
            : today();

        if ($from->diffInDays($to) > 366) {
            return back()->withErrors(['to' => 'Date range cannot exceed 366 days.']);
        }

        $dailySales = Order::whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where('status', '!=', 'cancelled')
            ->select(DB::raw('DATE(created_at) as day'), DB::raw('SUM(total_amount) as revenue'), DB::raw('COUNT(*) as order_count'))
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $totalRevenue = $dailySales->sum('revenue');
        $totalOrders  = $dailySales->sum('order_count');

        $paidTotal = Payment::whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where('status', 'paid')
            ->sum('amount');

        return view('kitchen.reports.sales', compact(
            'from',
            'to',
            'dailySales',
            'totalRevenue',
            'totalOrders',
            'paidTotal'
        ));
    }

    /**
     * Items Report — every menu item's sales performance over a date range
     * Route: GET /kitchen/reports/items
     */
    public function items(Request $request)
    {
        $validated = $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date|after_or_equal:from',
            'sort' => 'nullable|in:qty,revenue,name',
        ]);

        $from = !empty($validated['from'])
            ? \Carbon\Carbon::parse($validated['from'])
            : today()->subDays(29);

        $to = !empty($validated['to'])
            ? \Carbon\Carbon::parse($validated['to'])
            : today();

        if ($from->diffInDays($to) > 366) {
            return back()->withErrors(['to' => 'Date range cannot exceed 366 days.']);
        }

        $sort = $validated['sort'] ?? 'qty';

        $query = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereBetween('orders.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'menu_items.id',
                'menu_items.name',
                DB::raw('SUM(order_items.quantity) as total_qty'),
                DB::raw('SUM(order_items.subtotal) as total_revenue'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as order_count')
            )
            ->groupBy('menu_items.id', 'menu_items.name');

        switch ($sort) {
            case 'revenue':
                $query->orderByDesc('total_revenue');
                break;
            case 'name':
                $query->orderBy('menu_items.name');
                break;
            default:
                $query->orderByDesc('total_qty');
                break;
        }

        $items = $query->get();

        $totalQty     = $items->sum('total_qty');
        $totalRevenue = $items->sum('total_revenue');
        $totalItems   = $items->count();

        return view('kitchen.reports.items', compact(
            'from',
            'to',
            'sort',
            'items',
            'totalQty',
            'totalRevenue',
            'totalItems'
        ));
    }
}