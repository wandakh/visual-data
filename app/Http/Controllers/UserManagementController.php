<?php

namespace App\Http\Controllers;

use App\Models\SalesRecord;
use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(): View
    {
        // Ambil data user aktif (yang tidak di-soft delete)
        $activeUsers = User::withoutTrashed()
            ->with('roles')
            ->orderBy('name')
            ->paginate(10, ['*'], 'active_page');

        // Ambil data user nonaktif (yang sudah di-soft delete / trashed)
        $inactiveUsers = User::onlyTrashed()
            ->with('roles')
            ->orderBy('name')
            ->paginate(10, ['*'], 'inactive_page');

        return view('user-management.index', [
            'activeUsers' => $activeUsers,
            'inactiveUsers' => $inactiveUsers,
            'title' => 'Pengaturan',
        ]);
    }

    public function create(): View
    {
        $orgCodes = SalesRecord::query()->select('ORG_CODE')->distinct()->orderBy('ORG_CODE')->pluck('ORG_CODE');

        return view('user-management.create', [
            'orgCodes' => $orgCodes,
            'title' => 'Kelola User',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'role' => 'required|in:admin,user',
            'org_code' => 'required_if:role,user|nullable|string|max:255',
        ]);

        $orgCode = $validated['role'] === 'user' ? $validated['org_code'] : null;

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'org_code' => $orgCode,
        ]);

        $user->assignRole($validated['role']);

        $roleLabel = $validated['role'] === 'admin' ? 'Admin' : 'Karyawan';
        $orgInfo = $orgCode ? " (ORG_CODE: {$orgCode})" : '';

        UserActivityLog::record(
            'user_created',
            Auth::id(),
            Auth::user()->name . " membuat akun {$user->name} ({$user->email}) sebagai {$roleLabel}{$orgInfo}"
        );

        return redirect()->route('user-management.index')->with('success', "Akun {$user->name} berhasil dibuat sebagai {$roleLabel}");
    }

    /**
     * Khusus buat nge-set/ganti ORG_CODE user yang udah ada (penting buat
     * akun lama yang dibuat sebelum fitur ORG_CODE ada).
     */
    public function updateOrgCode(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'org_code' => $user->isAdmin() ? 'nullable|string|max:255' : 'required|string|max:255',
        ]);

        $oldOrg = $user->org_code ?? '-';
        $newOrg = $user->isAdmin() ? ($validated['org_code'] ?? null) : $validated['org_code'];

        $user->update(['org_code' => $newOrg]);

        UserActivityLog::record(
            'user_org_updated',
            Auth::id(),
            Auth::user()->name . " mengubah ORG_CODE {$user->name} dari {$oldOrg} ke " . ($newOrg ?? '-')
        );

        return redirect()->route('user-management.index')->with('success', "ORG_CODE {$user->name} berhasil diupdate");
    }

    /**
     * Nonaktifkan akun (soft delete) — buat karyawan resign. Gak bisa login
     * lagi, tapi riwayat log-nya tetap aman/nyambung ke nama mereka.
     */
    public function deactivate(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('user-management.index')->with('error', 'Gak bisa nonaktifin akun sendiri');
        }

        $user->delete(); // soft delete

        UserActivityLog::record(
            'user_deactivated',
            Auth::id(),
            Auth::user()->name . " menonaktifkan akun {$user->name} ({$user->email})"
        );

        return redirect()->route('user-management.index')->with('success', "Akun {$user->name} berhasil dinonaktifkan");
    }

    public function reactivate(int $id): RedirectResponse
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();

        UserActivityLog::record(
            'user_reactivated',
            Auth::id(),
            Auth::user()->name . " mengaktifkan kembali akun {$user->name} ({$user->email})"
        );

        return redirect()->route('user-management.index')->with('success', "Akun {$user->name} berhasil diaktifkan lagi");
    }
}
