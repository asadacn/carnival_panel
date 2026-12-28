<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A chat message somebody was asked to take care of. */
class ChatTask extends Model
{
    protected $fillable = ['conversation_id', 'message_id', 'title', 'assigned_to', 'created_by', 'due_at', 'reminded_at', 'done_at', 'done_by'];

    protected $casts = ['due_at' => 'datetime', 'reminded_at' => 'datetime', 'done_at' => 'datetime'];

    public function message()
    {
        return $this->belongsTo(ChatMessage::class, 'message_id');
    }

    public function conversation()
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isLate(): bool
    {
        return !$this->done_at && $this->due_at && $this->due_at->isPast();
    }
}
