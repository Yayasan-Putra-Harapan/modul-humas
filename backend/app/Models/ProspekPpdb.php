<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspekPpdb extends Model
{
    protected $table = 'prospek_ppdb';

    protected $fillable = [
        'unit_id',
        'pic_user_id',
        'chat_session_id',
        'interaksi_id',
        'nama_calon',
        'asal_sekolah',
        'kontak',
        'sumber',
        'tahap',
        'catatan',
        'jadwal_follow_up',
        'status_follow_up',
        'realisasi_follow_up',
        'tanggal_realisasi',
    ];

    protected function casts(): array
    {
        return [
            'jadwal_follow_up'  => 'datetime',
            'tanggal_realisasi' => 'datetime',
        ];
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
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
