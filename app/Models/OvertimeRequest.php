<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OvertimeRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'reason',
        'duration_minutes',
        'status',
        'granted_until',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'granted_until' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public static function activeFor(User $user): ?self
    {
        return static::where('user_id', $user->id)
            ->where('status', self::STATUS_APPROVED)
            ->where('granted_until', '>', now())
            ->latest('granted_until')
            ->first();
    }

    public static function pendingFor(User $user): ?self
    {
        return static::where('user_id', $user->id)
            ->where('status', self::STATUS_PENDING)
            ->latest('id')
            ->first();
    }
}
