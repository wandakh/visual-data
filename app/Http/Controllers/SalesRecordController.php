<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSalesRecordRequest;
use App\Http\Requests\UpdateSalesRecordRequest;
use App\Http\Resources\SalesRecordResource;
use App\Models\ActivityLog;
use App\Models\ImportJob;
use App\Models\SalesRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Resourceful controller terpadu untuk seluruh operasi CRUD, dropdown opsi,
 * dan manajemen trash SalesRecord (menggabungkan DatabaseController,
 * TambahDataController, dan UpdateController lama).
 */
class SalesRecordController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();

        $dropdown['NAMA_CUSTOMER'] = SalesRecord::forUser($user)
            ->select('NAMA_CUSTOMER')->distinct()->orderBy('NAMA_CUSTOMER')->pluck('NAMA_CUSTOMER', 'NAMA_CUSTOMER');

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

        $data = SalesRecord::applyFilters($baseQuery(), $filters, useCreatedAtDefault: true)
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        $hargaJualExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $statsRow = SalesRecord::applyFilters($baseQuery(), $filters, useCreatedAtDefault: true)
            ->selectRaw("COUNT(*) as total_transaksi, COALESCE(SUM({$hargaJualExpr}), 0) as total_pendapatan, COUNT(DISTINCT NAMA_CUSTOMER) as total_customer")
            ->first();

        $stats = [
            'total_transaksi' => (int) ($statsRow->total_transaksi ?? 0),
            'total_pendapatan' => (float) ($statsRow->total_pendapatan ?? 0),
            'total_customer' => (int) ($statsRow->total_customer ?? 0),
        ];

        $defaultHariIni = ! $showAll && ! $filters['start_date'] && ! $filters['end_date'];

        $latestImportJob = ImportJob::where('user_id', $user->id)
            ->where(function ($q) {
                $q->whereIn('status', [ImportJob::STATUS_PENDING, ImportJob::STATUS_PROCESSING])
                    ->orWhere('finished_at', '>=', now()->subMinutes(10));
            })
            ->latest('id')
            ->first();

        return view('sales.index', [
            'data' => $data,
            'dropdown' => $dropdown,
            'title' => 'Dashboard',
            'request' => $request,
            'showAll' => $showAll,
            'filterActive' => $defaultHariIni,
            'stats' => $stats,
            'latestImportJob' => $latestImportJob,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', SalesRecord::class);

        $user = Auth::user();

        return view('sales.create', [
            'dropdownData' => SalesRecord::dropdownOptions($user),
            'lockedOrgCode' => $user->scopedOrgCode(),
            'title' => 'Input Data',
        ]);
    }

    public function store(StoreSalesRecordRequest $request): RedirectResponse
    {
        $data = SalesRecord::create($request->salesPayload(defaultMissingSensitiveToZero: true));

        ActivityLog::record('created', $data->id, Auth::id(), "Tambah data baru #{$data->id} (customer: {$data->NAMA_CUSTOMER})");

        return redirect()->route('database')->with('success', 'Data berhasil ditambahkan');
    }

    public function show(SalesRecord $record): SalesRecordResource
    {
        Gate::authorize('view', $record);

        return new SalesRecordResource($record);
    }

    public function edit(SalesRecord $record): View
    {
        Gate::authorize('update', $record);

        $user = Auth::user();
        if (! $user->can('view-margin')) {
            $record->makeHidden(SalesRecord::SENSITIVE_FINANCIAL_COLUMNS);
        }

        return view('sales.edit', [
            'data' => $record,
            'dropdownData' => SalesRecord::dropdownOptions($user),
            'lockedOrgCode' => $user->scopedOrgCode(),
            'title' => 'Update Data',
        ]);
    }

    public function update(UpdateSalesRecordRequest $request, SalesRecord $record): RedirectResponse
    {
        $record->update($request->salesPayload(defaultMissingSensitiveToZero: false));

        ActivityLog::record('updated', $record->id, Auth::id(), "Update data #{$record->id} (customer: {$record->NAMA_CUSTOMER})");

        return redirect()->route('database')->with('success', 'Data berhasil diupdate');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|in:salah_ketik,data_duplikat,data_tidak_valid,lainnya',
            'reason_detail' => 'required_if:reason,lainnya|nullable|string|max:255',
        ]);

        $data = SalesRecord::find($id);

        if (! $data) {
            return redirect()->route('database')->with('error', 'Data tidak ditemukan');
        }

        Gate::authorize('delete', $data);

        $label = match ($validated['reason']) {
            'salah_ketik' => 'Salah ketik/input',
            'data_duplikat' => 'Data duplikat',
            'data_tidak_valid' => 'Data tidak valid',
            'lainnya' => 'Lainnya: '.($validated['reason_detail'] ?? '-'),
        };

        $data->deleted_reason = $validated['reason'];
        $data->save();
        $data->delete();

        ActivityLog::record('deleted', $id, Auth::id(), "Hapus data #{$id} (customer: {$data->NAMA_CUSTOMER}) — Alasan: {$label}");

        return redirect()->route('database')->with('success', 'Data berhasil dihapus (bisa dipulihkan dalam 24 jam lewat menu Data Terhapus)');
    }

    public function optionsForCustomer(Request $request): JsonResponse
    {
        $customer = $request->query('customer');
        $user = Auth::user();

        if (! $customer) {
            return response()->json(SalesRecord::dropdownOptions($user));
        }

        return response()->json(SalesRecord::dropdownOptionsForCustomer($customer, $user));
    }

    public function trash(Request $request): View
    {
        SalesRecord::purgeExpiredTrash();

        $showAll = $request->boolean('show_all');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (! $showAll && ! $startDate && ! $endDate) {
            $startDate = $endDate = today()->toDateString();
        }

        $query = SalesRecord::onlyTrashed()->forUser(Auth::user());

        if ($startDate) {
            $query->whereDate('deleted_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('deleted_at', '<=', $endDate);
        }

        $data = (clone $query)->latest('deleted_at')->paginate(15)->withQueryString();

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

        if (! $data) {
            return redirect()->route('database.trash')->with('error', 'Data tidak ditemukan di daftar terhapus');
        }

        Gate::authorize('restore', $data);

        if ($data->deleted_at->lt(now()->subDay())) {
            return redirect()->route('database.trash')->with('error', 'Data ini sudah lebih dari 24 jam di trash, gak bisa dipulihkan lagi');
        }

        $data->restore();

        ActivityLog::record('restored', $id, Auth::id(), "Pulihkan data #{$id} (customer: {$data->NAMA_CUSTOMER})");

        return redirect()->route('database.trash')->with('success', 'Data berhasil dipulihkan');
    }
}
