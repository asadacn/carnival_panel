<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One change of stock. quantity is signed: + into stock (in, returned, adjust up),
 * - out of stock (used, adjust down). stock_after is the item's stock right after it.
 */
class InventoryMovement extends Model
{
    public const TYPES = [
        'in'       => 'Stock in',
        'used'     => 'Used',
        'returned' => 'Returned',
        'adjust'   => 'Count correction',
    ];

    protected $fillable = [
        'inventory_item_id', 'type', 'quantity', 'stock_after', 'unit_cost',
        'ticket_id', 'client_id', 'technician_id', 'reverses_id', 'note', 'performed_by',
    ];

    protected $casts = [
        'quantity'    => 'float',
        'stock_after' => 'float',
        'unit_cost'   => 'float',
    ];

    public function item()
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id')->withTrashed();
    }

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

    /** A "used" row that has not been returned yet. */
    public function scopeOpenUses($query)
    {
        return $query->where('type', 'used')
            ->whereNotIn('id', InventoryMovement::query()->select('reverses_id')->whereNotNull('reverses_id'));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
