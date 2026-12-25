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

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:15|max:480', // maks 8 jam
        ]);

        $grantedUntil = now()->addMinutes((int) $validated['duration_minutes']);
        OvertimeRequest::create([
            'user_id' => $user->id,
            'reason' => $validated['reason'],
            'duration_minutes' => $validated['duration_minutes'],
            'granted_until' => $grantedUntil,
        ]);

        UserActivityLog::record(
            'overtime_request',
            $user->id,
            $user->name . " minta akses lembur {$validated['duration_minutes']} menit — alasan: {$validated['reason']} (berlaku sampai {$grantedUntil->format('H:i')})"
        );

        return redirect()->route('database')->with('success', "Akses lembur diberikan sampai jam {$grantedUntil->format('H:i')}");
    }
}
