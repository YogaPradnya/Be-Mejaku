<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kelola akun admin & karyawan (khusus admin).
 */
class AdminUserController extends Controller
{
    /**
     * GET /api/admin/users
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['sometimes', 'string', Rule::in(User::ROLES)],
        ]);

        $users = User::query()
            ->when($validated['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $u->toProfile());

        return response()->json(['success' => true, 'data' => $users]);
    }

    /**
     * POST /api/admin/users
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|max:255',
            'role' => ['sometimes', 'string', Rule::in(User::ROLES)],
            'is_active' => 'sometimes|boolean',
        ]);

        $user = User::create($validated + ['role' => User::ROLE_KARYAWAN]);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat.',
            'data' => $user->toProfile(),
        ], 201);
    }

    /**
     * PUT /api/admin/users/{id} — password opsional (kosong = tidak diganti).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:100',
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'sometimes|nullable|string|min:6|max:255',
            'role' => ['sometimes', 'string', Rule::in(User::ROLES)],
            'is_active' => 'sometimes|boolean',
        ]);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $isSelf = $user->id === $request->user('api')->id;
        $demotesSelf = $isSelf && isset($validated['role']) && $validated['role'] !== User::ROLE_ADMIN;
        $deactivatesSelf = $isSelf && array_key_exists('is_active', $validated) && !$validated['is_active'];

        if ($demotesSelf || $deactivatesSelf) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak bisa menurunkan role atau menonaktifkan akun sendiri.',
            ], 422);
        }

        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil diperbarui.',
            'data' => $user->fresh()->toProfile(),
        ]);
    }

    /**
     * DELETE /api/admin/users/{id}
     * Akun yang pernah memegang shift tidak dihapus agar laporan tetap utuh;
     * nonaktifkan saja.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        if ($user->id === $request->user('api')->id) {
            return response()->json(['success' => false, 'message' => 'Tidak bisa menghapus akun sendiri.'], 422);
        }

        if (Shift::where('user_id', $user->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini memiliki riwayat shift. Nonaktifkan saja agar laporan tetap utuh.',
            ], 409);
        }

        $user->delete();

        return response()->json(['success' => true, 'message' => 'Akun berhasil dihapus.']);
    }
}
