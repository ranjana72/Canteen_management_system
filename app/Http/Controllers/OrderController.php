<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /**
     * index() — Student sees their own orders, Admin sees all orders
     */
    public function index()
    {
        if (auth()->user()->role === 'admin') {
            $orders = Order::with(['user', 'orderItems.menuItem'])
                           ->latest()
                           ->paginate(20);

            return view('admin.orders.index', compact('orders'));
        }

        // Student: only their own orders
        $orders = auth()->user()->orders()
                        ->with('orderItems.menuItem')
                        ->latest()
                        ->paginate(10);

        return view('student.orders.index', compact('orders'));
    }

    /**
     * create() — Show the "Place Order" form (student only).
     * If the student clicked "Order" on a menu card, ?item=ID pre-selects that item.
     */
    public function create(Request $request)
    {
        $menuItems = MenuItem::where('is_available', true)
            ->where('stock', '>', 0)
            ->get();

        // Only pre-select an item that is really available
        $selectedItem = $request->filled('item')
            ? $menuItems->firstWhere('id', (int) $request->query('item'))
            : null;

        return view('student.orders.create', compact('menuItems', 'selectedItem'));
    }

    /**
     * store() — Save a new order with its items
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items'                  => 'required|array|min:1',
            'items.*.menu_item_id'   => 'nullable|exists:menu_items,id',
            'items.*.quantity'       => 'nullable|integer|min:1|max:20',
            'note'                   => 'nullable|string|max:500',
            'phone'                  => 'nullable|string|max:20',
        ], [
            'items.*.quantity.max' => 'You can order at most 20 of one item.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
        ]);

        // Aggregate duplicate menu_item_id rows so per-item limits cannot be bypassed
        $quantitiesByItem = collect($validated['items'])
            ->filter(fn ($row) => !empty($row['menu_item_id']))
            ->groupBy(fn ($row) => (int) $row['menu_item_id'])
            ->map(fn ($rows) => $rows->sum(fn ($row) => (int) ($row['quantity'] ?? 1)));

        if ($quantitiesByItem->isEmpty()) {
            return back()
                ->withInput()
                ->with('error', 'Please select at least one item to order.');
        }

        $order = DB::transaction(function () use ($validated, $quantitiesByItem) {
            $menuItems = $this->lockMenuItems($quantitiesByItem->keys()->all());

            // Validate price, availability and stock while the menu rows are locked
            // (never trust client-side totals or stock).
            [$total, $lineItems] = $this->buildValidatedLineItems($quantitiesByItem->all(), $menuItems);

            // Temporary unique placeholder avoids order_number race conditions
            $order = Order::create([
                'user_id'      => auth()->id(),
                'order_number' => 'TMP-' . Str::random(12),
                'status'       => 'pending',
                'total_amount' => $total,
                'note'         => $validated['note'] ?? null,
                'phone'        => $validated['phone'] ?? null,
            ]);

            $order->update([
                'order_number' => 'ORD-' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT),
            ]);

            foreach ($lineItems as $line) {
                $order->orderItems()->create($line);
            }

            // Reserve stock as soon as the order is placed.
            $this->adjustStock($menuItems, $quantitiesByItem->all(), -1);

            return $order;
        });

        return redirect()
            ->route('student.orders.show', $order)
            ->with('success', "Order {$order->order_number} placed successfully!");
    }

    /**
     * show() — View a single order's details
     */
    public function show(Order $order)
    {
        if (auth()->user()->role !== 'admin') {
            abort_unless($order->user_id === auth()->id(), 403);
        }

        $order->load(['orderItems.menuItem', 'user', 'payments']);

        if (auth()->user()->role === 'admin') {
            return view('admin.orders.show', compact('order'));
        }

        return view('student.orders.show', compact('order'));
    }

    /**
     * update() — Admin updates an order (e.g. status correction)
     */
    public function update(Request $request, Order $order)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,ready,delivered,cancelled',
        ]);

        DB::transaction(function () use ($order, $validated) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $oldStatus   = $lockedOrder->status;
            $newStatus   = $validated['status'];

            if ($oldStatus === $newStatus) {
                return;
            }

            if ($newStatus === 'cancelled') {
                // Cancelling returns reserved stock to the menu.
                $quantities = $this->quantitiesForOrder($lockedOrder);
                $menuItems  = $this->lockMenuItems(array_keys($quantities));

                $lockedOrder->update(['status' => 'cancelled']);
                $this->adjustStock($menuItems, $quantities, +1);

                return;
            }

            if ($oldStatus === 'cancelled') {
                // Reopening a cancelled order must reserve stock again.
                $quantities = $this->quantitiesForOrder($lockedOrder);
                $menuItems  = $this->lockMenuItems(array_keys($quantities));

                foreach ($quantities as $menuItemId => $quantity) {
                    $menuItem = $menuItems->get((int) $menuItemId);

                    if (!$menuItem || !$menuItem->is_available) {
                        throw ValidationException::withMessages([
                            'status' => ($menuItem->name ?? 'An item') . ' is currently unavailable; cannot reopen this cancelled order.',
                        ]);
                    }

                    if ($menuItem->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'status' => "Only {$menuItem->stock} of {$menuItem->name} left in stock; cannot reopen this cancelled order.",
                        ]);
                    }
                }

                $this->adjustStock($menuItems, $quantities, -1);
            }

            $lockedOrder->update(['status' => $newStatus]);
        });

        return back()->with('success', "Order {$order->order_number} updated.");
    }

    /**
     * edit() — Student edits their own order (only while it's still pending and unpaid)
     */
    public function edit(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);
        abort_unless($order->status === 'pending', 403, 'This order can no longer be edited.');

        if ($order->payments()->whereIn('status', ['pending', 'paid'])->exists()) {
            return redirect()
                ->route('student.orders.show', $order)
                ->with('error', 'This order cannot be edited after a payment has been submitted.');
        }

        $order->load('orderItems.menuItem');

        // Keep the current order's own items selectable even if their stock is
        // currently 0 because this order is holding the last units.
        $currentItemIds = $order->orderItems->pluck('menu_item_id')->filter()->unique()->all();

        $menuItems = MenuItem::where('is_available', true)
            ->where(function ($query) use ($currentItemIds) {
                $query->where('stock', '>', 0)->orWhereIn('id', $currentItemIds);
            })
            ->get();

        return view('student.orders.edit', compact('order', 'menuItems'));
    }

    /**
     * studentUpdate() — Student saves changes to their own pending order
     */
    public function studentUpdate(Request $request, Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);
        abort_unless($order->status === 'pending', 403, 'This order can no longer be edited.');

        $validated = $request->validate([
            'items'                  => 'required|array|min:1',
            'items.*.menu_item_id'   => 'nullable|exists:menu_items,id',
            'items.*.quantity'       => 'nullable|integer|min:1|max:20',
            'note'                   => 'nullable|string|max:500',
            'phone'                  => 'nullable|string|max:20',
        ], [
            'items.*.quantity.max' => 'You can order at most 20 of one item.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
        ]);

        $quantitiesByItem = collect($validated['items'])
            ->filter(fn ($row) => !empty($row['menu_item_id']))
            ->groupBy(fn ($row) => (int) $row['menu_item_id'])
            ->map(fn ($rows) => $rows->sum(fn ($row) => (int) ($row['quantity'] ?? 1)));

        if ($quantitiesByItem->isEmpty()) {
            return back()
                ->withInput()
                ->with('error', 'Please select at least one item to order.');
        }

        DB::transaction(function () use ($order, $validated, $quantitiesByItem) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOrder->status === 'pending', 403, 'This order can no longer be edited.');

            if ($lockedOrder->payments()->whereIn('status', ['pending', 'paid'])->exists()) {
                throw ValidationException::withMessages([
                    'items' => 'This order cannot be edited after a payment has been submitted.',
                ]);
            }

            $oldQuantities = $this->quantitiesForOrder($lockedOrder);
            $newQuantities = $quantitiesByItem->all();

            $menuItems = $this->lockMenuItems(array_merge(
                array_keys($oldQuantities),
                array_keys($newQuantities)
            ));

            // Return this order's reserved quantities first so they count as
            // available when validating the new set. If validation fails the
            // whole transaction rolls back.
            $this->adjustStock($menuItems, $oldQuantities, +1);
            [$total, $lineItems] = $this->buildValidatedLineItems($newQuantities, $menuItems);
            $this->adjustStock($menuItems, $newQuantities, -1);

            $lockedOrder->update([
                'total_amount' => $total,
                'note'         => $validated['note'] ?? null,
                'phone'        => $validated['phone'] ?? null,
            ]);

            // Replace all line items atomically with the new set
            $lockedOrder->orderItems()->delete();
            foreach ($lineItems as $line) {
                $lockedOrder->orderItems()->create($line);
            }
        });

        return redirect()
            ->route('student.orders.show', $order)
            ->with('success', "Order {$order->order_number} updated successfully!");
    }

    /**
     * cancel() — Student cancels their own order (only while it's still pending)
     */
    public function cancel(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);

        DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOrder->status === 'pending', 403, 'This order can no longer be cancelled.');

            if ($lockedOrder->payments()->where('status', 'paid')->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'A paid order cannot be cancelled.',
                ]);
            }

            $quantities = $this->quantitiesForOrder($lockedOrder);
            $menuItems  = $this->lockMenuItems(array_keys($quantities));

            $lockedOrder->update(['status' => 'cancelled']);

            // Reject any pending payments so staff cannot confirm payment for a cancelled order
            $lockedOrder->payments()
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            // Put the reserved items back into stock.
            $this->adjustStock($menuItems, $quantities, +1);
        });

        return redirect()
            ->route('student.orders.index')
            ->with('success', "Order {$order->order_number} was cancelled.");
    }

    /**
     * Lock menu item rows in a consistent order (ascending id) to avoid deadlocks.
     *
     * @param  array<int, int|string>  $ids
     * @return Collection<int, MenuItem>
     */
    private function lockMenuItems(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if (empty($ids)) {
            return new Collection();
        }

        return MenuItem::whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Summed quantities per menu item currently held by an order.
     *
     * @return array<int, int>
     */
    private function quantitiesForOrder(Order $order): array
    {
        return $order->orderItems()
            ->selectRaw('menu_item_id, SUM(quantity) as total_quantity')
            ->groupBy('menu_item_id')
            ->pluck('total_quantity', 'menu_item_id')
            ->map(fn ($quantity) => (int) $quantity)
            ->all();
    }

    /**
     * Add or subtract reserved quantities on the locked menu item models.
     *
     * @param  Collection<int, MenuItem>  $menuItems
     * @param  array<int, int>  $quantitiesByItem
     */
    private function adjustStock(Collection $menuItems, array $quantitiesByItem, int $direction): void
    {
        foreach ($quantitiesByItem as $menuItemId => $quantity) {
            $menuItem = $menuItems->get((int) $menuItemId);

            if (!$menuItem) {
                continue;
            }

            $menuItem->stock = max(0, $menuItem->stock + ($direction * (int) $quantity));
            $menuItem->save();
        }
    }

    /**
     * Build validated order line items and total from locked menu records.
     *
     * @param  array<int, int>  $quantitiesByItem
     * @param  Collection<int, MenuItem>  $menuItems
     * @return array{0: float|int, 1: array<int, array<string, mixed>>}
     */
    private function buildValidatedLineItems(array $quantitiesByItem, Collection $menuItems): array
    {
        $total = 0;
        $lineItems = [];

        foreach ($quantitiesByItem as $menuItemId => $quantity) {
            $menuItem = $menuItems->get((int) $menuItemId);

            if (!$menuItem || !$menuItem->is_available) {
                throw ValidationException::withMessages([
                    'items' => ($menuItem->name ?? 'Selected item') . ' is currently unavailable.',
                ]);
            }

            if ($menuItem->stock <= 0) {
                throw ValidationException::withMessages([
                    'items' => "{$menuItem->name} is out of stock.",
                ]);
            }

            if ($menuItem->stock < $quantity) {
                throw ValidationException::withMessages([
                    'items' => "Only {$menuItem->stock} of {$menuItem->name} left in stock.",
                ]);
            }

            $maxAllowed = $menuItem->max_quantity ?? 20;
            if ($quantity < 1 || $quantity > $maxAllowed) {
                throw ValidationException::withMessages([
                    'items' => "You can order at most {$maxAllowed} of {$menuItem->name}.",
                ]);
            }

            $subtotal = $menuItem->price * $quantity;
            $total   += $subtotal;

            $lineItems[] = [
                'menu_item_id' => $menuItem->id,
                'quantity'     => $quantity,
                'unit_price'   => $menuItem->price, // price at time of order
                'subtotal'     => $subtotal,
            ];
        }

        return [$total, $lineItems];
    }
}