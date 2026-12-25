<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SalesRecord;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DatabaseController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();

        $dropdown['NAMA_CUSTOMER'] = SalesRecord::forUser($user)
            ->select('NAMA_CUSTOMER')->distinct()->pluck('NAMA_CUSTOMER', 'NAMA_CUSTOMER');

        $allowedPerPage = [5, 10, 20, 50, 100];
        $requestedPerPage = (int) $request->input('per_page', 10);
        $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 10;
        $showAll = $request->boolean('show_all');

        $filters = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'customer_name' => $request->input('customer_name'),
            'search' => $request->input('search'),
            'show_all' => $showAll,
        ];

        $baseQuery = fn () => SalesRecord::forUser($user);

        $query = SalesRecord::applyFilters($baseQuery(), $filters, useCreatedAtDefault: true);

        $data = $query->orderBy('id')->paginate($perPage)->withQueryString();

        // Card statistik — dihitung langsung via agregasi SQL di scope filter
        // yang SAMA (tidak memuat ratusan ribu baris ke RAM PHP).
        $hargaJualExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $statsRow = SalesRecord::applyFilters($baseQuery(), $filters, useCreatedAtDefault: true)
            ->selectRaw("COUNT(*) as total_transaksi, COALESCE(SUM({$hargaJualExpr}), 0) as total_pendapatan, COUNT(DISTINCT NAMA_CUSTOMER) as total_customer")
            ->first();

        $stats = [
            'total_transaksi' => (int) ($statsRow->total_transaksi ?? 0),
            'total_pendapatan' => (float) ($statsRow->total_pendapatan ?? 0),
            'total_customer' => (int) ($statsRow->total_customer ?? 0),
        ];

        $defaultHariIni = !$showAll && !$filters['start_date'] && !$filters['end_date'];

        return view('sales.index', [
            'data' => $data,
            'dropdown' => $dropdown,
            'title' => 'Dashboard',
            'request' => $request,
            'showAll' => $showAll,
            'filterActive' => $defaultHariIni,
            'stats' => $stats,
        ]);
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|in:salah_ketik,data_duplikat,data_tidak_valid,lainnya',
            'reason_detail' => 'required_if:reason,lainnya|nullable|string|max:255',
        ]);

        $data = SalesRecord::find($id);

        if (!$data) {
            return redirect()->route('database')->with('error', 'Data tidak ditemukan');
        }

        $label = match ($validated['reason']) {
            'salah_ketik' => 'Salah ketik/input',
            'data_duplikat' => 'Data duplikat',
            'data_tidak_valid' => 'Data tidak valid',
            'lainnya' => 'Lainnya: ' . ($validated['reason_detail'] ?? '-'),
        };

        $data->deleted_reason = $validated['reason'];
        $data->save();
        $data->delete(); // soft delete

        ActivityLog::record('deleted', $id, Auth::id(), "Hapus data #{$id} (customer: {$data->NAMA_CUSTOMER}) — Alasan: {$label}");

        return redirect()->route('database')->with('success', 'Data berhasil dihapus (bisa dipulihkan dalam 24 jam lewat menu Data Terhapus)');
    }

    public function show(int $id): SalesRecord
    {
        $user = auth()->user();
        $data = SalesRecord::findOrFail($id);

        if (!$user->canAccessRecord($data)) {
            abort(403, 'Data ini bukan milik cabang (ORG_CODE) kamu');
        }

        if (!$user->can('view-margin')) {
            $data->makeHidden(SalesRecord::SENSITIVE_FINANCIAL_COLUMNS);
        }

        return $data;
    }

  
    public function trash(Request $request): View
    {
        $kadaluarsa = SalesRecord::onlyTrashed()
            ->where('deleted_at', '<', now()->subDay())
            ->get();

        foreach ($kadaluarsa as $item) {
            ActivityLog::record('deleted', $item->id, null, "Data #{$item->id} (customer: {$item->NAMA_CUSTOMER}) dihapus permanen otomatis setelah 24 jam di trash");
        }

        SalesRecord::onlyTrashed()->where('deleted_at', '<', now()->subDay())->forceDelete();

        $showAll = $request->boolean('show_all');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (!$showAll && !$startDate && !$endDate) {
            $startDate = $endDate = today()->toDateString();
        }

        $query = SalesRecord::onlyTrashed();

        if ($startDate) {
            $query->whereDate('deleted_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('deleted_at', '<=', $endDate);
        }

        $data = (clone $query)->latest('deleted_at')->paginate(15)->withQueryString();

        // Widget rekap: total hapus per alasan
        $rekapAlasan = (clone $query)->selectRaw('deleted_reason, COUNT(*) as total')
            ->groupBy('deleted_reason')
            ->pluck('total', 'deleted_reason');

        return view('sales.trash', [
            'data' => $data,
            'title' => 'Database',
            'showAll' => $showAll,
            'rekapAlasan' => $rekapAlasan,
        ]);
    }

    public function restore(int $id): RedirectResponse
    {
        $data = SalesRecord::onlyTrashed()->find($id);

        if (!$data) {
            return redirect()->route('database.trash')->with('error', 'Data tidak ditemukan di daftar terhapus');
        }

      
        if ($data->deleted_at->lt(now()->subDay())) {
            return redirect()->route('database.trash')->with('error', 'Data ini sudah lebih dari 24 jam di trash, gak bisa dipulihkan lagi');
        }

        $data->restore();

        ActivityLog::record('restored', $id, Auth::id(), "Pulihkan data #{$id} (customer: {$data->NAMA_CUSTOMER})");

        return redirect()->route('database.trash')->with('success', 'Data berhasil dipulihkan');
    }
}
