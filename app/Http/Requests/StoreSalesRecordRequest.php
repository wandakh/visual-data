<?php

namespace App\Http\Requests;

use App\Models\SalesRecord;

class StoreSalesRecordRequest extends SalesRecordRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', SalesRecord::class);
    }
}
