<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cash a collector took from one client on one visit. The payments made from it carry its id. */
class FieldCollection extends Model
{
    protected $fillable = ['token', 'user_id', 'client_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
