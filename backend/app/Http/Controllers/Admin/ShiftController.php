<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Shift;
use App\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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

        return response()->json([
            'success' => true,
            'message' => 'Shift dibuka. Selamat bekerja!',
            'data' => $this->shiftService->format($shift),
        ], 201);
    }

    /**
     * POST /api/admin/shifts/close — tutup shift aktif. Hanya pemilik shift
     * atau admin (tutup paksa bila karyawan lupa).
     */
    public function close(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'closing_cash' => 'required|integer|min:0|max:1000000000',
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

        $shift = $this->shiftService->close($shift, $user, (int) $validated['closing_cash'], $validated['note'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Shift ditutup.',
            'data' => $this->shiftService->format($shift),
        ]);
    }

    /**
     * GET /api/admin/shifts?date=Y-m-d&user_id= — riwayat shift (terbaru dulu).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d',
            'user_id' => 'sometimes|integer',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $query = Shift::orderByDesc('opened_at');

        if (!empty($validated['date'])) {
            $day = Carbon::createFromFormat('Y-m-d', $validated['date']);
            $query->whereBetween('opened_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
        }

        if (!empty($validated['user_id'])) {
            $query->where('user_id', (int) $validated['user_id']);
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
     * GET /api/admin/shifts/{id} — detail shift + daftar transaksinya.
     */
    public function show(int $id): JsonResponse
    {
        $shift = Shift::find($id);

        if (!$shift) {
            return response()->json(['success' => false, 'message' => 'Shift tidak ditemukan.'], 404);
        }

        $payments = Payment::with('order:id,order_number,delivery_type,customer_name')
            ->where('shift_id', $shift->id)
            ->where('status', 'paid')
            ->orderBy('paid_at')
            ->get()
            ->map(fn (Payment $p) => [
                'order_number' => $p->order?->order_number,
                'method' => $p->method,
                'amount' => $p->amount,
                'paid_at' => $p->paid_at?->toISOString(),
                'processed_by' => $p->processed_by,
            ]);

        return response()->json([
            'success' => true,
            'data' => $this->shiftService->format($shift) + ['payments' => $payments],
        ]);
    }
}
