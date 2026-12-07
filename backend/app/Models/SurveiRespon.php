<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiRespon extends Model
{
    protected $table = 'survei_respon';

    protected $fillable = [
        'survei_id',
        'nama_responden',
        'peran_responden',
        'kontak_responden',
        'master_stakeholder_id',
        'jawaban',
        'rata_rata_skor',
    ];

    protected $casts = [
        'jawaban'        => 'array',
        'rata_rata_skor' => 'float',
    ];

    public function survei(): BelongsTo
    {
        return $this->belongsTo(Survei::class, 'survei_id');
    }
}
