<?php

namespace App\Services;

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
        $summary['expected_cash'] = $shift->opening_cash + $summary['cash_sales'];

        return $summary;
    }

    /**
     * @throws ValidationException bila masih ada shift lain yang terbuka.
     */
    public function open(User $user, int $openingCash, ?string $note = null): Shift
    {
        $this->assertNoOpenShift();

        try {
            return Shift::create([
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
    }

    /**
     * Tutup shift dan simpan snapshot penjualan. Selisih kas =
     * uang fisik - (modal awal + penjualan tunai).
     */
    public function close(Shift $shift, User $closer, int $closingCash, ?string $note = null): Shift
    {
        $summary = $this->liveSummary($shift);

        $updated = Shift::where('id', $shift->id)
            ->where('status', Shift::STATUS_OPEN)
            ->update([
                'status' => Shift::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $closer->id,
                'closing_cash' => $closingCash,
                'expected_cash' => $summary['expected_cash'],
                'cash_difference' => $closingCash - $summary['expected_cash'],
                'total_sales' => $summary['total_sales'],
                'transaction_count' => $summary['transaction_count'],
                'sales_by_method' => $summary['sales_by_method'],
                'closing_note' => $note,
            ]);

        if (!$updated) {
            throw ValidationException::withMessages(['shift' => 'Shift sudah ditutup sebelumnya.']);
        }

        return $shift->fresh();
    }

    public function format(Shift $shift): array
    {
        $summary = $shift->isOpen()
            ? $this->liveSummary($shift)
            : [
                'total_sales' => $shift->total_sales,
                'transaction_count' => $shift->transaction_count,
                'cash_sales' => collect($shift->sales_by_method)
                    ->whereIn('method', self::CASH_METHODS)->sum('amount'),
                'sales_by_method' => $shift->sales_by_method ?? [],
                'expected_cash' => $shift->expected_cash,
            ];

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'user' => ['id' => $shift->user_id, 'name' => $shift->user_name],
            'opened_at' => $shift->opened_at?->toISOString(),
            'closed_at' => $shift->closed_at?->toISOString(),
            'closed_by' => $shift->closed_by,
            'opening_cash' => $shift->opening_cash,
            'closing_cash' => $shift->closing_cash,
            'cash_difference' => $shift->cash_difference,
            'opening_note' => $shift->opening_note,
            'closing_note' => $shift->closing_note,
        ] + $summary;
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
