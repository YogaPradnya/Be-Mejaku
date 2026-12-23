<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan gaya POS (khusus admin). Penjualan dihitung dari payment
 * lunas berdasarkan paid_at; rekonsiliasi kas dari shift yang dibuka pada
 * rentang tsb. Harian = semua shift + transaksi di luar shift; bulanan =
 * rangkuman semua hari.
 */
class ReportService
{
    const DELIVERY_LABELS = [
        Order::TYPE_DINE_IN => 'Dine In',
        Order::TYPE_TAKE_AWAY => 'Take Away',
        'delivery' => 'Delivery',
    ];

    public function __construct(
        protected ShiftService $shiftService,
        protected PayrollService $payrollService,
    ) {}

    public function daily(Carbon $date): array
    {
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();

        $report = ['date' => $start->toDateString()] + $this->build($start, $end);
        $report['owner_profit'] = $this->payrollService->ownerProfit($start, $end, (int) $report['summary']['total_sales']);
        $report['payroll'] = $this->payrollService->daily($date);

        return $report;
    }

    public function monthly(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $report = $this->build($start, $end);

        $payments = $this->paidPayments($start, $end);
        $byDay = $payments->groupBy(fn (Payment $p) => $p->paid_at->toDateString());
        $shiftsByDay = collect($report['cash_drawer']['shifts'])
            ->groupBy(fn ($s) => Carbon::parse($s['opened_at'])->setTimezone(config('app.timezone'))->toDateString());

        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            $rows = $byDay->get($key, collect());
            $orders = $rows->pluck('order')->unique('id');
            $shifts = $shiftsByDay->get($key, collect());

            $days[] = [
                'date' => $key,
                'shift_count' => $shifts->count(),
                'transaction_count' => $rows->count(),
                'gross_sales' => (int) $orders->sum('subtotal'),
                'discount' => (int) $orders->sum('discount'),
                'total_sales' => (int) $rows->sum('amount'),
                'cash_sales' => (int) $rows->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'non_cash_sales' => (int) $rows->whereNotIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'opening_cash' => (int) $shifts->sum('opening_cash'),
                'cash_difference' => (int) $shifts->sum('cash_difference'),
            ];
        }

        $activeDays = collect($days)->where('transaction_count', '>', 0)->count();
        $report['summary']['active_days'] = $activeDays;
        $report['summary']['average_per_day'] = $activeDays ? intdiv($report['summary']['total_sales'], $activeDays) : 0;

        $result = ['month' => $start->format('Y-m'), 'days' => $days] + $report;
        $result['owner_profit'] = $this->payrollService->ownerProfit($start, $end, (int) $result['summary']['total_sales']);
        $result['payroll'] = $this->payrollService->monthly($month);

        return $result;
    }

    private function build(Carbon $start, Carbon $end): array
    {
        $payments = $this->paidPayments($start, $end);
        $orders = $payments->pluck('order')->unique('id')->values();
        $orderIds = $orders->pluck('id')->all();
        $items = $orderIds
            ? OrderItem::whereIn('order_id', $orderIds)->get(['order_id', 'menu_item_id', 'quantity', 'line_total'])
            : collect();
        $menus = MenuItem::whereIn('id', $items->pluck('menu_item_id')->unique()->values()->all())
            ->get(['id', 'name', 'category'])
            ->keyBy('id');

        $cancelled = Order::with('table')
            ->where('payment_status', 'cancelled')
            ->whereBetween('cancelled_at', [$start, $end])
            ->orderBy('cancelled_at')
            ->get();

        $unpaid = Order::whereIn('payment_status', ['pending', 'checking'])
            ->whereBetween('created_at', [$start, $end])
            ->get(['id', 'total']);

        $grossSales = (int) $orders->sum('subtotal');
        $discount = (int) $orders->sum('discount');
        $total = (int) $payments->sum('amount');
        $count = $payments->count();

        return [
            'summary' => [
                'gross_sales' => $grossSales,
                'discount' => $discount,
                'net_sales' => $grossSales - $discount,
                'service_fee' => (int) $orders->sum('service_fee'),
                'tax' => (int) $orders->sum('tax'),
                'total_sales' => $total,
                'transaction_count' => $count,
                'average_transaction' => $count ? intdiv($total, $count) : 0,
                'items_sold' => (int) $items->sum('quantity'),
                'cash_sales' => (int) $payments->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'non_cash_sales' => (int) $payments->whereNotIn('method', ShiftService::CASH_METHODS)->sum('amount'),
                'cancelled_count' => $cancelled->count(),
                'cancelled_amount' => (int) $cancelled->sum('total'),
                'unpaid_count' => $unpaid->count(),
                'unpaid_amount' => (int) $unpaid->sum('total'),
            ],
            'cash_drawer' => $this->cashDrawer($payments, $start, $end),
            'by_method' => $this->shiftService->summarizePayments($payments)['sales_by_method'],
            'by_delivery_type' => $this->deliveryBreakdown($payments),
            'by_category' => $this->categoryBreakdown($items, $menus),
            'by_hour' => $this->hourlyBreakdown($payments),
            'top_items' => $this->topItems($items, $menus),
            'cancellations' => $cancelled->map(fn (Order $o) => [
                'order_number' => $o->order_number,
                'place' => $o->isTakeAway()
                    ? 'Take Away' . ($o->customer_name ? ' · ' . $o->customer_name : '')
                    : 'Meja ' . ($o->table?->code ?? '-'),
                'total' => $o->total,
                'cancelled_at' => $o->cancelled_at?->toISOString(),
                'cancelled_by' => $o->cancelled_by_name,
                'reason' => $o->cancel_reason,
            ])->values()->all(),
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

    /**
     * Rekonsiliasi laci kas per shift (gaya POS) + baris "Di luar shift" untuk
     * pembayaran saat tidak ada shift. Total = jumlah semua shift.
     */
    private function cashDrawer(Collection $payments, Carbon $start, Carbon $end): array
    {
        $shiftIds = $payments->pluck('shift_id')->filter()->unique()->values()->all();

        // Shift yang masih aktif ikut tampil meski dibuka sebelum periode ini,
        // supaya rekonsiliasi harian tidak kosong saat kasir masih bertugas.
        $shifts = Shift::where(fn ($q) => $q
            ->whereIn('id', $shiftIds)
            ->orWhereBetween('opened_at', [$start, $end])
            ->orWhereBetween('closed_at', [$start, $end])
            ->orWhere(fn ($open) => $open
                ->where('status', Shift::STATUS_OPEN)
                ->where('opened_at', '<=', $end)))
            ->orderBy('opened_at')
            ->get();

        $rows = $shifts->map(fn (Shift $s) => $this->shiftService->format($s))->values();
        $closed = $rows->where('status', Shift::STATUS_CLOSED);
        $outside = $payments->whereNull('shift_id');

        $movements = CashMovement::whereIn('shift_id', $shifts->pluck('id')->all())
            ->orderBy('created_at')
            ->get()
            ->map(fn (CashMovement $m) => [
                'shift_id' => $m->shift_id,
                'type' => $m->type,
                'amount' => $m->amount,
                'reason' => $m->reason,
                'user_name' => $m->user_name,
                'created_at' => $m->created_at?->toISOString(),
            ])->values()->all();

        $byEmployee = $rows->groupBy(fn ($s) => $s['user']['id'])
            ->map(fn (Collection $list) => [
                'user_id' => $list->first()['user']['id'],
                'user_name' => $list->first()['user']['name'],
                'shift_count' => $list->count(),
                'transaction_count' => (int) $list->sum('transaction_count'),
                'total_sales' => (int) $list->sum('total_sales'),
                'cash_sales' => (int) $list->sum('cash_sales'),
                'cash_difference' => (int) $list->where('status', Shift::STATUS_CLOSED)->sum('cash_difference'),
            ])
            ->sortByDesc('total_sales')
            ->values()
            ->all();

        return [
            'totals' => [
                'shift_count' => $rows->count(),
                'open_shift_count' => $rows->where('status', Shift::STATUS_OPEN)->count(),
                'opening_cash' => (int) $rows->sum('opening_cash'),
                'cash_sales' => (int) $rows->sum('cash_sales'),
                'cash_in' => (int) $rows->sum('cash_in'),
                'cash_out' => (int) $rows->sum('cash_out'),
                'expected_cash' => (int) $rows->sum('expected_cash'),
                'closing_cash' => (int) $closed->sum('closing_cash'),
                'cash_difference' => (int) $closed->sum('cash_difference'),
                'shifts_with_difference' => $closed->where('cash_difference', '!=', 0)->count(),
            ],
            'shifts' => $rows->all(),
            'outside_shift' => [
                'transaction_count' => $outside->count(),
                'total_sales' => (int) $outside->sum('amount'),
                'cash_sales' => (int) $outside->whereIn('method', ShiftService::CASH_METHODS)->sum('amount'),
            ],
            'cash_movements' => $movements,
            'by_employee' => $byEmployee,
        ];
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

    private function categoryBreakdown(Collection $items, Collection $menus): array
    {
        return $items
            ->groupBy(fn ($item) => $menus[$item->menu_item_id]->category ?? 'makanan-utama')
            ->map(fn (Collection $rows, string $category) => [
                'category' => $category,
                'label' => MenuItem::CATEGORIES[$category] ?? $category,
                'qty' => (int) $rows->sum('quantity'),
                'amount' => (int) $rows->sum('line_total'),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    private function hourlyBreakdown(Collection $payments): array
    {
        return $payments
            ->groupBy(fn (Payment $p) => (int) $p->paid_at->format('G'))
            ->map(fn (Collection $rows, int $hour) => [
                'hour' => $hour,
                'label' => sprintf('%02d:00–%02d:59', $hour, $hour),
                'count' => $rows->count(),
                'amount' => (int) $rows->sum('amount'),
            ])
            ->sortKeys()
            ->values()
            ->all();
    }

    private function topItems(Collection $items, Collection $menus, int $limit = 10): array
    {
        return $items->groupBy('menu_item_id')
            ->map(fn (Collection $rows, $menuItemId) => [
                'menu_item_id' => (int) $menuItemId,
                'name' => $menus[$menuItemId]->name ?? '-',
                'qty' => (int) $rows->sum('quantity'),
                'revenue' => (int) $rows->sum('line_total'),
            ])
            ->sortByDesc('qty')
            ->take($limit)
            ->values()
            ->all();
    }
}
