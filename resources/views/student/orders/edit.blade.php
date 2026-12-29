@extends('layouts.app')
@section('title', 'Edit Order')

@section('content')

<div class="mb-6">
    <a href="{{ route('student.orders.show', $order) }}" class="text-sm text-gray-400 hover:text-gray-600">← Back to Order</a>
    <h1 class="text-2xl font-bold text-gray-800 mt-2">Edit {{ $order->order_number }}</h1>
    <p class="text-sm text-gray-400 mt-1">You can change this order while it is still pending.</p>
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

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Order form --}}
    <div class="lg:col-span-2">
        <form method="POST" action="{{ route('student.orders.update', $order) }}" id="order-form" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h2 class="font-semibold text-gray-700 mb-4">Items</h2>

                {{-- Item rows (already filled with the current order) --}}
                <div id="items-container" class="space-y-3">
                    @forelse($order->orderItems as $i => $line)
                        <div class="item-row flex items-center gap-3">
                            <div class="searchable-select relative flex-1" data-index="{{ $i }}">
                                <input type="text"
                                    class="search-input w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-orange-400"
                                    placeholder="— Select item —" autocomplete="off"
                                    value="{{ $line->menuItem->name }}">
                                <input type="hidden" name="items[{{ $i }}][menu_item_id]" class="hidden-value"
                                    value="{{ $line->menu_item_id }}"
                                    data-price="{{ $line->menuItem->price }}">
                                <div class="dropdown-list absolute z-20 w-full bg-white border border-gray-200 rounded-lg mt-1 max-h-56 overflow-y-auto shadow-lg hidden"></div>
                            </div>
                            <input type="number" name="items[{{ $i }}][quantity]" min="1" max="{{ $line->menuItem->max_quantity ?? 20 }}" value="{{ $line->quantity }}"
                                class="w-20 px-3 py-2.5 border border-gray-300 rounded-lg text-sm text-center focus:outline-none focus:ring-2 focus:ring-orange-400 qty-input">
                            <button type="button" onclick="removeRow(this)"
                                class="text-red-400 hover:text-red-600 text-xl font-light leading-none px-2">×</button>
                        </div>
                    @empty
                        <div class="item-row flex items-center gap-3">
                            <div class="searchable-select relative flex-1" data-index="0">
                                <input type="text"
                                    class="search-input w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-orange-400"
                                    placeholder="— Select item —" autocomplete="off">
                                <input type="hidden" name="items[0][menu_item_id]" class="hidden-value" data-price="">
                                <div class="dropdown-list absolute z-20 w-full bg-white border border-gray-200 rounded-lg mt-1 max-h-56 overflow-y-auto shadow-lg hidden"></div>
                            </div>
                            <input type="number" name="items[0][quantity]" min="1" max="20" value="1"
                                class="w-20 px-3 py-2.5 border border-gray-300 rounded-lg text-sm text-center focus:outline-none focus:ring-2 focus:ring-orange-400 qty-input">
                            <button type="button" onclick="removeRow(this)"
                                class="text-red-400 hover:text-red-600 text-xl font-light leading-none px-2">×</button>
                        </div>
                    @endforelse
                </div>

                {{-- Add item button --}}
                <button type="button" onclick="addRow()"
                    class="mt-4 text-sm text-orange-500 hover:text-orange-600 font-medium">
                    + Add another item
                </button>
            </div>

            {{-- Phone number --}}
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Phone number</label>
                <input type="tel" name="phone" value="{{ old('phone', $order->phone) }}" placeholder="e.g. 98XXXXXXXX"
                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400">
                @error('phone')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Special note --}}
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Special note</label>
                <textarea name="note" rows="3" placeholder="e.g. No onion, extra spicy..."
                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 resize-none">{{ old('note', $order->note) }}</textarea>
            </div>

            {{-- Cancel + Save --}}
            <div class="flex items-center gap-3">
                <a href="{{ route('student.orders.show', $order) }}"
                   onclick="return confirm('Discard your changes?');"
                   class="flex-1 text-center bg-white hover:bg-gray-50 text-gray-600 font-semibold py-3 rounded-xl border border-gray-300 transition">
                    Cancel
                </a>
                <button type="submit"
                    class="flex-1 bg-orange-500 hover:bg-orange-600 text-white font-semibold py-3 rounded-xl transition">
                    ✅ Save Changes
                </button>
            </div>
        </form>
    </div>

    {{-- Live order summary --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 h-fit sticky top-6">
        <h2 class="font-semibold text-gray-700 mb-4">Order Summary</h2>
        <div id="summary-lines" class="space-y-2 text-sm text-gray-600">
            <p class="text-gray-400 text-xs">Select items to see summary...</p>
        </div>
        <div class="mt-4 pt-4 border-t border-gray-100 flex items-center justify-between">
            <span class="font-semibold text-gray-700">Total</span>
            <span id="summary-total" class="font-bold text-orange-600 text-lg">Rs. 0.00</span>
        </div>
    </div>

</div>

<script>
let rowIndex = {{ max($order->orderItems->count(), 1) }};

// Used when the kitchen has not set a limit for an item.
const DEFAULT_MAX_QTY = 20;

const menuItems = @json($menuItems->map(fn($i) => [
    'id'    => $i->id,
    'name'  => $i->name,
    'price' => (float) $i->price,
    'max'   => (int) ($i->max_quantity ?? 20),
]));

// Highest quantity allowed for one menu item.
function maxFor(id) {
    const item = menuItems.find(i => String(i.id) === String(id));
    return item ? item.max : DEFAULT_MAX_QTY;
}

function addRow() {
    const container = document.getElementById('items-container');
    const div = document.createElement('div');
    div.className = 'item-row flex items-center gap-3';
    div.innerHTML = `
        <div class="searchable-select relative flex-1" data-index="${rowIndex}">
            <input type="text"
                class="search-input w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-orange-400"
                placeholder="— Select item —" autocomplete="off">
            <input type="hidden" name="items[${rowIndex}][menu_item_id]" class="hidden-value" data-price="">
            <div class="dropdown-list absolute z-20 w-full bg-white border border-gray-200 rounded-lg mt-1 max-h-56 overflow-y-auto shadow-lg hidden"></div>
        </div>
        <input type="number" name="items[${rowIndex}][quantity]" min="1" max="${DEFAULT_MAX_QTY}" value="1"
            class="w-20 px-3 py-2.5 border border-gray-300 rounded-lg text-sm text-center focus:outline-none focus:ring-2 focus:ring-orange-400 qty-input">
        <button type="button" onclick="removeRow(this)"
            class="text-red-400 hover:text-red-600 text-xl font-light leading-none px-2">×</button>
    `;
    container.appendChild(div);
    rowIndex++;
    initSearchableSelect(div.querySelector('.searchable-select'));
    bindQtyEvents();
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.item-row');
    if (rows.length > 1) {
        btn.closest('.item-row').remove();
        updateSummary();
    }
}

function renderDropdown(wrapper, filter = '') {
    const list = wrapper.querySelector('.dropdown-list');
    const term = filter.trim().toLowerCase();
    const matches = menuItems.filter(i => i.name.toLowerCase().includes(term));

    list.textContent = '';

    if (matches.length) {
        matches.forEach(i => {
            const option = document.createElement('div');
            option.className = 'dropdown-item px-4 py-2.5 text-sm text-gray-700 hover:bg-orange-50 cursor-pointer flex justify-between';
            option.dataset.id = String(i.id);
            option.dataset.name = i.name;
            option.dataset.price = String(i.price);

            const nameSpan = document.createElement('span');
            nameSpan.textContent = i.name;

            const priceSpan = document.createElement('span');
            priceSpan.className = 'text-gray-400';
            priceSpan.textContent = 'Rs. ' + Number(i.price).toFixed(2);

            option.appendChild(nameSpan);
            option.appendChild(priceSpan);
            list.appendChild(option);
        });
    } else {
        const empty = document.createElement('div');
        empty.className = 'px-4 py-2.5 text-sm text-gray-400';
        empty.textContent = `No items match "${filter}"`;
        list.appendChild(empty);
    }

    list.classList.remove('hidden');
}

function initSearchableSelect(wrapper) {
    const input  = wrapper.querySelector('.search-input');
    const hidden = wrapper.querySelector('.hidden-value');
    const list   = wrapper.querySelector('.dropdown-list');
    const row    = wrapper.closest('.item-row');

    input.addEventListener('focus', () => renderDropdown(wrapper, input.value));
    input.addEventListener('input', () => {
        // typing again clears any previously selected value until a new pick is made
        hidden.value = '';
        hidden.dataset.price = '';
        renderDropdown(wrapper, input.value);
        updateSummary();
    });

    list.addEventListener('click', (e) => {
        const item = e.target.closest('.dropdown-item');
        if (!item || !item.dataset.id) return;
        input.value = item.dataset.name;
        hidden.value = item.dataset.id;
        hidden.dataset.price = item.dataset.price;
        list.classList.add('hidden');

        // Apply this item's quantity limit to the row
        const qty = row.querySelector('.qty-input');
        qty.max = maxFor(item.dataset.id);
        clampQty(qty);
        updateSummary();
    });

    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            list.classList.add('hidden');
        }
    });
}

// Keep a quantity inside the limit for the item chosen in that row.
function clampQty(el) {
    const row = el.closest('.item-row');
    const id  = row.querySelector('.hidden-value').value;
    const max = id ? maxFor(id) : DEFAULT_MAX_QTY;
    el.max = max;

    const q = parseInt(el.value);
    if (isNaN(q) || q < 1) return;           // let the user finish typing
    if (q > max) el.value = max;
}

function updateSummary() {
    const rows = document.querySelectorAll('.item-row');
    const summaryLines = document.getElementById('summary-lines');
    let total = 0;
    let count = 0;

    summaryLines.textContent = '';

    rows.forEach(row => {
        const hidden = row.querySelector('.hidden-value');
        const input  = row.querySelector('.search-input');
        const qty    = parseInt(row.querySelector('.qty-input').value) || 0;

        if (hidden && hidden.value && hidden.dataset.price !== '') {
            const price    = parseFloat(hidden.dataset.price);
            const subtotal = price * qty;
            total += subtotal;
            count++;

            const line = document.createElement('div');
            line.className = 'flex justify-between';

            const label = document.createElement('span');
            label.textContent = `${input.value} ×${qty}`;

            const amount = document.createElement('span');
            amount.textContent = 'Rs. ' + subtotal.toFixed(2);

            line.appendChild(label);
            line.appendChild(amount);
            summaryLines.appendChild(line);
        }
    });

    if (count === 0) {
        const placeholder = document.createElement('p');
        placeholder.className = 'text-gray-400 text-xs';
        placeholder.textContent = 'Select items to see summary...';
        summaryLines.appendChild(placeholder);
    }

    document.getElementById('summary-total').textContent = 'Rs. ' + total.toFixed(2);
}

function bindQtyEvents() {
    document.querySelectorAll('.qty-input').forEach(el => {
        el.onchange = () => { clampQty(el); if (!el.value || parseInt(el.value) < 1) el.value = 1; updateSummary(); };
        el.oninput  = () => { clampQty(el); updateSummary(); };
    });
}

// Ask the student to confirm before the changes are saved.
document.getElementById('order-form').addEventListener('submit', function (e) {
    const rows = document.querySelectorAll('.item-row');
    let lines = [];
    let total = 0;

    rows.forEach(row => {
        const hidden = row.querySelector('.hidden-value');
        const input  = row.querySelector('.search-input');
        const qty    = parseInt(row.querySelector('.qty-input').value) || 1;

        if (hidden && hidden.value && hidden.dataset.price !== '') {
            const subtotal = parseFloat(hidden.dataset.price) * qty;
            total += subtotal;
            lines.push(input.value + ' × ' + qty + '  =  Rs. ' + subtotal.toFixed(2));
        }
    });

    if (lines.length === 0) {
        e.preventDefault();
        alert('Please select at least one item to order.');
        return;
    }

    const message = 'Please confirm your changes:\n\n' + lines.join('\n') +
                    '\n\nTotal: Rs. ' + total.toFixed(2) + '\n\nSave these changes?';

    if (!confirm(message)) {
        e.preventDefault();
    }
});

// Init the rows that ship with the page
document.querySelectorAll('.searchable-select').forEach(initSearchableSelect);
bindQtyEvents();
updateSummary();
</script>

@endsection