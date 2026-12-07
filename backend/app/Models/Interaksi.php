<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Interaksi extends Model
{
    protected $table = 'interaksi';

    protected $fillable = [
        'master_stakeholder_id',
        'master_user_id',
        'unit_id',
        'tanggal_interaksi',
        'jenis_interaksi',
        'bidang_humas',
        'topik_interaksi',
        'deskripsi',
        'sumber_interaksi',
        'status',
    ];

    protected $casts = [
        'tanggal_interaksi' => 'datetime:Y-m-d H:i',
    ];

    public function masukan(): HasOne
    {
        return $this->hasOne(Masukan::class, 'interaksi_id');
    }

    /**
     * Scope untuk membatasi kueri interaksi berdasarkan cakupan unit pengguna.
     */
    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        if ($user->hasAnyRole(['humas_yayasan', 'ketua_yayasan', 'admin_modul'])) {
            return $query;
        }

        return $query->where('unit_id', $user->unit_id);
    }
}
