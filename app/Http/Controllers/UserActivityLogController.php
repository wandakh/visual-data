<?php

namespace App\Http\Controllers;

use App\Models\OvertimeRequest;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\AccessWindow;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserActivityLogController extends Controller
{
    public function __construct(private readonly AccessWindow $accessWindow)
    {
    }

    public function index(Request $request): View
    {
        $showAll = $request->boolean('show_all');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (!$showAll && !$startDate && !$endDate) {
            $startDate = $endDate = today()->toDateString();
        }

        $applyDateFilter = function ($query) use ($startDate, $endDate) {
            if ($startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            }
        };

    
        $adminRoleIds = User::withTrashed()->role('admin')->pluck('id');
        $karyawanRoleIds = User::withTrashed()->role('user')->pluck('id');

        $adminLoginLogsQuery = UserActivityLog::with('user')
            ->whereIn('action', ['login', 'logout'])
            ->whereIn('user_id', $adminRoleIds);
        $applyDateFilter($adminLoginLogsQuery);
        $adminLoginLogs = $adminLoginLogsQuery->latest('created_at')->paginate(10, ['*'], 'admin_login_page')->withQueryString();

        $userLoginLogsQuery = UserActivityLog::with('user')
            ->whereIn('action', ['login', 'logout', 'overtime_request'])
            ->whereIn('user_id', $karyawanRoleIds);
        $applyDateFilter($userLoginLogsQuery);
        $userLoginLogs = $userLoginLogsQuery->latest('created_at')->paginate(10, ['*'], 'user_login_page')->withQueryString();

        $failedLoginLogsQuery = UserActivityLog::where('action', 'login_failed');
        $applyDateFilter($failedLoginLogsQuery);
        $failedLoginLogs = $failedLoginLogsQuery->latest('created_at')->paginate(10, ['*'], 'failed_login_page')->withQueryString();

        // Rekap harian (selalu HARI INI, gak ikut filter tanggal di atas —
        // ini soal status "sekarang", bukan riwayat). Ngitung akun UNIK,
        // bukan jumlah aktivitas. Eager-loaded agar bebas N+1 query.
        $loginHariIni = UserActivityLog::where('action', 'login')
            ->whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()])
            ->get(['user_id', 'created_at']);

        $userIdUnikLoginHariIni = $loginHariIni->pluck('user_id')->filter()->unique()->values();
        $usersToday = $userIdUnikLoginHariIni->isEmpty()
            ? collect()
            : User::withTrashed()->with('roles')->whereIn('id', $userIdUnikLoginHariIni)->get()->keyBy('id');

        $rekapPerRole = ['admin' => 0, 'user' => 0];
        foreach ($userIdUnikLoginHariIni as $uid) {
            $u = $usersToday->get($uid);
            if (!$u) {
                continue;
            }
            if ($u->hasRole('admin')) {
                $rekapPerRole['admin']++;
            } elseif ($u->hasRole('user')) {
                $rekapPerRole['user']++;
            }
        }

        $totalAdmin = User::role('admin')->count();

        // "Sedang aktif" (heuristik): ada login hari ini, TAPI belum ada
        // logout SETELAH login terakhirnya.
        $jamKerjaSelesai = $this->accessWindow->workEndToday();
        $sedangAktifDiLuarJamKerja = collect();

        if ($userIdUnikLoginHariIni->isNotEmpty() && !$this->accessWindow->isWithinWorkingHours()) {
            $lastLogouts = UserActivityLog::where('action', 'logout')
                ->whereIn('user_id', $userIdUnikLoginHariIni)
                ->whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()])
                ->selectRaw('user_id, MAX(created_at) as last_logout')
                ->groupBy('user_id')
                ->pluck('last_logout', 'user_id');

            $activeOvertimes = OvertimeRequest::whereIn('user_id', $userIdUnikLoginHariIni)
                ->where('status', OvertimeRequest::STATUS_APPROVED)
                ->where('granted_until', '>', now())
                ->orderByDesc('granted_until')
                ->get()
                ->unique('user_id')
                ->keyBy('user_id');

            $latestLogins = $loginHariIni
                ->groupBy('user_id')
                ->map(fn ($rows) => $rows->max('created_at'));

            foreach ($userIdUnikLoginHariIni as $userId) {
                $user = $usersToday->get($userId);
                if (!$user || $user->trashed() || $user->hasRole('admin')) {
                    continue; // admin atau akun nonaktif gak kena batasan jam kerja
                }

                $loginTerakhir = $latestLogins->get($userId);
                $logoutTerakhir = $lastLogouts->get($userId);
                $logoutSetelahnya = $logoutTerakhir && $loginTerakhir && $logoutTerakhir > $loginTerakhir;

                if (!$logoutSetelahnya) {
                    $overtime = $activeOvertimes->get($userId);
                    $sedangAktifDiLuarJamKerja->push([
                        'user' => $user,
                        'auto_logout_at' => $overtime?->granted_until ?? $jamKerjaSelesai,
                    ]);
                }
            }
        }

        $pendingOvertimes = OvertimeRequest::with('user')
            ->where('status', OvertimeRequest::STATUS_PENDING)
            ->latest('id')
            ->get();

        return view('user-activity-log.index', [
            'adminLoginLogs' => $adminLoginLogs,
            'userLoginLogs' => $userLoginLogs,
            'failedLoginLogs' => $failedLoginLogs,
            'title' => 'Log Sesi',
            'showAll' => $showAll,
            'rekapPerRole' => $rekapPerRole,
            'totalAdmin' => $totalAdmin,
            'sedangAktifDiLuarJamKerja' => $sedangAktifDiLuarJamKerja,
            'pendingOvertimes' => $pendingOvertimes,
        ]);
    }
}
