<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgendaRelasi extends Model
{
    protected $table = 'agenda_relasi';

    protected $fillable = [
        'unit_id',
        'pic_user_id',
        'interaksi_id',
        'master_stakeholder_id',
        'master_vendor_id',
        'tipe_stakeholder',
        'nama_stakeholder',
        'kontak',
        'judul_agenda',
        'tujuan',
        'tanggal_jadwal',
        'lokasi_atau_kanal',
        'status',
        'tanggal_realisasi',
        'hasil_realisasi',
        'nilai_dukungan',
        'rencana_tindak_lanjut',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_jadwal'    => 'datetime',
            'tanggal_realisasi' => 'datetime',
            'nilai_dukungan'    => 'decimal:2',
        ];
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function interaksi(): BelongsTo
    {
        return $this->belongsTo(Interaksi::class, 'interaksi_id');
    }

    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user || $user->isYayasanScope()) {
            return $query;
        }

        return $query->where('unit_id', $user->unit_id);
    }
}
