<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(protected ReportService $reportService) {}

    /**
     * GET /api/admin/reports/daily?date=Y-m-d (default hari ini)
     */
    public function daily(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->daily($this->dateParam($request)),
        ]);
    }

    /**
     * GET /api/admin/reports/monthly?month=Y-m (default bulan ini)
     */
    public function monthly(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->monthly($this->monthParam($request)),
        ]);
    }

    /**
     * GET /api/admin/reports/daily/export?date=Y-m-d — CSV untuk Excel.
     */
    public function exportDaily(Request $request): StreamedResponse
    {
        $report = $this->reportService->daily($this->dateParam($request));
        $s = $report['summary'];

        $rows = [
            ['LAPORAN KEUANGAN HARIAN - MEJAKU'],
            ['Tanggal', $report['date']],
            [],
            ['RINGKASAN'],
            ['Total Pendapatan', $s['total_sales']],
            ['Jumlah Transaksi', $s['transaction_count']],
            ['Rata-rata per Transaksi', $s['average_transaction']],
            ['Penjualan Tunai', $s['cash_sales']],
            ['Penjualan Non-Tunai', $s['non_cash_sales']],
            ['Subtotal Menu', $s['subtotal']],
            ['Total Diskon Promo', $s['discount']],
            ['Total Biaya Layanan', $s['service_fee']],
            ['Total Pajak', $s['tax']],
            [],
            ['PER SHIFT'],
            ['Shift', 'Karyawan', 'Buka', 'Tutup', 'Transaksi', 'Penjualan', 'Penjualan Tunai', 'Modal Awal', 'Uang Fisik', 'Selisih Kas'],
            ...array_map(fn ($r) => [
                $r['label'],
                $r['user_name'] ?? '-',
                $this->time($r['opened_at']),
                $r['closed_at'] ? $this->time($r['closed_at']) : ($r['status'] === 'open' ? 'Masih aktif' : '-'),
                $r['transaction_count'],
                $r['total_sales'],
                $r['cash_sales'],
                $r['opening_cash'] ?? '-',
                $r['closing_cash'] ?? '-',
                $r['cash_difference'] ?? '-',
            ], $report['shifts']),
            ['TOTAL', '', '', '', $s['transaction_count'], $s['total_sales']],
            [],
            ...$this->breakdownRows($report),
        ];

        return $this->csv("laporan-harian-{$report['date']}.csv", $rows);
    }

    /**
     * GET /api/admin/reports/monthly/export?month=Y-m — CSV untuk Excel.
     */
    public function exportMonthly(Request $request): StreamedResponse
    {
        $report = $this->reportService->monthly($this->monthParam($request));
        $s = $report['summary'];

        $rows = [
            ['LAPORAN KEUANGAN BULANAN - MEJAKU'],
            ['Bulan', $report['month']],
            [],
            ['RINGKASAN'],
            ['Total Pendapatan', $s['total_sales']],
            ['Jumlah Transaksi', $s['transaction_count']],
            ['Hari Aktif Berjualan', $s['active_days']],
            ['Rata-rata per Hari Aktif', $s['average_per_day']],
            ['Rata-rata per Transaksi', $s['average_transaction']],
            ['Penjualan Tunai', $s['cash_sales']],
            ['Penjualan Non-Tunai', $s['non_cash_sales']],
            ['Total Diskon Promo', $s['discount']],
            ['Total Biaya Layanan', $s['service_fee']],
            ['Total Pajak', $s['tax']],
            [],
            ['REKAP HARIAN'],
            ['Tanggal', 'Jumlah Shift', 'Transaksi', 'Pendapatan'],
            ...array_map(fn ($d) => [$d['date'], $d['shift_count'], $d['transaction_count'], $d['total_sales']], $report['days']),
            ['TOTAL', '', $s['transaction_count'], $s['total_sales']],
            [],
            ...$this->breakdownRows($report),
        ];

        return $this->csv("laporan-bulanan-{$report['month']}.csv", $rows);
    }

    private function breakdownRows(array $report): array
    {
        return [
            ['PER METODE BAYAR'],
            ['Metode', 'Transaksi', 'Jumlah'],
            ...array_map(fn ($m) => [$m['label'], $m['count'], $m['amount']], $report['by_method']),
            [],
            ['PER JENIS PESANAN'],
            ['Jenis', 'Transaksi', 'Jumlah'],
            ...array_map(fn ($d) => [$d['label'], $d['count'], $d['amount']], $report['by_delivery_type']),
            [],
            ['MENU TERLARIS'],
            ['Menu', 'Terjual', 'Pendapatan Menu'],
            ...array_map(fn ($t) => [$t['name'], $t['qty'], $t['revenue']], $report['top_items']),
        ];
    }

    /**
     * CSV dengan BOM UTF-8 dan pemisah ";" agar langsung terbuka rapi di
     * Excel berlocale Indonesia.
     */
    private function csv(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function time(?string $iso): string
    {
        return $iso ? Carbon::parse($iso)->setTimezone(config('app.timezone'))->format('d/m/Y H:i') : '-';
    }

    private function dateParam(Request $request): Carbon
    {
        $validated = $request->validate(['date' => 'sometimes|date_format:Y-m-d']);

        return isset($validated['date']) ? Carbon::createFromFormat('Y-m-d', $validated['date']) : Carbon::today();
    }

    private function monthParam(Request $request): Carbon
    {
        $validated = $request->validate(['month' => 'sometimes|date_format:Y-m']);

        return isset($validated['month'])
            ? Carbon::createFromFormat('!Y-m', $validated['month'])
            : Carbon::today()->startOfMonth();
    }
}
