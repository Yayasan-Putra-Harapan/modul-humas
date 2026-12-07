<?php

namespace App\Models;

use App\Services\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Masukan extends Model
{
    protected $table = 'masukan';

    protected $fillable = [
        'interaksi_id',
        'tiket_wali_murid_id',
        'jenis_masukan',
        'judul_masukan',
        'isi_masukan',
        'sumber_masukan',
        'nama_pengirim',
        'kontak_pengirim',
        'prioritas',
        'status_masukan',
        'arahan_pimpinan',
        'pemberi_arahan_user_id',
    ];

    protected $appends = ['is_sla_overdue'];

    /**
     * Penanda SLA (>24 jam belum ditindaklanjuti untuk prioritas tinggi/mendesak).
     */
    public function getIsSlaOverdueAttribute(): bool
    {
        return $this->status_masukan === 'baru'
            && in_array($this->prioritas, ['tinggi', 'mendesak'], true)
            && $this->created_at !== null
            && $this->created_at->lte(now()->subHours(24));
    }

    public function interaksi(): BelongsTo
    {
        return $this->belongsTo(Interaksi::class, 'interaksi_id');
    }

    public function chatSessions(): HasMany
    {
        return $this->hasMany(ChatSession::class, 'masukan_id');
    }

    public function tindakLanjut(): HasMany
    {
        return $this->hasMany(TindakLanjut::class, 'masukan_id');
    }

    public function pemberiArahan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pemberi_arahan_user_id');
    }

    /**
     * Scope untuk membatasi kueri masukan berdasarkan cakupan unit pengguna.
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

        if ($user->hasRole('kepala_sekolah') && $user->unit_id) {
            $supervisedIds = app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id);

            return $query->whereHas('interaksi', function (Builder $q) use ($supervisedIds) {
                $q->whereIn('unit_id', $supervisedIds);
            });
        }

        return $query->whereHas('interaksi', function (Builder $q) use ($user) {
            $q->where('unit_id', $user->unit_id);
        });
    }
}
