<?php

namespace App\Services;

use App\Models\Order;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    protected PricingService $pricingService;
    protected PromoService $promoService;

    public function __construct(PricingService $pricingService, PromoService $promoService)
    {
        $this->pricingService = $pricingService;
        $this->promoService = $promoService;
    }

    /**
     * Cek idempotency key. Kembalikan order jika sudah ada.
     */
    public function findByIdempotencyKey(?string $key): ?Order
    {
        if (empty($key)) {
            return null;
        }

        return Order::where('idempotency_key', $key)->first();
    }

    /**
     * Buat pesanan baru dengan kalkulasi harga server-side.
     *
     * @param array $data Data yang sudah divalidasi dari CreateOrderRequest
     * @return Order
     * @throws \Exception
     */
    public function createOrder(array $data): Order
    {
        $deliveryType = $data['delivery_type'] ?? Order::TYPE_DINE_IN;
        $table = $deliveryType === Order::TYPE_TAKE_AWAY
            ? null
            : Table::where('code', $data['table_code'])->firstOrFail();

        $subtotal = 0;
        $orderItems = [];

        // Kalkulasi harga setiap item (authoritative, server-side)
        foreach ($data['items'] as $itemData) {
            $menuItem = MenuItem::find((int) $itemData['menu_item_id']);

            if (!$menuItem) {
                throw ValidationException::withMessages([
                    'items' => 'Menu tidak ditemukan.',
                ]);
            }

            $quantity = (int) $itemData['quantity'];

            if (!$menuItem->is_available) {
                throw ValidationException::withMessages([
                    'items' => "Menu \"{$menuItem->name}\" sedang nonaktif.",
                ]);
            }

            if ($menuItem->stock < $quantity) {
                throw ValidationException::withMessages([
                    'items' => "Stok \"{$menuItem->name}\" tidak cukup (sisa {$menuItem->stock}).",
                ]);
            }

            $portionId = isset($itemData['portion_id']) ? (int) $itemData['portion_id'] : null;
            $addonIds = array_map('intval', $itemData['addon_ids'] ?? []);

            // Gunakan PricingService untuk kalkulasi
            $pricing = $this->pricingService->calculateUnitPrice($menuItem, $portionId, $addonIds);
            $lineTotal = $this->pricingService->calculateLineTotal($pricing['unit_price'], $quantity);
            $subtotal += $lineTotal;

            $orderItems[] = [
                'menu_item_id' => $menuItem->id,
                'menu_portion_id' => $portionId,
                'spice_level_id' => isset($itemData['spice_level_id']) ? (int) $itemData['spice_level_id'] : null,
                'quantity' => $quantity,
                'unit_price' => $pricing['unit_price'],
                'line_total' => $lineTotal,
                'addons' => $pricing['addons_detail'],
            ];
        }

        // Hitung diskon dari promo
        $discount = 0;
        $promoCode = $data['promo_code'] ?? null;
        if ($promoCode) {
            $promoResult = $this->promoService->validateAndCalculate($promoCode, $subtotal);
            if ($promoResult['valid']) {
                $discount = $promoResult['discount'];
            }
        }

        // Hitung ringkasan biaya via PricingService
        $summary = $this->pricingService->calculateOrderSummary($subtotal, $discount);

        $this->reserveStock($orderItems);

        try {
            $order = Order::create([
                'order_number' => $this->generateOrderNumber($summary['total']),
                'table_id' => $table?->id,
                'shift_id' => Shift::current()?->id,
                'customer_name' => $data['customer_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'subtotal' => $summary['subtotal'],
                'service_fee' => $summary['service_fee'],
                'tax' => $summary['tax'],
                'discount' => $summary['discount'],
                'total' => $summary['total'],
                'promo_code' => $promoCode,
                'delivery_type' => $deliveryType,
                'payment_status' => 'pending',
                'preparation_status' => 'received',
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            // Buat order items dan addons
            foreach ($orderItems as $itemData) {
                $addonsData = $itemData['addons'];
                unset($itemData['addons']);

                $orderItem = $order->items()->create($itemData);

                foreach ($addonsData as $addon) {
                    $orderItem->addons()->create($addon);
                }
            }
        } catch (\Throwable $e) {
            $this->releaseStock($orderItems);
            throw $e;
        }

        return $order;
    }

    /**
     * Potong stok secara atomik per menu: update hanya berhasil bila stok masih
     * cukup, sehingga dua pesanan bersamaan tidak bisa oversell. MongoDB lokal
     * (standalone) tidak mendukung transaksi, jadi bila satu menu gagal, stok
     * menu yang sudah terpotong dikembalikan.
     *
     * @throws ValidationException
     */
    private function reserveStock(array $orderItems): void
    {
        $reserved = [];

        foreach ($orderItems as $orderItem) {
            $updated = MenuItem::where('id', $orderItem['menu_item_id'])
                ->where('stock', '>=', $orderItem['quantity'])
                ->decrement('stock', $orderItem['quantity']);

            if (!$updated) {
                $this->releaseStock($reserved);
                $menuItem = MenuItem::find($orderItem['menu_item_id']);

                throw ValidationException::withMessages([
                    'items' => "Stok \"{$menuItem?->name}\" tidak cukup (sisa {$menuItem?->stock}).",
                ]);
            }

            $reserved[] = $orderItem;
        }
    }

    private function releaseStock(array $orderItems): void
    {
        foreach ($orderItems as $orderItem) {
            MenuItem::where('id', $orderItem['menu_item_id'])->increment('stock', $orderItem['quantity']);
        }
    }

    /**
     * Ambil order berdasarkan nomor pesanan dengan relasi lengkap.
     */
    public function getOrderByNumber(string $orderNumber): ?Order
    {
        return Order::with([
            'items.menuItem',
            'items.portion',
            'items.spiceLevel',
            'items.addons',
            'table',
            'payment',
        ])->where('order_number', $orderNumber)->first();
    }

    /**
     * Batalkan pesanan: kembalikan stok, tandai payment cancelled.
     * Pesanan yang sudah lunas tidak bisa dibatalkan dari sini.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function cancelOrder(Order $order, ?User $by = null, ?string $reason = null): Order
    {
        if ($order->payment_status === 'paid') {
            throw ValidationException::withMessages([
                'order' => 'Pesanan yang sudah lunas tidak bisa dibatalkan.',
            ]);
        }

        if ($order->payment_status === 'cancelled') {
            return $order;
        }

        // Klaim pembatalan secara atomik dulu agar stok tidak dikembalikan dua kali
        // bila ada dua request cancel bersamaan.
        $claimed = Order::where('id', $order->id)
            ->whereNotIn('payment_status', ['paid', 'cancelled'])
            ->update([
                'payment_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $by?->id,
                'cancelled_by_name' => $by?->name,
                'cancel_reason' => $reason,
            ]);

        if (!$claimed) {
            return $order->fresh();
        }

        $order->loadMissing('items');

        foreach ($order->items as $item) {
            MenuItem::where('id', $item->menu_item_id)->increment('stock', $item->quantity);
        }

        Payment::where('order_id', $order->id)
            ->whereIn('status', ['pending', 'failed', 'expired'])
            ->update(['status' => 'cancelled']);

        return $order->fresh();
    }

    /**
     * Update status penyiapan pesanan.
     */
    public function updatePreparationStatus(Order $order, string $status): Order
    {
        $order->update(['preparation_status' => $status]);
        return $order->fresh();
    }

    /**
     * Generate nomor pesanan unik.
     */
    private function generateOrderNumber(int $total): string
    {
        $suffix = strtoupper(Str::random(2));
        $number = 'MJK-' . $total . '-' . $suffix;

        // Pastikan unik
        while (Order::where('order_number', $number)->exists()) {
            $suffix = strtoupper(Str::random(2));
            $number = 'MJK-' . $total . '-' . $suffix;
        }

        return $number;
    }

    /**
     * Format order untuk response JSON.
     */
    public function formatOrder(Order $order): array
    {
        $order->loadMissing([
            'items.menuItem',
            'items.portion',
            'items.spiceLevel',
            'items.addons',
            'table',
            'payment',
        ]);

        $data = [
            'order_number' => $order->order_number,
            'table' => $order->table ? [
                'code' => $order->table->code,
                'floor' => $order->table->floor,
            ] : null,
            'delivery_type' => $order->delivery_type,
            'customer_name' => $order->customer_name,
            'shift_id' => $order->shift_id,
            'carried_over_from' => $order->carried_over_from,
            'notes' => $order->notes,
            'items' => $order->items->map(fn($item) => [
                'menu_item' => [
                    'id' => $item->menuItem->id,
                    'name' => $item->menuItem->name,
                    'image' => $item->menuItem->image,
                ],
                'portion' => $item->portion ? [
                    'name' => $item->portion->name,
                    'surcharge' => $item->portion->surcharge,
                ] : null,
                'spice_level' => $item->spiceLevel ? [
                    'name' => $item->spiceLevel->name,
                    'level' => $item->spiceLevel->level,
                ] : null,
                'addons' => $item->addons->map(fn($a) => [
                    'name' => $a->addon_name,
                    'price' => $a->addon_price,
                ]),
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ]),
            'subtotal' => $order->subtotal,
            'service_fee' => $order->service_fee,
            'tax' => $order->tax,
            'discount' => $order->discount,
            'total' => $order->total,
            'promo_code' => $order->promo_code,
            'payment_status' => $order->payment_status,
            'preparation_status' => $order->preparation_status,
            'created_at' => $order->created_at->toISOString(),
        ];

        if ($order->payment) {
            $data['payment'] = [
                'method' => $order->payment->method,
                'method_label' => match ($order->payment->method) {
                    'qris' => 'QRIS',
                    'bank_transfer' => 'Transfer Bank / VA',
                    'cashier' => 'Kasir',
                    'e_wallet' => 'Dompet Digital',
                    'midtrans' => 'Midtrans',
                    default => $order->payment->method,
                },
                'payment_code' => $order->payment->payment_code,
                'amount' => $order->payment->amount,
                'status' => $order->payment->status,
                'payment_type' => $order->payment->payment_type,
                'va_number' => $order->payment->va_number,
                'va_bank' => $order->payment->va_bank,
                'expires_at' => $order->payment->expires_at?->toISOString(),
                'paid_at' => $order->payment->paid_at?->toISOString(),
            ];
        }

        return $data;
    }
}
