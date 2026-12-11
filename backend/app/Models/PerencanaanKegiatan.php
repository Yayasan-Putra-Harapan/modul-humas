<?php

namespace App\Models;

use App\Services\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerencanaanKegiatan extends Model
{
    protected $table = 'perencanaan_kegiatan';

    protected $fillable = [
        'nama_kegiatan',
        'tujuan',
        'lingkup',
        'bidang_humas',
        'tahun_perencanaan',
        'referensi_kegiatan_id',
        'unit_pengaju_id',
        'unit_terlibat_ids',
        'tanggal_mulai',
        'tanggal_selesai',
        'waktu_kegiatan',
        'pic_name',
        'pic_user_id',
        'anggaran',
        'lokasi_kegiatan',
        'jumlah_peserta',
        'deskripsi',
        'tautan_dokumentasi',
        'catatan_dokumentasi',
        'penanggung_jawab_dokumentasi',
        'status',
        'tampil_di_publik',
        'pengaju_user_id',
        'catatan_evaluasi',
        'keputusan_evaluasi',
        'rekomendasi_tahun_berikutnya',
    ];

    protected $casts = [
        'unit_terlibat_ids' => 'array',
        'tanggal_mulai' => 'date:Y-m-d',
        'tanggal_selesai' => 'date:Y-m-d',
        'anggaran' => 'decimal:2',
        'tahun_perencanaan' => 'integer',
        'jumlah_peserta' => 'integer',
        'tampil_di_publik' => 'boolean',
    ];

    protected $appends = [
        'checklist_total',
        'checklist_selesai',
        'progres_persen',
    ];

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengaju_user_id');
    }

    public function referensi(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referensi_kegiatan_id');
    }

    public function lanjutan(): HasMany
    {
        return $this->hasMany(self::class, 'referensi_kegiatan_id');
    }

    public function persetujuan(): HasMany
    {
        return $this->hasMany(PersetujuanPerencanaan::class, 'perencanaan_id');
    }

    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistAktivitas::class, 'perencanaan_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function getChecklistTotalAttribute(): int
    {
        if (array_key_exists('checklist_total', $this->attributes)) {
            return (int) $this->attributes['checklist_total'];
        }

        if ($this->relationLoaded('checklist')) {
            return $this->checklist->count();
        }

        return $this->checklist()->count();
    }

    public function getChecklistSelesaiAttribute(): int
    {
        if (array_key_exists('checklist_selesai', $this->attributes)) {
            return (int) $this->attributes['checklist_selesai'];
        }

        if ($this->relationLoaded('checklist')) {
            return $this->checklist->where('is_selesai', true)->count();
        }

        return $this->checklist()->where('is_selesai', true)->count();
    }

    public function getProgresPersenAttribute(): int
    {
        $total = $this->checklist_total;
        if ($total === 0) {
            return $this->status === 'selesai' ? 100 : 0;
        }

        return (int) round(($this->checklist_selesai / $total) * 100);
    }

    /**
     * Scope untuk memfilter data berdasarkan cakupan unit pengguna.
     */
    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        // Humas Yayasan, Ketua Yayasan, dan Admin Modul memiliki akses global ke seluruh unit
        if ($user->hasAnyRole(['humas_yayasan', 'ketua_yayasan', 'admin_modul'])) {
            return $query;
        }

        // Kepala Sekolah melihat kegiatan unit sendiri, lintas unit yang melibatkan unitnya, serta unit Boarding (untuk Kepsek SMP & SMA)
        if ($user->hasRole('kepala_sekolah') && $user->unit_id) {
            $supervisedIds = app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id);

            return $query->where(function (Builder $q) use ($supervisedIds, $user) {
                $q->whereIn('unit_pengaju_id', $supervisedIds)
                    ->orWhereJsonContains('unit_terlibat_ids', (int) $user->unit_id)
                    ->orWhereJsonContains('unit_terlibat_ids', (string) $user->unit_id)
                    ->orWhere('pic_user_id', $user->id);
            });
        }

        // Humas unit melihat kegiatan unit sendiri, lintas unit yang melibatkan unitnya, atau yang ditunjuk sebagai PIC
        return $query->where(function (Builder $q) use ($user) {
            $q->where('unit_pengaju_id', $user->unit_id)
                ->orWhereJsonContains('unit_terlibat_ids', (int) $user->unit_id)
                ->orWhereJsonContains('unit_terlibat_ids', (string) $user->unit_id)
                ->orWhere('pic_user_id', $user->id);
        });
    }
}
