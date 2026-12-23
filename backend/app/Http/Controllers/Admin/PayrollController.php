<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OperationalExpense;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(protected PayrollService $payrollService) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->periodPayroll($request)['data']]);
    }

    public function exportPayroll(Request $request): StreamedResponse
    {
        $period = $this->periodPayroll($request);
        $data = $period['data'];
        $rows = [
            ['SLIP GAJI KARYAWAN - MEJAKU'],
            ['Periode', $period['label']],
            [$period['key'] === 'month' ? 'Bulan' : 'Tanggal', $period['value']],
            [],
            ['REKAP GAJI'],
            ['Karyawan', 'Gaji Pokok', 'Asuransi', 'Jam Lembur', 'Biaya Lembur', 'Bonus', 'Potongan', 'Gaji Bersih', 'Risiko Potongan'],
            ...array_map(fn (array $e) => [
                $e['user_name'], $e['base_salary'], $e['insurance'], $e['overtime_hours'], $e['overtime_pay'],
                $e['bonus'], $e['deduction'], $e['net_salary'], $e['deduction_risk'],
            ], $data['employees']),
            ['TOTAL', $data['base_salary'], $data['insurance'], '', $data['overtime_pay'], $data['bonus'], $data['deduction'], $data['net_salary'], $data['deduction_risk']],
        ];

        foreach ($data['employees'] as $employee) {
            $rows[] = [];
            $rows = [...$rows, ...$this->slipRows($period, $employee)];
        }

        return $this->csv("slip-gaji-{$period['value']}.csv", $rows);
    }

    public function exportPayrollSlip(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $period = $this->periodPayroll($request);
        $employee = collect($period['data']['employees'])->firstWhere('user_id', $id);
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }

        $slug = Str::slug($employee['user_name']) ?: 'karyawan';

        return $this->csv("slip-gaji-{$slug}-{$period['value']}.csv", $this->slipRows($period, $employee));
    }

    public function exportExpenses(Request $request): StreamedResponse
    {
        $period = $this->periodPayroll($request);
        $data = $period['data'];
        $byCategory = collect($data['expenses'])->groupBy('category_label');

        return $this->csv("biaya-operasional-{$period['value']}.csv", [
            ['BIAYA OPERASIONAL - MEJAKU'],
            ['Periode', $period['label']],
            [$period['key'] === 'month' ? 'Bulan' : 'Tanggal', $period['value']],
            [],
            ['RINCIAN BIAYA'],
            ['Tanggal', 'Kategori', 'Nama biaya', 'Jumlah', 'Catatan', 'Dicatat oleh'],
            ...array_map(fn (array $e) => [
                $e['date'], $e['category_label'], $e['title'], $e['amount'], $e['note'] ?? '', $e['user_name'] ?? '',
            ], $data['expenses']),
            ['TOTAL', '', '', $data['expense_total'], '', ''],
            [],
            ['REKAP KATEGORI'],
            ['Kategori', 'Jumlah'],
            ...$byCategory->map(fn ($rows, $label) => [$label, (int) $rows->sum('amount')])->values()->all(),
            [],
            ['Kas keluar shift', $data['cash_out']],
            ['Total biaya operasional owner', $data['operational_cost']],
        ]);
    }

    public function saveProfile(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if (!$user || $user->role !== User::ROLE_KARYAWAN) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'base_salary' => 'required|integer|min:0',
            'insurance_amount' => 'required|integer|min:0',
            'overtime_rate' => 'required|integer|min:0',
            'deduction_risk' => 'required|integer|min:0',
            'note' => 'nullable|string|max:200',
        ]);

        $profile = $this->payrollService->saveProfile($user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Profil gaji disimpan.',
            'data' => $profile,
        ]);
    }

    public function saveRecord(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'overtime_hours' => 'sometimes|numeric|min:0|max:24',
            'overtime_pay' => 'sometimes|nullable|integer|min:0',
            'bonus' => 'sometimes|integer|min:0',
            'deduction' => 'sometimes|integer|min:0',
            'deduction_risk' => 'sometimes|nullable|integer|min:0',
            'note' => 'nullable|string|max:200',
        ]);

        $user = User::find($validated['user_id']);
        if (!$user || $user->role !== User::ROLE_KARYAWAN) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }

        $record = $this->payrollService->saveRecord($user, $validated['date'], $validated, $request->user('api'));

        return response()->json([
            'success' => true,
            'message' => 'Catatan gaji harian disimpan.',
            'data' => $record,
        ]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'category' => 'sometimes|string|in:' . implode(',', OperationalExpense::CATEGORIES),
            'title' => 'required|string|max:120',
            'amount' => 'required|integer|min:1',
            'note' => 'nullable|string|max:200',
        ]);

        $user = $request->user('api');
        $expense = OperationalExpense::create($validated + [
            'category' => $validated['category'] ?? 'lainnya',
            'user_id' => $user?->id,
            'user_name' => $user?->name,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Biaya operasional dicatat.',
            'data' => $expense,
        ], 201);
    }

    public function destroyExpense(int $id): JsonResponse
    {
        $expense = OperationalExpense::find($id);
        if (!$expense) {
            return response()->json(['success' => false, 'message' => 'Biaya operasional tidak ditemukan.'], 404);
        }

        $expense->delete();

        return response()->json(['success' => true, 'message' => 'Biaya operasional dihapus.']);
    }

    /** @return array{key: string, label: string, value: string, data: array<string, mixed>} */
    private function periodPayroll(Request $request): array
    {
        $validated = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d',
            'month' => 'sometimes|date_format:Y-m',
        ]);

        if (isset($validated['month']) && !isset($validated['date'])) {
            $month = Carbon::createFromFormat('!Y-m', $validated['month']);

            return [
                'key' => 'month',
                'label' => 'Bulanan',
                'value' => $month->format('Y-m'),
                'data' => $this->payrollService->monthly($month),
            ];
        }

        $date = isset($validated['date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['date'])
            : Carbon::today();

        return [
            'key' => 'date',
            'label' => 'Harian',
            'value' => $date->toDateString(),
            'data' => $this->payrollService->daily($date),
        ];
    }

    /** @param array{key: string, label: string, value: string} $period */
    private function slipRows(array $period, array $employee): array
    {
        return [
            ['SLIP GAJI KARYAWAN - MEJAKU'],
            ['Periode', $period['label']],
            [$period['key'] === 'month' ? 'Bulan' : 'Tanggal', $period['value']],
            ['Nama', $employee['user_name']],
            [],
            ['Gaji pokok', $employee['base_salary']],
            ['Asuransi / BPJS', $employee['insurance']],
            ['Jam lembur', $employee['overtime_hours']],
            ['Biaya lembur', $employee['overtime_pay']],
            ['Bonus', $employee['bonus']],
            ['Potongan', $employee['deduction']],
            ['Gaji bersih', $employee['net_salary']],
            ['Risiko potongan gaji', $employee['deduction_risk']],
            ['Biaya tenaga kerja', $employee['labor_cost']],
            ['Catatan', $employee['note'] ?? ''],
        ];
    }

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
}
