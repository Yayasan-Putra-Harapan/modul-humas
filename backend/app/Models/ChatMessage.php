<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    protected $table = 'chat_messages';

    protected $fillable = [
        'chat_session_id',
        'client_msg_id',
        'external_msg_id',
        'sender_type',
        'sender_user_id',
        'sender_name',
        'pesan',
        'lampiran',
        'is_read',
    ];

    protected $casts = [
        'lampiran' => 'array',
        'is_read'  => 'boolean',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
