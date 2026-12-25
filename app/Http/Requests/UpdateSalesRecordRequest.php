<?php

namespace App\Http\Requests;

use App\Models\SalesRecord;

class UpdateSalesRecordRequest extends SalesRecordRequest
{
    public function authorize(): bool
    {
        $record = $this->route('record');

        return $record instanceof SalesRecord
            && (bool) $this->user()?->can('update', $record);
    }
}
