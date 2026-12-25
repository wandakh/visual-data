<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportJob extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'original_filename',
        'stored_path',
        'file_hash',
        'org_code',
        'enforce_org_scope',
        'status',
        'imported_rows',
        'skipped_rows',
        'rejected_rows',
        'message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'enforce_org_scope' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public static function hasCompletedDuplicate(string $fileHash, ?string $orgCode, bool $enforceOrgScope): bool
    {
        return static::where('file_hash', $fileHash)
            ->where('status', self::STATUS_COMPLETED)
            ->where('enforce_org_scope', $enforceOrgScope)
            ->when($enforceOrgScope, fn ($q) => $q->where('org_code', $orgCode))
            ->exists();
    }
}
