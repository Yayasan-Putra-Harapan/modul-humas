<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TindakLanjut extends Model
{
    protected $table = 'tindak_lanjut';

    protected $fillable = [
        'masukan_id',
        'master_user_id',
        'tanggal_tindak_lanjut',
        'deskripsi_tindak_lanjut',
        'hasil_tindak_lanjut',
        'status',
    ];

    public function masukan(): BelongsTo
    {
        return $this->belongsTo(Masukan::class, 'masukan_id');
    }
}
