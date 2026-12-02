<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersetujuanPublikasi extends Model
{
    protected $table = 'persetujuan_publikasi';

    protected $fillable = [
        'publikasi_id',
        'pemberi_persetujuan_user_id',
        'status_persetujuan',
        'catatan',
        'tanggal_persetujuan',
    ];

    protected $casts = [
        'tanggal_persetujuan' => 'datetime',
    ];

    public function publikasi(): BelongsTo
    {
        return $this->belongsTo(Publikasi::class, 'publikasi_id');
    }

    public function pemberiPersetujuan(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'pemberi_persetujuan_user_id'
        );
    }
}
