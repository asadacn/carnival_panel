<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    protected $fillable = ['conversation_id', 'user_id', 'body', 'file_path', 'file_name', 'file_size', 'deleted_at'];

    protected $casts = ['deleted_at' => 'datetime'];

    public function conversation()
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }
}
