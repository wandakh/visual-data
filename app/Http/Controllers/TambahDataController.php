<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SalesRecord;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TambahDataController extends Controller
{
    public function tampilkanCreateForm(): View
    {
        $user = Auth::user();

        if (!$user->hasValidOrgScope()) {
            abort(403, 'Akun kamu belum memiliki cabang (ORG_CODE). Hubungi Admin.');
        }

        return view('sales.create', [
            'dropdownData' => SalesRecord::dropdownOptions($user),
            'lockedOrgCode' => $user->scopedOrgCode(),
            'title' => 'Input Data',
        ]);
    }

    public function optionsForCustomer(Request $request): \Illuminate\Http\JsonResponse
    {
        $customer = $request->query('customer');
        $user = Auth::user();

        if (!$customer) {
            return response()->json(SalesRecord::dropdownOptions($user));
        }

        return response()->json(SalesRecord::dropdownOptionsForCustomer($customer, $user));
    }

    public function insertdata(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if (!$user->hasValidOrgScope()) {
            abort(403, 'Akun kamu belum memiliki cabang (ORG_CODE). Hubungi Admin.');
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

        $canViewMargin = $user->can('view-margin');
        if ($canViewMargin) {
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
                $rules[$col] = 'required';
            }
        }

        $validated = $request->validate($rules);

        if (!$user->isAdmin()) {
            $validated['ORG_CODE'] = $user->org_code;
        }

        if (!$canViewMargin) {
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
                $validated[$col] = '0';
            }
        }

        $data = SalesRecord::create($validated);

        ActivityLog::record('created', $data->id, Auth::id(), "Tambah data baru #{$data->id} (customer: {$data->NAMA_CUSTOMER})");

        return redirect()->route('database')->with('success', 'Data berhasil ditambahkan');
    }
}
