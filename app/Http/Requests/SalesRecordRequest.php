<?php

namespace App\Http\Requests;

use App\Models\SalesRecord;
use Illuminate\Foundation\Http\FormRequest;

abstract class SalesRecordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();

        $rules = [
            'Tanggal' => ['required', 'date'],
            'ORG_CODE' => [$user->isAdmin() ? 'required' : 'nullable', 'string', 'max:255'],
            'NAMA_CUSTOMER' => ['required', 'string', 'max:255'],
            'KODE_PRODUK' => ['required', 'string', 'max:255'],
            'AMMOUNT' => ['required', 'string', 'max:255'],
            'HARGA_JUAL' => ['required', 'string', 'max:255'],
            'TRX' => ['required', 'string', 'max:255'],
            'TYPE_MITRA' => ['required', 'string', 'max:255'],
            'AMMOUNT_FIX' => ['required', 'string', 'max:255'],
            'PRODUK_FIX' => ['required', 'string', 'max:255'],
            'BUCKET_NAME' => ['required', 'string', 'max:255'],
            'Type_Produk' => ['required', 'string', 'max:255'],
            'TYPE_BISNIS' => ['required', 'string', 'max:255'],
            'REV_INPPN' => ['required', 'string', 'max:255'],
            'PAJAK' => ['required', 'string', 'max:255'],
            'REV_EXPPN' => ['required', 'string', 'max:255'],
            'Hari' => ['required', 'string', 'max:255'],
            'Bulan' => ['required', 'string', 'max:255'],
            'KET_PROD' => ['required', 'string', 'max:255'],
        ];

        if ($user->can('view-margin')) {
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $column) {
                $rules[$column] = ['required', 'string', 'max:255'];
            }
        }

        return $rules;
    }

    /**
     * Kembalikan payload siap simpan dengan ORG_CODE terkunci untuk Karyawan
     * dan kolom HPP/Margin aman untuk user tanpa permission view-margin.
     *
     * @return array<string, mixed>
     */
    public function salesPayload(bool $defaultMissingSensitiveToZero): array
    {
        $user = $this->user();
        $validated = $this->validated();

        if (! $user->isAdmin()) {
            $validated['ORG_CODE'] = $user->org_code;
        }

        if (! $user->can('view-margin') && $defaultMissingSensitiveToZero) {
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $column) {
                $validated[$column] = '0';
            }
        }

        return $validated;
    }
}
