<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan keuangan POS (khusus admin).
 */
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

        return $this->csv("laporan-harian-{$report['date']}.csv", [
            ['LAPORAN KEUANGAN HARIAN - MEJAKU'],
            ['Tanggal', $report['date']],
            [],
            ...$this->commonRows($report),
        ]);
    }

    /**
     * GET /api/admin/reports/monthly/export?month=Y-m — CSV untuk Excel.
     */
    public function exportMonthly(Request $request): StreamedResponse
    {
        $report = $this->reportService->monthly($this->monthParam($request));
        $s = $report['summary'];

        return $this->csv("laporan-bulanan-{$report['month']}.csv", [
            ['LAPORAN KEUANGAN BULANAN - MEJAKU'],
            ['Bulan', $report['month']],
            ['Hari Aktif Berjualan', $s['active_days']],
            ['Rata-rata per Hari Aktif', $s['average_per_day']],
            [],
            ['REKAP HARIAN'],
            ['Tanggal', 'Shift', 'Transaksi', 'Penjualan Kotor', 'Diskon', 'Total Diterima', 'Tunai', 'Non-Tunai', 'Modal Awal', 'Selisih Kas'],
            ...array_map(fn ($d) => [
                $d['date'], $d['shift_count'], $d['transaction_count'], $d['gross_sales'], $d['discount'],
                $d['total_sales'], $d['cash_sales'], $d['non_cash_sales'], $d['opening_cash'], $d['cash_difference'],
            ], $report['days']),
            ['TOTAL', $report['cash_drawer']['totals']['shift_count'], $s['transaction_count'], $s['gross_sales'], $s['discount'],
                $s['total_sales'], $s['cash_sales'], $s['non_cash_sales'], $report['cash_drawer']['totals']['opening_cash'],
                $report['cash_drawer']['totals']['cash_difference']],
            [],
            ...$this->commonRows($report),
        ]);
    }

    private function commonRows(array $report): array
    {
        $s = $report['summary'];
        $drawer = $report['cash_drawer'];
        $t = $drawer['totals'];

        return [
            ['RINGKASAN PENJUALAN'],
            ['Penjualan Kotor (Subtotal Menu)', $s['gross_sales']],
            ['Diskon Promo', -$s['discount']],
            ['Penjualan Bersih', $s['net_sales']],
            ['Biaya Layanan', $s['service_fee']],
            ['Pajak', $s['tax']],
            ['Total Diterima', $s['total_sales']],
            ['Jumlah Transaksi', $s['transaction_count']],
            ['Rata-rata per Transaksi', $s['average_transaction']],
            ['Item Terjual', $s['items_sold']],
            ['Penjualan Tunai', $s['cash_sales']],
            ['Penjualan Non-Tunai', $s['non_cash_sales']],
            ['Pesanan Dibatalkan', $s['cancelled_count'], $s['cancelled_amount']],
            ['Pesanan Belum Dibayar', $s['unpaid_count'], $s['unpaid_amount']],
            [],
            ['KEUNTUNGAN BERSIH OWNER'],
            ['Total Diterima', $report['owner_profit']['total_sales'] ?? 0],
            ['Gaji Bersih Karyawan', -($report['owner_profit']['net_salary'] ?? 0)],
            ['Asuransi / BPJS', -($report['owner_profit']['insurance'] ?? 0)],
            ['Biaya Operasional', -($report['owner_profit']['operational_cost'] ?? 0)],
            ['Keuntungan Bersih', $report['owner_profit']['net_profit'] ?? 0],
            ['Risiko Potongan Gaji', $report['owner_profit']['deduction_risk'] ?? 0],
            [],
            ['RINCIAN BIAYA OPERASIONAL'],
            ['Tanggal', 'Kategori', 'Nama biaya', 'Jumlah', 'Catatan'],
            ...collect($report['payroll']['expenses'] ?? [])->map(fn ($e) => [
                $e['date'],
                $e['category_label'] ?? 'Lainnya',
                $e['title'],
                $e['amount'],
                $e['note'] ?? '',
            ])->all(),
            [],
            ['REKONSILIASI KAS (LACI)'],
            ['Modal Awal', $t['opening_cash']],
            ['+ Penjualan Tunai', $t['cash_sales']],
            ['+ Kas Masuk', $t['cash_in']],
            ['- Kas Keluar', -$t['cash_out']],
            ['= Kas Seharusnya', $t['expected_cash']],
            ['Uang Fisik (shift ditutup)', $t['closing_cash']],
            ['Selisih Kas', $t['cash_difference']],
            [],
            ['PER SHIFT'],
            ['Shift', 'Karyawan', 'Buka', 'Tutup', 'Status', 'Transaksi', 'Penjualan', 'Modal Awal', 'Penjualan Tunai',
                'Kas Masuk', 'Kas Keluar', 'Kas Seharusnya', 'Uang Fisik', 'Selisih', 'Alasan Selisih', 'Ditutup Oleh'],
            ...array_map(fn ($r) => [
                "Shift #{$r['id']}", $r['user']['name'], $this->time($r['opened_at']), $this->time($r['closed_at']),
                $r['status'] === 'open' ? 'Aktif' : 'Ditutup', $r['transaction_count'], $r['total_sales'], $r['opening_cash'],
                $r['cash_sales'], $r['cash_in'], $r['cash_out'], $r['expected_cash'],
                $r['closing_cash'] ?? '-', $r['cash_difference'] ?? '-', $r['difference_reason'] ?? '-', $r['closed_by_name'] ?? '-',
            ], $drawer['shifts']),
            ['Di luar shift', '', '', '', '', $drawer['outside_shift']['transaction_count'], $drawer['outside_shift']['total_sales']],
            [],
            ['KAS MASUK / KELUAR'],
            ['Waktu', 'Shift', 'Jenis', 'Jumlah', 'Keterangan', 'Oleh'],
            ...array_map(fn ($m) => [
                $this->time($m['created_at']), "Shift #{$m['shift_id']}", $m['type'] === 'in' ? 'Masuk' : 'Keluar',
                $m['amount'], $m['reason'], $m['user_name'],
            ], $drawer['cash_movements']),
            [],
            ['PER KARYAWAN'],
            ['Karyawan', 'Jumlah Shift', 'Transaksi', 'Penjualan', 'Penjualan Tunai', 'Total Selisih'],
            ...array_map(fn ($e) => [$e['user_name'], $e['shift_count'], $e['transaction_count'], $e['total_sales'],
                $e['cash_sales'], $e['cash_difference']], $drawer['by_employee']),
            [],
            ['PER METODE BAYAR'],
            ['Metode', 'Transaksi', 'Jumlah'],
            ...array_map(fn ($m) => [$m['label'], $m['count'], $m['amount']], $report['by_method']),
            [],
            ['PER JENIS PESANAN'],
            ['Jenis', 'Transaksi', 'Jumlah'],
            ...array_map(fn ($d) => [$d['label'], $d['count'], $d['amount']], $report['by_delivery_type']),
            [],
            ['PER KATEGORI MENU'],
            ['Kategori', 'Item', 'Penjualan Menu'],
            ...array_map(fn ($c) => [$c['label'], $c['qty'], $c['amount']], $report['by_category']),
            [],
            ['PER JAM'],
            ['Jam', 'Transaksi', 'Jumlah'],
            ...array_map(fn ($h) => [$h['label'], $h['count'], $h['amount']], $report['by_hour']),
            [],
            ['MENU TERLARIS'],
            ['Menu', 'Terjual', 'Penjualan Menu'],
            ...array_map(fn ($t) => [$t['name'], $t['qty'], $t['revenue']], $report['top_items']),
            [],
            ['PEMBATALAN'],
            ['Waktu', 'No. Pesanan', 'Tempat', 'Nilai', 'Dibatalkan Oleh', 'Alasan'],
            ...array_map(fn ($c) => [$this->time($c['cancelled_at']), $c['order_number'], $c['place'], $c['total'],
                $c['cancelled_by'] ?? '-', $c['reason'] ?? '-'], $report['cancellations']),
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
