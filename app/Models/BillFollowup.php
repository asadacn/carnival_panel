<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One call (or visit) about unpaid bills. */
class BillFollowup extends Model
{
    const RESULTS = [
        'promised'  => 'Will pay',
        'no_answer' => 'No answer',
        'later'     => 'Asked to call later',
        'refused'   => 'Does not want to pay',
        'wrong_no'  => 'Wrong number',
        'other'     => 'Other',
    ];

    protected $fillable = ['client_id', 'result', 'next_on', 'due_then', 'note', 'user_id'];

    protected $casts = ['next_on' => 'date', 'due_then' => 'float'];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::RESULTS[$this->result] ?? $this->result;
    }
}
