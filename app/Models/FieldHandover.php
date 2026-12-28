<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cash the office took over from a collector. */
class FieldHandover extends Model
{
    protected $fillable = ['user_id', 'amount', 'handed_on', 'received_by', 'note'];

    protected $casts = ['amount' => 'float', 'handed_on' => 'date'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
