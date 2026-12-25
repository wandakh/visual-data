<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesRecordResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewMargin = (bool) $request->user()?->can('view-margin');

        return [
            'id' => $this->id,
            'Tanggal' => $this->Tanggal,
            'ORG_CODE' => $this->ORG_CODE,
            'NAMA_CUSTOMER' => $this->NAMA_CUSTOMER,
            'KODE_PRODUK' => $this->KODE_PRODUK,
            'AMMOUNT' => $this->AMMOUNT,
            'HARGA_JUAL' => $this->HARGA_JUAL,
            'TRX' => $this->TRX,
            'TYPE_MITRA' => $this->TYPE_MITRA,
            'AMMOUNT_FIX' => $this->AMMOUNT_FIX,
            'PRODUK_FIX' => $this->PRODUK_FIX,
            'BUCKET_NAME' => $this->BUCKET_NAME,
            'Type_Produk' => $this->Type_Produk,
            'TYPE_BISNIS' => $this->TYPE_BISNIS,
            'REV_INPPN' => $this->REV_INPPN,
            'PAJAK' => $this->PAJAK,
            'REV_EXPPN' => $this->REV_EXPPN,
            'HPP' => $this->when($canViewMargin, $this->HPP),
            'TOTAL_HPP_INPPN' => $this->when($canViewMargin, $this->TOTAL_HPP_INPPN),
            'TOTAL_HPP_EXPPN' => $this->when($canViewMargin, $this->TOTAL_HPP_EXPPN),
            'Margin_INPPN' => $this->when($canViewMargin, $this->Margin_INPPN),
            'Margin_EXPPN' => $this->when($canViewMargin, $this->Margin_EXPPN),
            'Hari' => $this->Hari,
            'Bulan' => $this->Bulan,
            'KET_PROD' => $this->KET_PROD,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'deleted_reason' => $this->deleted_reason,
        ];
    }
}
