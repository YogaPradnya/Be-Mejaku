<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ShiftController extends Controller
{
    public function __construct(protected ShiftService $shiftService) {}

    /**
     * GET /api/admin/shifts/current — shift aktif + penjualan live (null bila tidak ada).
     */
    public function current(): JsonResponse
    {
        $shift = Shift::current();

        return response()->json([
            'success' => true,
            'data' => $shift ? $this->shiftService->format($shift) : null,
        ]);
    }

    /**
     * POST /api/admin/shifts/open
     */
    public function open(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'opening_cash' => 'required|integer|min:0|max:1000000000',
            'note' => 'sometimes|nullable|string|max:255',
        ]);

        $shift = $this->shiftService->open(
            $request->user('api'),
            (int) $validated['opening_cash'],
            $validated['note'] ?? null,
        );

        $carried = Order::where('shift_id', $shift->id)->whereNotNull('carried_over_from')->count();

        return response()->json([
            'success' => true,
            'message' => 'Shift dibuka. Selamat bekerja!'
                . ($carried ? " {$carried} pesanan belum selesai diteruskan ke shift ini." : ''),
            'data' => $this->shiftService->format($shift),
        ], 201);
    }

    /**
     * POST /api/admin/shifts/close — tutup shift aktif. Hanya pemilik shift
     * atau admin (tutup paksa bila karyawan lupa). Alasan wajib bila ada selisih.
     */
    public function close(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'closing_cash' => 'required|integer|min:0|max:1000000000',
            'difference_reason' => 'sometimes|nullable|string|max:500',
            'note' => 'sometimes|nullable|string|max:255',
        ]);

        $shift = Shift::current();
        $user = $request->user('api');

        if (!$shift) {
            return response()->json(['success' => false, 'message' => 'Tidak ada shift yang sedang aktif.'], 404);
        }

        if ($shift->user_id !== $user->id && !$user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => "Shift ini milik {$shift->user_name}. Hanya pemilik shift atau admin yang bisa menutupnya.",
            ], 403);
        }

        $shift = $this->shiftService->close(
            $shift,
            $user,
            (int) $validated['closing_cash'],
            $validated['difference_reason'] ?? null,
            $validated['note'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Shift ditutup.',
            'data' => $this->shiftService->format($shift),
        ]);
    }

    /**
     * POST /api/admin/shifts/cash-movements — kas masuk/keluar laci shift aktif.
     */
    public function addCashMovement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in([CashMovement::TYPE_IN, CashMovement::TYPE_OUT])],
            'amount' => 'required|integer|min:1|max:1000000000',
            'reason' => 'required|string|max:255',
        ]);

        $shift = Shift::current();
        $user = $request->user('api');

        if (!$shift || ($shift->user_id !== $user->id && !$user->isAdmin())) {
            return response()->json(['success' => false, 'message' => 'Kas hanya bisa dicatat pada shift aktif Anda.'], 403);
        }

        $this->shiftService->addCashMovement($shift, $user, $validated['type'], (int) $validated['amount'], $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => $validated['type'] === CashMovement::TYPE_IN ? 'Kas masuk dicatat.' : 'Kas keluar dicatat.',
            'data' => $this->shiftService->format($shift),
        ], 201);
    }

    /**
     * GET /api/admin/shifts?date=Y-m-d&user_id= — riwayat shift (terbaru dulu).
     * Karyawan hanya melihat shift miliknya sendiri.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d',
            'month' => 'sometimes|date_format:Y-m',
            'user_id' => 'sometimes|integer',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user('api');
        $query = Shift::orderByDesc('opened_at');

        if (!empty($validated['date'])) {
            $day = Carbon::createFromFormat('Y-m-d', $validated['date']);
            $query->whereBetween('opened_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
        } elseif (!empty($validated['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $validated['month']);
            $query->whereBetween('opened_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);
        }

        $userId = $user->isAdmin() ? ($validated['user_id'] ?? null) : $user->id;
        if ($userId) {
            $query->where('user_id', (int) $userId);
        }

        $paginator = $query->paginate($validated['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (Shift $s) => $this->shiftService->format($s))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/admin/shifts/{id} — detail shift (pesanan, transaksi, kas, pembatalan).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $shift = Shift::find($id);
        $user = $request->user('api');

        if (!$shift || (!$user->isAdmin() && $shift->user_id !== $user->id)) {
            return response()->json(['success' => false, 'message' => 'Shift tidak ditemukan.'], 404);
        }

        return response()->json(['success' => true, 'data' => $this->shiftService->detail($shift)]);
    }

    /**
     * GET /api/admin/employee-report?user_id=&month=Y-m
     * Laporan karyawan: rekap shift milik satu karyawan dalam sebulan.
     * Karyawan selalu melihat laporannya sendiri; admin boleh memilih karyawan.
     */
    public function employeeReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'sometimes|integer',
            'month' => 'sometimes|date_format:Y-m',
        ]);

        $user = $request->user('api');
        $target = $user->isAdmin() && !empty($validated['user_id']) ? User::find((int) $validated['user_id']) : $user;

        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }

        $month = !empty($validated['month'])
            ? Carbon::createFromFormat('!Y-m', $validated['month'])
            : Carbon::today()->startOfMonth();

        $shifts = Shift::where('user_id', $target->id)
            ->whereBetween('opened_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderByDesc('opened_at')
            ->get()
            ->map(fn (Shift $s) => $this->shiftService->format($s));

        $closed = $shifts->where('status', Shift::STATUS_CLOSED);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $target->toProfile(),
                'month' => $month->format('Y-m'),
                'summary' => [
                    'shift_count' => $shifts->count(),
                    'total_sales' => (int) $shifts->sum('total_sales'),
                    'transaction_count' => (int) $shifts->sum('transaction_count'),
                    'cash_sales' => (int) $shifts->sum('cash_sales'),
                    'orders_count' => (int) $shifts->sum('orders_count'),
                    'cancelled_count' => (int) $shifts->sum('cancelled_count'),
                    'total_difference' => (int) $closed->sum('cash_difference'),
                    'shifts_with_difference' => $closed->where('cash_difference', '!=', 0)->count(),
                ],
                'shifts' => $shifts->values(),
            ],
        ]);
    }
}
