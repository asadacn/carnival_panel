<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    /** file extension => what it is served as */
    public const VOICE_TYPES = ['webm' => 'audio/webm', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg'];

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

    /** Recorded in the chat (webm, m4a or ogg by browser); everything else attached is a photo. */
    public function isVoice(): bool
    {
        return $this->file_path !== null && array_key_exists(pathinfo($this->file_path, PATHINFO_EXTENSION), self::VOICE_TYPES);
    }

    /** Length in seconds, kept in the file name ("voice-12.webm"): recordings do not carry it themselves. */
    public function voiceSeconds(): int
    {
        return preg_match('/^voice-(\d+)\./', (string) $this->file_name, $m) ? (int) $m[1] : 0;
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }
}
