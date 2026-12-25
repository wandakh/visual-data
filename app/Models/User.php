<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Sebelumnya: App\Models\UserNew (nama aneh, sisa dari waktu ada 2 model User).
 * Sekarang dikonsolidasi jadi 1 model User standar, tabel tetap `users`.
 *
 * Pakai SoftDeletes: akun yang "dinonaktifkan" gak dihapus permanen, cuma
 * ditandain deleted_at. Efeknya otomatis gak bisa login lagi (Laravel skip
 * user yang soft-deleted dari query Auth::attempt), tapi riwayat log tetap
 * nyambung ke nama mereka.
 */
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'image',
        'org_code',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public const DEMO_ACCOUNT_EMAILS = [
        'admin@visualdata.test',
        'karyawan.jkt@visualdata.test',
        'karyawan.bdg@visualdata.test',
    ];

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Akun bawaan DemoSeeder dilindungi ketika aplikasi berjalan dalam mode
     * demo publik (DEMO_MODE / SEED_DEMO_DATA=true) agar pengunjung tidak bisa
     * mengunci akses demo dengan mengganti email/password atau menonaktifkannya.
     */
    public function isProtectedDemoAccount(): bool
    {
        if (! config('app.demo_mode', false)) {
            return false;
        }

        return in_array(strtolower((string) $this->email), self::DEMO_ACCOUNT_EMAILS, true);
    }

    /**
     * Karyawan cuma boleh lihat/kelola data ORG_CODE miliknya sendiri.
     * Admin gak kena batasan ini (return null = gak ada filter/global).
     */
    public function scopedOrgCode(): ?string
    {
        if ($this->isAdmin()) {
            return null;
        }

        return filled($this->org_code) ? $this->org_code : null;
    }

    /**
     * Fail-closed check: admin selalu valid, non-admin wajib punya org_code.
     */
    public function hasValidOrgScope(): bool
    {
        return $this->isAdmin() || filled($this->org_code);
    }

    public function canAccessRecord(SalesRecord $record): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return filled($this->org_code) && $record->ORG_CODE === $this->org_code;
    }

    /**
     * Diperbaiki: sebelumnya asset('images/' . $image) bisa jadi broken image
     * kalau user belum pernah upload foto (image masih null). Sekarang ada
     * fallback avatar inisial (generated on-the-fly, gak perlu file tambahan).
     */
    public function profilePhotoUrl(): string
    {
        if ($this->image) {
            if (str_starts_with($this->image, 'profile-photos/')) {
                return asset('storage/'.$this->image);
            }

            return asset('images/'.basename($this->image));
        }

        $initial = htmlspecialchars(mb_strtoupper(mb_substr($this->name ?: '?', 0, 1)), ENT_XML1, 'UTF-8');
        $svg = <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">
            <rect width="100" height="100" rx="50" fill="#6366f1"/>
            <text x="50" y="50" font-size="42" fill="#ffffff" text-anchor="middle" dominant-baseline="central" font-family="sans-serif">{$initial}</text>
        </svg>
        SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
