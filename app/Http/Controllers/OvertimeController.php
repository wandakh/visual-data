<?php

namespace App\Http\Controllers;

use App\Models\OvertimeRequest;
use App\Models\UserActivityLog;
use App\Services\AccessWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class OvertimeController extends Controller
{
    public function __construct(private readonly AccessWindow $accessWindow)
    {
    }

    /**
     * Halaman yang muncul buat user biasa yang akses di luar jam kerja
     * dan belum punya akses lembur aktif.
     */
    public function blocked(): View|RedirectResponse
    {
        $user = Auth::user();

        if ($this->accessWindow->canAccessNow($user)) {
            return redirect()->route('database');
        }

        return view('overtime.blocked', [
            'title' => 'Di Luar Jam Kerja',
            'workingHoursLabel' => $this->accessWindow->workingHoursLabel(),
            'pendingOvertime' => OvertimeRequest::pendingFor($user),
            'requiresApproval' => (bool) config('access.overtime_requires_approval', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return redirect()->route('database');
        }

        if ($this->accessWindow->isWithinWorkingHours()) {
            return redirect()->route('database')->with('error', "Saat ini masih dalam jam kerja ({$this->accessWindow->workingHoursLabel()}), tidak perlu mengajukan akses lembur.");
        }

        if ($activeOvertime = $this->accessWindow->activeOvertimeFor($user)) {
            return redirect()->route('database')->with('error', "Kamu masih memiliki akses lembur aktif sampai jam {$activeOvertime->granted_until->format('H:i')}.");
        }

        if (OvertimeRequest::pendingFor($user)) {
            return redirect()->route('overtime.blocked')->with('error', 'Kamu masih memiliki pengajuan lembur yang sedang menunggu persetujuan Admin.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:15|max:480', // maks 8 jam
        ]);

        $requiresApproval = (bool) config('access.overtime_requires_approval', false);

        if ($requiresApproval) {
            OvertimeRequest::create([
                'user_id' => $user->id,
                'reason' => $validated['reason'],
                'duration_minutes' => $validated['duration_minutes'],
                'status' => OvertimeRequest::STATUS_PENDING,
                'granted_until' => now(),
            ]);

            UserActivityLog::record(
                'overtime_request',
                $user->id,
                "{$user->name} mengajukan lembur {$validated['duration_minutes']} menit (menunggu persetujuan Admin) — alasan: {$validated['reason']}"
            );

            return redirect()->route('overtime.blocked')->with('success', 'Pengajuan lembur dikirim dan sedang menunggu persetujuan Admin.');
        }

        $grantedUntil = now()->addMinutes((int) $validated['duration_minutes']);
        OvertimeRequest::create([
            'user_id' => $user->id,
            'reason' => $validated['reason'],
            'duration_minutes' => $validated['duration_minutes'],
            'status' => OvertimeRequest::STATUS_APPROVED,
            'granted_until' => $grantedUntil,
        ]);

        UserActivityLog::record(
            'overtime_request',
            $user->id,
            $user->name . " minta akses lembur {$validated['duration_minutes']} menit — alasan: {$validated['reason']} (berlaku sampai {$grantedUntil->format('H:i')})"
        );

        return redirect()->route('database')->with('success', "Akses lembur diberikan sampai jam {$grantedUntil->format('H:i')}");
    }

    public function approve(OvertimeRequest $overtime): RedirectResponse
    {
        if ($overtime->status !== OvertimeRequest::STATUS_PENDING) {
            return redirect()->route('user-activity-log')->with('error', 'Pengajuan lembur ini sudah diproses sebelumnya.');
        }

        $grantedUntil = now()->addMinutes((int) $overtime->duration_minutes);
        $overtime->update([
            'status' => OvertimeRequest::STATUS_APPROVED,
            'granted_until' => $grantedUntil,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        UserActivityLog::record(
            'overtime_approved',
            Auth::id(),
            Auth::user()->name . " menyetujui lembur {$overtime->user?->name} sampai jam {$grantedUntil->format('H:i')}"
        );

        return redirect()->route('user-activity-log')->with('success', "Pengajuan lembur {$overtime->user?->name} disetujui sampai jam {$grantedUntil->format('H:i')}.");
    }

    public function reject(OvertimeRequest $overtime): RedirectResponse
    {
        if ($overtime->status !== OvertimeRequest::STATUS_PENDING) {
            return redirect()->route('user-activity-log')->with('error', 'Pengajuan lembur ini sudah diproses sebelumnya.');
        }

        $overtime->update([
            'status' => OvertimeRequest::STATUS_REJECTED,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        UserActivityLog::record(
            'overtime_rejected',
            Auth::id(),
            Auth::user()->name . " menolak pengajuan lembur {$overtime->user?->name}"
        );

        return redirect()->route('user-activity-log')->with('success', "Pengajuan lembur {$overtime->user?->name} ditolak.");
    }
}
