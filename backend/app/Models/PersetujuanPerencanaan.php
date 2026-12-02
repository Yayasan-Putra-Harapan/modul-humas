<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersetujuanPerencanaan extends Model
{
    protected $table = 'persetujuan_perencanaan';

    protected $fillable = [
        'perencanaan_id',
        'pejabat_user_id',
        'peran_pejabat',
        'unit_id',
        'status_persetujuan',
        'catatan',
        'tanggal_persetujuan',
    ];

    protected $casts = [
        'tanggal_persetujuan' => 'datetime',
    ];

    public function perencanaan(): BelongsTo
    {
        return $this->belongsTo(PerencanaanKegiatan::class, 'perencanaan_id');
    }

    public function pejabat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pejabat_user_id');
    }
}
