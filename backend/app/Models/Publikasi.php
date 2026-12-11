<?php

namespace App\Models;

use App\Services\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Publikasi extends Model
{
    protected $table = 'publikasi';

    protected $fillable = [
        'judul_publikasi',
        'slug',
        'isi_publikasi',
        'jenis_publikasi',
        'unit_pengaju_id',
        'cakupan_unit_id',
        'cakupan_boarding',
        'cakupan_unit_ids',
        'pengaju_user_id',
        'status_publikasi',
        'auto_publish',
        'kanal_tayang',
        'tautan_dokumentasi',
        'gambar_path',
        'published_at',
    ];

    protected $casts = [
        'kanal_tayang'     => 'array',
        'cakupan_unit_ids' => 'array',
        'auto_publish'     => 'boolean',
        'published_at'     => 'datetime',
    ];

    protected $appends = ['gambar_url'];

    public function getGambarUrlAttribute(): ?string
    {
        if (!$this->gambar_path) {
            return null;
        }

        if (str_starts_with($this->gambar_path, 'http://') || str_starts_with($this->gambar_path, 'https://')) {
            return $this->gambar_path;
        }

        return url(Storage::disk('public')->url($this->gambar_path));
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengaju_user_id');
    }

    public function persetujuan(): HasMany
    {
        return $this->hasMany(
            PersetujuanPublikasi::class,
            'publikasi_id'
        );
    }

    /**
     * Daftar unit_id Kepala Sekolah penyetuju untuk publikasi ini,
     * atau [] jika publikasi tingkat yayasan (disetujui Ketua Yayasan).
     *
     * @return int[]
     */
    public function resolveApproverUnitIds(): array
    {
        $mdm = app(MasterDataService::class);

        if ($this->cakupan_unit_id && $mdm->isBoardingUnit($this->cakupan_unit_id)) {
            return $mdm->getApproverUnitIdsFor($this->cakupan_unit_id, $this->cakupan_boarding);
        }

        if (is_array($this->cakupan_unit_ids) && count($this->cakupan_unit_ids) > 0) {
            return array_values(array_unique(array_map('intval', $this->cakupan_unit_ids)));
        }

        if ($this->cakupan_unit_id) {
            return $mdm->getApproverUnitIdsFor($this->cakupan_unit_id, $this->cakupan_boarding);
        }

        return [];
    }

    /**
     * Memeriksa apakah user unit tertentu boleh mengakses publikasi ini.
     */
    public function isAccessibleByUnitUser(User $user): bool
    {
        if (!$user->unit_id) {
            return false;
        }

        if ($user->hasRole('kepala_sekolah')) {
            if (is_array($this->cakupan_unit_ids) && count($this->cakupan_unit_ids) > 0) {
                return in_array((int) $user->unit_id, array_map('intval', $this->cakupan_unit_ids), true);
            }

            if ($this->cakupan_unit_id) {
                return in_array((int) $user->unit_id, $this->resolveApproverUnitIds(), true);
            }

            return $this->unit_pengaju_id === $user->unit_id;
        }

        return $this->cakupan_unit_id === $user->unit_id
            || $this->unit_pengaju_id === $user->unit_id
            || (is_array($this->cakupan_unit_ids) && in_array((int) $user->unit_id, array_map('intval', $this->cakupan_unit_ids), true));
    }

    /**
     * Scope untuk membatasi kueri publikasi berdasarkan cakupan unit pengguna.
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
            $unitId = (int) $user->unit_id;
            $mdm = app(MasterDataService::class);
            $boardingIds = array_values(array_diff($mdm->getSupervisedUnitIdsFor($unitId), [$unitId]));

            return $query->where(function (Builder $q) use ($unitId, $boardingIds) {
                // Jika cakupan_unit_ids terisi, cek unit ini terdaftar di dalamnya
                $q->whereJsonContains('cakupan_unit_ids', $unitId)
                    ->orWhereJsonContains('cakupan_unit_ids', (string) $unitId)
                    // Backward-compat untuk data lama yang belum punya cakupan_unit_ids
                    ->orWhere(function (Builder $legacy) use ($unitId, $boardingIds) {
                        $legacy->whereNull('cakupan_unit_ids')
                            ->where(function (Builder $inner) use ($unitId, $boardingIds) {
                                $inner->where('cakupan_unit_id', $unitId)
                                    ->orWhere('unit_pengaju_id', $unitId);
                                if (!empty($boardingIds)) {
                                    $inner->orWhereIn('cakupan_unit_id', $boardingIds);
                                }
                            });
                    });
            });
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('cakupan_unit_id', $user->unit_id)
                ->orWhere('unit_pengaju_id', $user->unit_id)
                ->orWhereJsonContains('cakupan_unit_ids', (int) $user->unit_id)
                ->orWhereJsonContains('cakupan_unit_ids', (string) $user->unit_id);
        });
    }
}
