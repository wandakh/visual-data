<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SalesRecord;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UpdateController extends Controller
{
    public function tampilkandata(int $id): View
    {
        $user = Auth::user();
        $data = SalesRecord::findOrFail($id);

        if (!$user->canAccessRecord($data)) {
            abort(403, 'Data ini bukan milik cabang (ORG_CODE) kamu, gak bisa diedit.');
        }

        if (!$user->can('view-margin')) {
            $data->makeHidden(SalesRecord::SENSITIVE_FINANCIAL_COLUMNS);
        }

        return view('sales.edit', [
            'data' => $data,
            'dropdownData' => SalesRecord::dropdownOptions($user),
            'lockedOrgCode' => $user->scopedOrgCode(),
            'title' => 'Update Data',
        ]);
    }

    public function updatedata(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $data = SalesRecord::findOrFail($id);

        if (!$user->canAccessRecord($data)) {
            abort(403, 'Data ini bukan milik cabang (ORG_CODE) kamu, gak bisa diedit.');
        }

        $rules = [
            'Tanggal' => 'required|date',
            'ORG_CODE' => $user->isAdmin() ? 'required' : 'nullable',
            'NAMA_CUSTOMER' => 'required',
            'KODE_PRODUK' => 'required',
            'AMMOUNT' => 'required',
            'HARGA_JUAL' => 'required',
            'TRX' => 'required',
            'TYPE_MITRA' => 'required',
            'AMMOUNT_FIX' => 'required',
            'PRODUK_FIX' => 'required',
            'BUCKET_NAME' => 'required',
            'Type_Produk' => 'required',
            'TYPE_BISNIS' => 'required',
            'REV_INPPN' => 'required',
            'PAJAK' => 'required',
            'REV_EXPPN' => 'required',
            'Hari' => 'required',
            'Bulan' => 'required',
            'KET_PROD' => 'required',
        ];

        if ($user->can('view-margin')) {
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
                $rules[$col] = 'required';
            }
        }

        $validated = $request->validate($rules);

        // Karyawan gak bisa ganti ORG_CODE data ke cabang lain lewat edit.
        if (!$user->isAdmin()) {
            $validated['ORG_CODE'] = $user->org_code;
        }

        $data->update($validated);

        ActivityLog::record('updated', $id, Auth::id(), "Update data #{$id} (customer: {$data->NAMA_CUSTOMER})");

        return redirect()->route('database')->with('success', 'Data berhasil diupdate');
    }
}
