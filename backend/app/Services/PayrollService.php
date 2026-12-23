<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\OperationalExpense;
use App\Models\PayrollRecord;
use App\Models\SalaryProfile;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Gaji operasional toko dan keuntungan bersih owner.
 *
 * Gaji bersih = gaji pokok + biaya lembur + bonus - potongan.
 * Asuransi/BPJS dihitung terpisah sebagai biaya tenaga kerja.
 * Keuntungan bersih owner = total diterima - gaji bersih - asuransi - biaya operasional.
 */
class PayrollService
{
    public function daily(Carbon $date): array
    {
        $day = $date->copy()->startOfDay();

        return [
            'period' => 'daily',
            'date' => $day->toDateString(),
            'employees' => $this->employeeRows($day, $day),
            'expenses' => $this->expenseRows($day, $day),
        ] + $this->totals($day, $day);
    }

    public function monthly(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        return [
            'period' => 'monthly',
            'month' => $start->format('Y-m'),
            'employees' => $this->employeeRows($start, $end),
            'expenses' => $this->expenseRows($start, $end),
        ] + $this->totals($start, $end);
    }

    public function ownerProfit(Carbon $start, Carbon $end, int $totalSales): array
    {
        $payroll = $this->totals($start, $end);

        return [
            'total_sales' => $totalSales,
            'net_salary' => $payroll['net_salary'],
            'insurance' => $payroll['insurance'],
            'labor_cost' => $payroll['labor_cost'],
            'operational_cost' => $payroll['operational_cost'],
            'cash_out' => $payroll['cash_out'],
            'expense_total' => $payroll['expense_total'],
            'deduction_risk' => $payroll['deduction_risk'],
            'net_profit' => $totalSales - $payroll['labor_cost'] - $payroll['operational_cost'],
            'net_profit_after_risk' => $totalSales - $payroll['labor_cost'] - $payroll['operational_cost'] - $payroll['deduction_risk'],
        ];
    }

    public function saveProfile(User $user, array $data): SalaryProfile
    {
        return SalaryProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'base_salary' => (int) ($data['base_salary'] ?? 0),
                'insurance_amount' => (int) ($data['insurance_amount'] ?? 0),
                'overtime_rate' => (int) ($data['overtime_rate'] ?? 0),
                'deduction_risk' => (int) ($data['deduction_risk'] ?? 0),
                'note' => $data['note'] ?? null,
            ]
        );
    }

    public function saveRecord(User $user, string $date, array $data, ?User $actor = null): PayrollRecord
    {
        $profile = SalaryProfile::where('user_id', $user->id)->first();
        $hours = (float) ($data['overtime_hours'] ?? 0);
        $overtimePay = array_key_exists('overtime_pay', $data) && $data['overtime_pay'] !== null
            ? (int) $data['overtime_pay']
            : (int) round($hours * (int) ($profile?->overtime_rate ?? 0));

        return PayrollRecord::updateOrCreate(
            ['user_id' => $user->id, 'date' => $date],
            [
                'overtime_hours' => $hours,
                'overtime_pay' => $overtimePay,
                'bonus' => (int) ($data['bonus'] ?? 0),
                'deduction' => (int) ($data['deduction'] ?? 0),
                'deduction_risk' => array_key_exists('deduction_risk', $data) ? $data['deduction_risk'] : null,
                'note' => $data['note'] ?? null,
                'updated_by' => $actor?->id,
            ]
        );
    }

    private function totals(Carbon $start, Carbon $end): array
    {
        $employees = $this->employeeRows($start, $end);
        $expenses = $this->expenseRows($start, $end);
        $cashOut = $this->cashOut($start, $end);
        $expenseTotal = (int) collect($expenses)->sum('amount');
        $netSalary = (int) collect($employees)->sum('net_salary');
        $insurance = (int) collect($employees)->sum('insurance');

        return [
            'base_salary' => (int) collect($employees)->sum('base_salary'),
            'overtime_pay' => (int) collect($employees)->sum('overtime_pay'),
            'bonus' => (int) collect($employees)->sum('bonus'),
            'deduction' => (int) collect($employees)->sum('deduction'),
            'insurance' => $insurance,
            'net_salary' => $netSalary,
            'deduction_risk' => (int) collect($employees)->sum('deduction_risk'),
            'labor_cost' => $netSalary + $insurance,
            'cash_out' => $cashOut,
            'expense_total' => $expenseTotal,
            'operational_cost' => $cashOut + $expenseTotal,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function employeeRows(Carbon $start, Carbon $end): array
    {
        $users = User::where('role', User::ROLE_KARYAWAN)->orderBy('name')->get();
        $profiles = SalaryProfile::whereIn('user_id', $users->pluck('id')->all())->get()->keyBy('user_id');
        $records = PayrollRecord::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('user_id');

        $daily = $start->isSameDay($end);

        return $users->map(function (User $user) use ($profiles, $records, $start, $daily) {
            $profile = $profiles->get($user->id);
            $rows = $records->get($user->id, collect());

            return $daily
                ? $this->dailyEmployee($user, $profile, $rows->first(), $start)
                : $this->monthlyEmployee($user, $profile, $rows, $start);
        })->values()->all();
    }

    private function dailyEmployee(User $user, ?SalaryProfile $profile, ?PayrollRecord $record, Carbon $day): array
    {
        $days = $day->daysInMonth;
        $base = $this->share((int) ($profile?->base_salary ?? 0), $days);
        $insurance = $this->share((int) ($profile?->insurance_amount ?? 0), $days);
        $hours = (float) ($record?->overtime_hours ?? 0);
        $overtime = $record
            ? (int) $record->overtime_pay
            : 0;
        $bonus = (int) ($record?->bonus ?? 0);
        $deduction = (int) ($record?->deduction ?? 0);
        $risk = $record && $record->deduction_risk !== null
            ? (int) $record->deduction_risk
            : $this->share((int) ($profile?->deduction_risk ?? 0), $days);

        return $this->formatEmployee($user, $profile, [
            'base_salary' => $base,
            'insurance' => $insurance,
            'overtime_hours' => $hours,
            'overtime_pay' => $overtime,
            'bonus' => $bonus,
            'deduction' => $deduction,
            'deduction_risk' => $risk,
            'note' => $record?->note,
            'record_id' => $record?->id,
        ]);
    }

    private function monthlyEmployee(User $user, ?SalaryProfile $profile, Collection $records, Carbon $month): array
    {
        $overtime = (int) $records->sum('overtime_pay');
        $bonus = (int) $records->sum('bonus');
        $deduction = (int) $records->sum('deduction');
        $hours = (float) $records->sum('overtime_hours');
        $risk = (int) ($profile?->deduction_risk ?? 0);

        return $this->formatEmployee($user, $profile, [
            'base_salary' => (int) ($profile?->base_salary ?? 0),
            'insurance' => (int) ($profile?->insurance_amount ?? 0),
            'overtime_hours' => $hours,
            'overtime_pay' => $overtime,
            'bonus' => $bonus,
            'deduction' => $deduction,
            'deduction_risk' => $risk,
            'note' => $profile?->note,
            'record_id' => null,
        ]);
    }

    private function formatEmployee(User $user, ?SalaryProfile $profile, array $row): array
    {
        $net = $row['base_salary'] + $row['overtime_pay'] + $row['bonus'] - $row['deduction'];

        return [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'is_active' => (bool) $user->is_active,
            'monthly_base_salary' => (int) ($profile?->base_salary ?? 0),
            'monthly_insurance' => (int) ($profile?->insurance_amount ?? 0),
            'overtime_rate' => (int) ($profile?->overtime_rate ?? 0),
            'monthly_deduction_risk' => (int) ($profile?->deduction_risk ?? 0),
            'base_salary' => $row['base_salary'],
            'insurance' => $row['insurance'],
            'overtime_hours' => $row['overtime_hours'],
            'overtime_pay' => $row['overtime_pay'],
            'bonus' => $row['bonus'],
            'deduction' => $row['deduction'],
            'net_salary' => $net,
            'deduction_risk' => $row['deduction_risk'],
            'labor_cost' => $net + $row['insurance'],
            'note' => $row['note'],
            'record_id' => $row['record_id'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function expenseRows(Carbon $start, Carbon $end): array
    {
        return OperationalExpense::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(function (OperationalExpense $e) {
                $category = in_array($e->category, OperationalExpense::CATEGORIES, true)
                    ? $e->category
                    : 'lainnya';

                return [
                    'id' => $e->id,
                    'date' => $e->date,
                    'category' => $category,
                    'category_label' => OperationalExpense::CATEGORY_LABELS[$category],
                    'title' => $e->title,
                    'amount' => (int) $e->amount,
                    'note' => $e->note,
                    'user_name' => $e->user_name,
                ];
            })
            ->values()
            ->all();
    }

    private function cashOut(Carbon $start, Carbon $end): int
    {
        return (int) CashMovement::where('type', CashMovement::TYPE_OUT)
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');
    }

    private function share(int $monthly, int $days): int
    {
        return $days > 0 ? (int) round($monthly / $days) : 0;
    }
}
