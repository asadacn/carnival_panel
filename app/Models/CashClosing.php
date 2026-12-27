<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One count of the office cash box (see App\Services\CashBox). */
class CashClosing extends Model
{
    protected $fillable = [
        'closed_on', 'is_start', 'opening', 'cash_in', 'cash_out', 'late_changes', 'other_in', 'other_note',
        'expected', 'counted', 'difference', 'handed_over', 'handed_to', 'note', 'details', 'closed_by',
    ];

    protected $casts = [
        'closed_on' => 'date', 'is_start' => 'boolean', 'details' => 'array',
        'opening' => 'float', 'cash_in' => 'float', 'cash_out' => 'float', 'late_changes' => 'float', 'other_in' => 'float',
        'expected' => 'float', 'counted' => 'float', 'difference' => 'float', 'handed_over' => 'float',
    ];

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** What stayed in the box for the next day. */
    public function left(): float
    {
        return round($this->counted - $this->handed_over, 2);
    }
}
