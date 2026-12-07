<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Survei extends Model
{
    protected $table = 'survei';

    protected $fillable = [
        'unit_id',
        'pembuat_user_id',
        'judul',
        'deskripsi',
        'pertanyaan',
        'status',
        'tanggal_mulai',
        'tanggal_selesai',
    ];

    protected $casts = [
        'pertanyaan'      => 'array',
        'tanggal_mulai'   => 'date:Y-m-d',
        'tanggal_selesai' => 'date:Y-m-d',
    ];

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_user_id');
    }

    public function respon(): HasMany
    {
        return $this->hasMany(SurveiRespon::class, 'survei_id');
    }

    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        if ($user->isYayasanScope()) {
            return $query;
        }

        return $query->where('unit_id', $user->unit_id);
    }

    /**
     * Aturan validasi bersama untuk respon survei: wajib identitas asli (tidak boleh anonim).
     */
    public static function responValidationRules(): array
    {
        return [
            'nama_responden' => [
                'required',
                'string',
                'min:3',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = mb_strtolower(trim((string) $value));
                    $blocked = [
                        'anonim', 'anonymous', 'tanpa nama', 'no name', 'noname',
                        'nn', 'n/a', 'na', 'hamba allah', '-', '.', 'x', 'xxx',
                        'guest', 'tamu', 'tidak diketahui',
                    ];
                    if (in_array($normalized, $blocked, true) || preg_match('/^[^a-zA-Z0-9]+$/', $normalized)) {
                        $fail('Pengisian survei tidak boleh bersifat anonim. Mohon isi nama lengkap Anda.');
                    }
                },
            ],
            'peran_responden'       => 'nullable|string|max:60',
            'kontak_responden'      => 'nullable|string|max:120',
            'master_stakeholder_id' => 'nullable|integer',
            'jawaban'               => 'required|array',
        ];
    }

    /**
     * Mencatat respon survei sekaligus menyinkronkannya ke Interaksi, Notifikasi Humas,
     * serta eskalasi Masukan otomatis apabila rata-rata skor kepuasan rendah (<= 2.5).
     */
    public function catatRespon(
        string $namaResponden,
        array $jawaban,
        ?int $masterStakeholderId = null,
        string $sumber = 'Website Publik',
        ?int $userId = null,
        ?string $peranResponden = null,
        ?string $kontakResponden = null
    ): SurveiRespon {
        $namaResponden = trim($namaResponden);
        $ratingKeys = collect($this->pertanyaan ?? [])
            ->where('tipe', 'rating')
            ->pluck('id');

        $scores = $ratingKeys
            ->map(fn ($key) => $jawaban[$key] ?? null)
            ->filter(fn ($v) => is_numeric($v))
            ->map(fn ($v) => (float) $v);

        $avg = $scores->isNotEmpty() ? round($scores->avg(), 2) : null;
        $isSkorRendah = $avg !== null && $avg <= 2.5;

        $teksRingkas = collect($this->pertanyaan ?? [])
            ->where('tipe', 'teks')
            ->map(fn ($p) => ($jawaban[$p['id']] ?? null) ? "{$p['teks']}: {$jawaban[$p['id']]}" : null)
            ->filter()
            ->implode(' | ');

        $respon = DB::transaction(function () use (
            $namaResponden,
            $peranResponden,
            $kontakResponden,
            $jawaban,
            $masterStakeholderId,
            $sumber,
            $userId,
            $avg,
            $isSkorRendah,
            $teksRingkas
        ) {
            $respon = SurveiRespon::create([
                'survei_id'             => $this->id,
                'nama_responden'        => $namaResponden,
                'peran_responden'       => $peranResponden,
                'kontak_responden'      => $kontakResponden,
                'master_stakeholder_id' => $masterStakeholderId,
                'jawaban'               => $jawaban,
                'rata_rata_skor'        => $avg,
            ]);

            $identitas = $namaResponden
                . ($peranResponden ? " ({$peranResponden}" . ($kontakResponden ? " - {$kontakResponden}" : '') . ')' : ($kontakResponden ? " ({$kontakResponden})" : ''));

            $deskripsi = "Responden {$identitas} mengisi '{$this->judul}'"
                . ($avg !== null ? " (Skor rata-rata: {$avg}/5)." : '.')
                . ($teksRingkas !== '' ? " Catatan: {$teksRingkas}" : '');

            $interaksi = Interaksi::create([
                'master_stakeholder_id' => $masterStakeholderId,
                'master_user_id'        => $userId ?? 0,
                'unit_id'               => $this->unit_id,
                'tanggal_interaksi'     => now(),
                'jenis_interaksi'       => 'Pengisian Survei',
                'topik_interaksi'       => "Respon Survei: {$this->judul}",
                'deskripsi'             => $deskripsi,
                'sumber_interaksi'      => $sumber,
                'status'                => $isSkorRendah ? 'perlu_tindak_lanjut' : 'selesai',
            ]);

            if ($isSkorRendah) {
                Masukan::create([
                    'interaksi_id'    => $interaksi->id,
                    'jenis_masukan'   => 'Keluhan',
                    'judul_masukan'   => "Skor Survei Rendah ({$avg}/5): {$this->judul}",
                    'isi_masukan'     => $deskripsi,
                    'sumber_masukan'  => $sumber,
                    'nama_pengirim'   => $namaResponden,
                    'kontak_pengirim' => $kontakResponden,
                    'prioritas'       => 'tinggi',
                    'status_masukan'  => 'baru',
                ]);
            }

            return $respon;
        });

        $notifJudul = $isSkorRendah ? 'Peringatan Skor Survei Rendah' : 'Respon Survei Baru';
        $notifPesan = "{$namaResponden} mengisi survei '{$this->judul}'"
            . ($avg !== null ? " dengan skor {$avg}/5." : '.');

        if ($this->unit_id) {
            Notifikasi::kirimUntukRole(
                'humas_unit',
                $this->unit_id,
                $notifJudul,
                $notifPesan,
                $isSkorRendah ? 'masukan' : 'info',
                "/survei/{$this->id}/hasil"
            );
        } else {
            Notifikasi::kirimUntukRole(
                'humas_yayasan',
                null,
                $notifJudul,
                $notifPesan,
                $isSkorRendah ? 'masukan' : 'info',
                "/survei/{$this->id}/hasil"
            );
        }

        return $respon;
    }
}
