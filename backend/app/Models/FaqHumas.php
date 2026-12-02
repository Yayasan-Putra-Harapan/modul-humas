<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaqHumas extends Model
{
    protected $table = 'faq_humas';

    protected $fillable = [
        'unit_id',
        'pembuat_user_id',
        'kategori',
        'pertanyaan',
        'jawaban',
    ];

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_user_id');
    }

    public function scopeForUser(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (!$user || $user->isYayasanScope()) {
            return $query;
        }

        // Unit melihat FAQ unitnya + FAQ umum tingkat Yayasan
        return $query->where(function (Builder $q) use ($user) {
            $q->where('unit_id', $user->unit_id)->orWhereNull('unit_id');
        });
    }
}
