<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use MongoDB\Driver\Exception\BulkWriteException;

class ShiftService
{
    /** Metode yang dihitung sebagai uang tunai di laci kasir. */
    const CASH_METHODS = ['cashier'];

    const METHOD_LABELS = [
        'cashier' => 'Tunai / Kasir',
        'qris' => 'QRIS',
        'bank_transfer' => 'Transfer Bank / VA',
        'e_wallet' => 'Dompet Digital',
        'midtrans' => 'Midtrans',
    ];

    /**
     * Ringkas sekumpulan payment lunas: total, jumlah transaksi, dan rincian
     * per metode bayar (dipakai shift & laporan keuangan).
     *
     * @param Collection<int, Payment> $payments
     */
    public function summarizePayments(Collection $payments): array
    {
        $byMethod = $payments
            ->groupBy(fn (Payment $p) => $p->method ?: 'lainnya')
            ->map(fn (Collection $rows, string $method) => [
                'method' => $method,
                'label' => self::METHOD_LABELS[$method] ?? ucfirst($method),
                'count' => $rows->count(),
                'amount' => (int) $rows->sum('amount'),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return [
            'total_sales' => (int) $payments->sum('amount'),
            'transaction_count' => $payments->count(),
            'cash_sales' => (int) $payments->whereIn('method', self::CASH_METHODS)->sum('amount'),
            'sales_by_method' => $byMethod,
        ];
    }

    public function liveSummary(Shift $shift): array
    {
        $payments = Payment::where('shift_id', $shift->id)->where('status', 'paid')->get();
        $summary = $this->summarizePayments($payments);

        $movements = CashMovement::where('shift_id', $shift->id)->get();
        $cashIn = (int) $movements->where('type', CashMovement::TYPE_IN)->sum('amount');
        $cashOut = (int) $movements->where('type', CashMovement::TYPE_OUT)->sum('amount');

        $orders = Order::where('shift_id', $shift->id)->get(['id', 'payment_status', 'total', 'carried_over_from']);
        $cancelled = $orders->where('payment_status', 'cancelled');

        return $summary + [
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $shift->opening_cash + $summary['cash_sales'] + $cashIn - $cashOut,
            'orders_count' => $orders->count(),
            'cancelled_count' => $cancelled->count(),
            'cancelled_amount' => (int) $cancelled->sum('total'),
            'carried_in_count' => $orders->whereNotNull('carried_over_from')->count(),
            'carried_out_count' => Order::where('carried_over_from', $shift->id)->where('shift_id', '!=', $shift->id)->count(),
        ];
    }

    /**
     * Buka shift baru. Pesanan yang belum selesai dari shift sebelumnya (atau
     * yang masuk saat tidak ada shift) diteruskan ke shift ini agar tetap
     * tertangani; penjualan yang sudah lunas tetap milik shift asalnya.
     *
     * @throws ValidationException bila masih ada shift lain yang terbuka.
     */
    public function open(User $user, int $openingCash, ?string $note = null): Shift
    {
        $this->assertNoOpenShift();

        try {
            $shift = Shift::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'status' => Shift::STATUS_OPEN,
                'opened_at' => now(),
                'opening_cash' => $openingCash,
                'opening_note' => $note,
            ]);
        } catch (BulkWriteException) {
            // Index unik parsial menolak shift open kedua (request bersamaan).
            $this->assertNoOpenShift();
            throw ValidationException::withMessages(['shift' => 'Gagal membuka shift, coba lagi.']);
        }

        Order::unfinished()
            ->where(fn ($q) => $q->whereNull('shift_id')->orWhere('shift_id', '!=', $shift->id))
            ->get()
            ->each(fn (Order $order) => $order->update([
                'carried_over_from' => $order->shift_id,
                'shift_id' => $shift->id,
            ]));

        return $shift;
    }

    /**
     * Tutup shift dan simpan snapshot penjualan. Selisih kas =
     * uang fisik - (modal awal + penjualan tunai + kas masuk - kas keluar).
     * Alasan wajib diisi bila ada selisih.
     *
     * @throws ValidationException
     */
    public function close(Shift $shift, User $closer, int $closingCash, ?string $reason = null, ?string $note = null): Shift
    {
        $summary = $this->liveSummary($shift);
        $difference = $closingCash - $summary['expected_cash'];
        $reason = trim((string) $reason);

        if ($difference !== 0 && $reason === '') {
            throw ValidationException::withMessages([
                'difference_reason' => 'Ada selisih kas ' . ($difference > 0 ? 'lebih ' : 'kurang ')
                    . 'Rp ' . number_format(abs($difference), 0, ',', '.') . '. Alasan selisih wajib diisi.',
            ]);
        }

        $updated = Shift::where('id', $shift->id)
            ->where('status', Shift::STATUS_OPEN)
            ->update([
                'status' => Shift::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $closer->id,
                'closed_by_name' => $closer->name,
                'closing_cash' => $closingCash,
                'expected_cash' => $summary['expected_cash'],
                'cash_difference' => $difference,
                'difference_reason' => $reason !== '' ? $reason : null,
                'total_sales' => $summary['total_sales'],
                'transaction_count' => $summary['transaction_count'],
                'sales_by_method' => $summary['sales_by_method'],
                'cash_sales' => $summary['cash_sales'],
                'cash_in' => $summary['cash_in'],
                'cash_out' => $summary['cash_out'],
                'orders_count' => $summary['orders_count'],
                'cancelled_count' => $summary['cancelled_count'],
                'cancelled_amount' => $summary['cancelled_amount'],
                'carried_in_count' => $summary['carried_in_count'],
                'closing_note' => $note,
            ]);

        if (!$updated) {
            throw ValidationException::withMessages(['shift' => 'Shift sudah ditutup sebelumnya.']);
        }

        return $shift->fresh();
    }

    public function addCashMovement(Shift $shift, User $user, string $type, int $amount, string $reason): CashMovement
    {
        return CashMovement::create([
            'shift_id' => $shift->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }

    public function format(Shift $shift): array
    {
        if ($shift->isOpen()) {
            $summary = $this->liveSummary($shift);
        } else {
            // Snapshot saat tutup; shift lama (sebelum ada field ini) dihitung ulang seadanya.
            $summary = [
                'total_sales' => (int) $shift->total_sales,
                'transaction_count' => (int) $shift->transaction_count,
                'cash_sales' => (int) ($shift->cash_sales ?? collect($shift->sales_by_method)
                    ->whereIn('method', self::CASH_METHODS)->sum('amount')),
                'sales_by_method' => $shift->sales_by_method ?? [],
                'cash_in' => (int) $shift->cash_in,
                'cash_out' => (int) $shift->cash_out,
                'expected_cash' => (int) $shift->expected_cash,
                'orders_count' => (int) $shift->orders_count,
                'cancelled_count' => (int) $shift->cancelled_count,
                'cancelled_amount' => (int) $shift->cancelled_amount,
                'carried_in_count' => (int) $shift->carried_in_count,
                // Diteruskan baru terjadi saat shift berikutnya dibuka (setelah snapshot).
                'carried_out_count' => Order::where('carried_over_from', $shift->id)->where('shift_id', '!=', $shift->id)->count(),
            ];
        }

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'user' => ['id' => $shift->user_id, 'name' => $shift->user_name],
            'opened_at' => $shift->opened_at?->toISOString(),
            'closed_at' => $shift->closed_at?->toISOString(),
            'closed_by' => $shift->closed_by,
            'closed_by_name' => $shift->closed_by_name,
            'opening_cash' => $shift->opening_cash,
            'closing_cash' => $shift->closing_cash,
            'cash_difference' => $shift->cash_difference,
            'difference_reason' => $shift->difference_reason,
            'opening_note' => $shift->opening_note,
            'closing_note' => $shift->closing_note,
        ] + $summary;
    }

    /**
     * Detail lengkap satu shift untuk Laporan Karyawan: ringkasan, pesanan
     * yang ditangani, transaksi lunas, kas masuk/keluar, dan pembatalan.
     */
    public function detail(Shift $shift): array
    {
        $orders = Order::with(['table', 'payment'])
            ->where(fn ($q) => $q->where('shift_id', $shift->id)->orWhere('carried_over_from', $shift->id))
            ->orderBy('created_at')
            ->get();

        $payments = Payment::with('order')
            ->where('shift_id', $shift->id)
            ->where('status', 'paid')
            ->orderBy('paid_at')
            ->get();

        $items = OrderItem::with('menuItem:id,name')
            ->whereIn('order_id', $payments->pluck('order_id')->unique()->values()->all())
            ->get();

        return $this->format($shift) + [
            'items_sold' => (int) $items->sum('quantity'),
            'orders' => $orders->map(fn (Order $o) => [
                'order_number' => $o->order_number,
                'created_at' => $o->created_at?->toISOString(),
                'place' => $o->isTakeAway()
                    ? 'Take Away' . ($o->customer_name ? ' · ' . $o->customer_name : '')
                    : 'Meja ' . ($o->table?->code ?? '-'),
                'total' => $o->total,
                'payment_status' => $o->payment_status,
                'preparation_status' => $o->preparation_status,
                'carried_in' => $o->shift_id === $shift->id && $o->carried_over_from !== null,
                'carried_out' => $o->shift_id !== $shift->id,
            ])->values(),
            'payments' => $payments->map(fn (Payment $p) => [
                'order_number' => $p->order?->order_number,
                'method' => $p->method,
                'method_label' => self::METHOD_LABELS[$p->method] ?? $p->method,
                'amount' => $p->amount,
                'paid_at' => $p->paid_at?->toISOString(),
                'processed_by' => $p->processed_by,
            ])->values(),
            'cash_movements' => CashMovement::where('shift_id', $shift->id)
                ->orderBy('created_at')
                ->get()
                ->map(fn (CashMovement $m) => [
                    'type' => $m->type,
                    'amount' => $m->amount,
                    'reason' => $m->reason,
                    'user_name' => $m->user_name,
                    'created_at' => $m->created_at?->toISOString(),
                ])->values(),
            'top_items' => $items->groupBy('menu_item_id')
                ->map(fn (Collection $rows) => [
                    'name' => $rows->first()->menuItem?->name ?? '-',
                    'qty' => (int) $rows->sum('quantity'),
                ])
                ->sortByDesc('qty')
                ->take(5)
                ->values(),
        ];
    }

    private function assertNoOpenShift(): void
    {
        $current = Shift::current();

        if ($current) {
            throw ValidationException::withMessages([
                'shift' => "Masih ada shift aktif milik {$current->user_name} sejak "
                    . $current->opened_at->format('d/m H:i') . '. Tutup shift tersebut terlebih dahulu.',
            ]);
        }
    }
}
