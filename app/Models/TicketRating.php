<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One client's stars for one closed ticket. */
class TicketRating extends Model
{
    public const WORDS = [1 => 'খুব খারাপ', 2 => 'খারাপ', 3 => 'মোটামুটি', 4 => 'ভালো', 5 => 'খুব ভালো'];

    protected $fillable = ['ticket_id', 'client_id', 'technician_id', 'token'];

    protected $casts = ['stars' => 'integer', 'rated_at' => 'datetime'];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function technician()
    {
        return $this->belongsTo(Technician::class);
    }
}
