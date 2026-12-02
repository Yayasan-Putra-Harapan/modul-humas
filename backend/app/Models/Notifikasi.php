<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $fillable = [
        'user_id',
        'judul',
        'pesan',
        'tipe',
        'url',
        'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Kirim notifikasi ke satu user tertentu.
     */
    public static function kirim(int $userId, string $judul, string $pesan, string $tipe = 'info', ?string $url = null): void
    {
        static::create([
            'user_id' => $userId,
            'judul'   => $judul,
            'pesan'   => $pesan,
            'tipe'    => $tipe,
            'url'     => $url,
            'is_read' => false,
        ]);
    }

    /**
     * Kirim notifikasi ke semua user dengan role tertentu (opsional filter unit_id).
     */
    public static function kirimUntukRole(string $role, ?int $unitId, string $judul, string $pesan, string $tipe = 'info', ?string $url = null): void
    {
        $query = User::role($role)->where('akses_aktif', true);
        if ($unitId !== null) {
            $query->where('unit_id', $unitId);
        }

        foreach ($query->pluck('id') as $uid) {
            static::kirim($uid, $judul, $pesan, $tipe, $url);
        }
    }
}
