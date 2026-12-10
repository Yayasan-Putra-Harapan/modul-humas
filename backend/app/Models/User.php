<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
        'mdm_karyawan_id',
        'sso_sub',
        'unit_id',
        'role',
        'wajib_ganti_password',
        'akses_aktif',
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
            'wajib_ganti_password' => 'boolean',
            'akses_aktif' => 'boolean',
        ];
    }

    public function isYayasanScope(): bool
    {
        return $this->hasAnyRole(['humas_yayasan', 'ketua_yayasan', 'admin_modul']);
    }

    public function isUnitScope(): bool
    {
        return $this->hasAnyRole(['humas_unit', 'kepala_sekolah']);
    }
}
