<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /**
     * GET /api/admin/stats
     * Ringkasan metrik dashboard (kasir & dapur).
     */
    public function stats(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d',
            'merchant_id' => 'sometimes|integer|exists:merchants,id',
        ]);

        $date = isset($validated['date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['date'])
            : Carbon::today();
        $merchantId = isset($validated['merchant_id']) ? (int) $validated['merchant_id'] : null;

        // Filter merchant: pesanan yang memuat minimal satu menu milik merchant tsb.
        $merchantMenuIds = $merchantId
            ? MenuItem::where('merchant_id', $merchantId)->pluck('id')->all()
            : null;
        $merchantOrderIds = $merchantId
            ? OrderItem::whereIn('menu_item_id', $merchantMenuIds)->pluck('order_id')->unique()->values()->all()
            : null;

        $dayOrders = Order::whereBetween('created_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->visibleTo($request->user('api'))
            ->when($merchantId, fn ($q) => $q->whereIn('id', $merchantOrderIds));

        $paidOrders = (clone $dayOrders)->where('payment_status', 'paid');

        $revenueToday = (int) (clone $paidOrders)->sum('total');
        $totalOrdersToday = (int) (clone $dayOrders)->count();

        $paidOrderIds = (clone $paidOrders)->pluck('id')->all();
        $paidItems = OrderItem::whereIn('order_id', $paidOrderIds)->get(['menu_item_id', 'quantity']);

        $soldItemsToday = (int) $paidItems
            ->when($merchantId, fn ($items) => $items->whereIn('menu_item_id', $merchantMenuIds))
            ->sum('quantity');

        $kitchenCounts = (clone $dayOrders)->pluck('preparation_status')->countBy();

        $pendingPayments = (int) Order::where('payment_status', 'pending')
            ->visibleTo($request->user('api'))
            ->when($merchantId, fn ($q) => $q->whereIn('id', $merchantOrderIds))
            ->count();

        $topQuantities = $paidItems
            ->groupBy('menu_item_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity'))
            ->sortDesc()
            ->take(5);
        $menuNames = MenuItem::whereIn('id', $topQuantities->keys()->all())->pluck('name', 'id');

        $topItems = $topQuantities
            ->map(fn ($qty, $menuItemId) => [
                'menu_item_id' => (int) $menuItemId,
                'name' => $menuNames[$menuItemId] ?? '-',
                'qty' => $qty,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'date' => $date->toDateString(),
                'revenue_today' => $revenueToday,
                'revenue_paid_only' => true,
                'total_orders_today' => $totalOrdersToday,
                'sold_items_today' => $soldItemsToday,
                'active_kitchen' => [
                    'received' => (int) ($kitchenCounts['received'] ?? 0),
                    'preparing' => (int) ($kitchenCounts['preparing'] ?? 0),
                    'ready' => (int) ($kitchenCounts['ready'] ?? 0),
                ],
                'pending_payments' => $pendingPayments,
                'top_items' => $topItems,
            ],
            'demo_mode' => config('mejaku.demo_mode'),
        ]);
    }
}
