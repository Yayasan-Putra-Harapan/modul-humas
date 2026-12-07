<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatSession extends Model
{
    protected $table = 'chat_sessions';

    protected $fillable = [
        'kode_sesi',
        'interaksi_id',
        'masukan_id',
        'unit_id',
        'master_stakeholder_id',
        'external_wali_ref',
        'external_anak_ref',
        'nama_pengirim',
        'tipe_pengirim',
        'kontak_pengirim',
        'topik',
        'kategori',
        'assigned_user_id',
        'status',
        'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function interaksi(): BelongsTo
    {
        return $this->belongsTo(Interaksi::class, 'interaksi_id');
    }

    public function masukan(): BelongsTo
    {
        return $this->belongsTo(Masukan::class, 'masukan_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'chat_session_id')->orderBy('created_at');
    }

    /**
     * Sinkronkan sesi Live Chat ini ke tabel Interaksi secara otomatis (1-to-1, tanpa duplikasi).
     */
    public function syncToInteraksi(?int $actorUserId = null): Interaksi
    {
        $ringkasan = $this->messages()
            ->whereIn('sender_type', ['stakeholder', 'humas'])
            ->get()
            ->map(fn ($m) => "[{$m->sender_name}]: {$m->pesan}")
            ->implode("\n");

        $deskripsi = "Live Chat {$this->kode_sesi} ({$this->nama_pengirim})"
            . ($ringkasan ? ":\n{$ringkasan}" : '');

        if ($this->interaksi_id && $this->interaksi) {
            $this->interaksi->update(['deskripsi' => $deskripsi]);
            return $this->interaksi;
        }

        $sumber = $this->tipe_pengirim === 'wali_murid' ? 'Modul Wali Murid' : 'Live Chat';

        $interaksi = Interaksi::create([
            'master_stakeholder_id' => $this->master_stakeholder_id,
            'master_user_id'        => $actorUserId ?? $this->assigned_user_id ?? 0,
            'unit_id'               => $this->unit_id,
            'tanggal_interaksi'     => $this->last_message_at ?? now(),
            'jenis_interaksi'       => 'Live Chat',
            'topik_interaksi'       => $this->topik,
            'deskripsi'             => $deskripsi,
            'sumber_interaksi'      => $sumber,
        ]);

        $this->update(['interaksi_id' => $interaksi->id]);

        return $interaksi;
    }

    /**
     * Scope untuk membatasi percakapan berdasarkan cakupan unit pengguna.
     */
    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        if ($user->isYayasanScope() || $user->can('chat.view_all')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('unit_id', $user->unit_id)
              ->orWhere('assigned_user_id', $user->id);
        });
    }
}
