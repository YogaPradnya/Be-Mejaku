<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan dari payment lunas (berdasarkan paid_at, zona waktu app).
 * Harian = gabungan semua shift + transaksi di luar shift pada tanggal itu.
 * Bulanan = rangkuman semua hari dalam bulan tsb.
 */
class ReportService
{
    const DELIVERY_LABELS = [
        Order::TYPE_DINE_IN => 'Dine In',
        Order::TYPE_TAKE_AWAY => 'Take Away',
        'delivery' => 'Delivery',
    ];

    public function __construct(protected ShiftService $shiftService) {}

    public function daily(Carbon $date): array
    {
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();
        $payments = $this->paidPayments($start, $end);

        return [
            'date' => $start->toDateString(),
            'summary' => $this->summary($payments),
            'shifts' => $this->shiftBreakdown($payments, $start, $end),
            'by_method' => $this->shiftService->summarizePayments($payments)['sales_by_method'],
            'by_delivery_type' => $this->deliveryBreakdown($payments),
            'top_items' => $this->topItems($payments),
        ];
    }

    public function monthly(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $payments = $this->paidPayments($start, $end);
        $byDay = $payments->groupBy(fn (Payment $p) => $p->paid_at->toDateString());

        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $rows = $byDay->get($day->toDateString(), collect());
            $days[] = [
                'date' => $day->toDateString(),
                'transaction_count' => $rows->count(),
                'total_sales' => (int) $rows->sum('amount'),
                'shift_count' => $rows->pluck('shift_id')->filter()->unique()->count(),
            ];
        }

        $activeDays = collect($days)->where('transaction_count', '>', 0)->count();
        $summary = $this->summary($payments);
        $summary['active_days'] = $activeDays;
        $summary['average_per_day'] = $activeDays ? intdiv($summary['total_sales'], $activeDays) : 0;

        return [
            'month' => $start->format('Y-m'),
            'summary' => $summary,
            'days' => $days,
            'by_method' => $this->shiftService->summarizePayments($payments)['sales_by_method'],
            'by_delivery_type' => $this->deliveryBreakdown($payments),
            'top_items' => $this->topItems($payments, 10),
        ];
    }

    /** @return Collection<int, Payment> */
    private function paidPayments(Carbon $start, Carbon $end): Collection
    {
        return Payment::with('order')
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->orderBy('paid_at')
            ->get()
            ->filter(fn (Payment $p) => $p->order !== null)
            ->values();
    }

    private function summary(Collection $payments): array
    {
        $orders = $payments->pluck('order')->unique('id');
        $total = (int) $payments->sum('amount');
        $count = $payments->count();

        return [
            'total_sales' => $total,
            'transaction_count' => $count,
            'average_transaction' => $count ? intdiv($total, $count) : 0,
            'subtotal' => (int) $orders->sum('subtotal'),
            'discount' => (int) $orders->sum('discount'),
            'service_fee' => (int) $orders->sum('service_fee'),
            'tax' => (int) $orders->sum('tax'),
            'cash_sales' => (int) $payments->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
            'non_cash_sales' => (int) $payments->whereNotIn('method', ShiftService::CASH_METHODS)->sum('amount'),
        ];
    }

    /**
     * Penjualan per shift pada rentang tsb. Shift yang dibuka di hari itu
     * tetap tampil walau belum ada transaksi; transaksi tanpa shift masuk
     * baris "Di luar shift".
     */
    private function shiftBreakdown(Collection $payments, Carbon $start, Carbon $end): array
    {
        $byShift = $payments->groupBy(fn (Payment $p) => $p->shift_id ?? 0);
        $shiftIds = $byShift->keys()->filter()->values()->all();

        $shifts = Shift::where(fn ($q) => $q
            ->whereIn('id', $shiftIds)
            ->orWhereBetween('opened_at', [$start, $end]))
            ->orderBy('opened_at')
            ->get();

        $rows = $shifts->map(function (Shift $shift) use ($byShift) {
            $rows = $byShift->get($shift->id, collect());

            return [
                'shift_id' => $shift->id,
                'label' => "Shift #{$shift->id}",
                'user_name' => $shift->user_name,
                'status' => $shift->status,
                'opened_at' => $shift->opened_at?->toISOString(),
                'closed_at' => $shift->closed_at?->toISOString(),
                'transaction_count' => $rows->count(),
                'total_sales' => (int) $rows->sum('amount'),
                'cash_sales' => (int) $rows->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'opening_cash' => $shift->opening_cash,
                'closing_cash' => $shift->closing_cash,
                'cash_difference' => $shift->cash_difference,
            ];
        })->values()->all();

        if ($byShift->has(0)) {
            $rows[] = [
                'shift_id' => null,
                'label' => 'Di luar shift',
                'user_name' => null,
                'status' => null,
                'opened_at' => null,
                'closed_at' => null,
                'transaction_count' => $byShift[0]->count(),
                'total_sales' => (int) $byShift[0]->sum('amount'),
                'cash_sales' => (int) $byShift[0]->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'opening_cash' => null,
                'closing_cash' => null,
                'cash_difference' => null,
            ];
        }

        return $rows;
    }

    private function deliveryBreakdown(Collection $payments): array
    {
        return $payments
            ->groupBy(fn (Payment $p) => $p->order->delivery_type ?: Order::TYPE_DINE_IN)
            ->map(fn (Collection $rows, string $type) => [
                'type' => $type,
                'label' => self::DELIVERY_LABELS[$type] ?? $type,
                'count' => $rows->count(),
                'amount' => (int) $rows->sum('amount'),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    private function topItems(Collection $payments, int $limit = 5): array
    {
        $orderIds = $payments->pluck('order_id')->unique()->values()->all();

        if ($orderIds === []) {
            return [];
        }

        $items = OrderItem::whereIn('order_id', $orderIds)->get(['menu_item_id', 'quantity', 'line_total']);
        $top = $items->groupBy('menu_item_id')
            ->map(fn (Collection $rows, $menuItemId) => [
                'menu_item_id' => (int) $menuItemId,
                'qty' => (int) $rows->sum('quantity'),
                'revenue' => (int) $rows->sum('line_total'),
            ])
            ->sortByDesc('qty')
            ->take($limit)
            ->values();

        $names = MenuItem::whereIn('id', $top->pluck('menu_item_id')->all())->pluck('name', 'id');

        return $top->map(fn ($row) => $row + ['name' => $names[$row['menu_item_id']] ?? '-'])->all();
    }
}
