<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistAktivitas extends Model
{
    protected $table = 'checklist_aktivitas';

    protected $fillable = [
        'perencanaan_id',
        'judul_tugas',
        'tahap',
        'penanggung_jawab',
        'batas_waktu',
        'is_selesai',
        'selesai_pada',
        'selesai_oleh_user_id',
        'catatan',
        'urutan',
    ];

    protected $casts = [
        'batas_waktu'  => 'date:Y-m-d',
        'is_selesai'   => 'boolean',
        'selesai_pada' => 'datetime',
        'urutan'       => 'integer',
    ];

    public function perencanaan(): BelongsTo
    {
        return $this->belongsTo(PerencanaanKegiatan::class, 'perencanaan_id');
    }

    public function diselesaikanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selesai_oleh_user_id');
    }
}
