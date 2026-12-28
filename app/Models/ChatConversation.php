<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A chat: the office group ("team"), two people ("direct") or one ticket ("ticket"). See App\Services\TeamChat. */
class ChatConversation extends Model
{
    public const TEAM = 'team';
    public const DIRECT = 'direct';
    public const TICKET = 'ticket';

    protected $fillable = ['type', 'key', 'user_one_id', 'user_two_id', 'ticket_id', 'last_message_at'];

    protected $casts = ['last_message_at' => 'datetime'];

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function isTeam(): bool
    {
        return $this->type === self::TEAM;
    }

    public function isDirect(): bool
    {
        return $this->type === self::DIRECT;
    }

    public function isTicket(): bool
    {
        return $this->type === self::TICKET;
    }

    /** In a direct chat: the other person's id. */
    public function otherUserId(int $me): ?int
    {
        if (!$this->isDirect()) {
            return null;
        }

        return (int) $this->user_one_id === $me ? (int) $this->user_two_id : (int) $this->user_one_id;
    }

    public static function directKey(int $a, int $b): string
    {
        return 'd:' . min($a, $b) . ':' . max($a, $b);
    }
}
