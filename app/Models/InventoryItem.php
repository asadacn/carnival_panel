<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One kind of ISP supply (drop cable, ONU, router, connector ...). `stock` is only changed
 * through App\Services\InventoryService, which also writes an InventoryMovement.
 */
class InventoryItem extends Model
{
    use SoftDeletes;

    public const CATEGORIES = [
        'cable'     => 'Cable',
        'onu'       => 'ONU',
        'router'    => 'Router',
        'connector' => 'Connector / patch cord',
        'splitter'  => 'Splitter / box',
        'tool'      => 'Tool',
        'other'     => 'Other',
    ];

    public const UNITS = ['pcs' => 'pcs', 'meter' => 'meter', 'roll' => 'roll', 'box' => 'box', 'set' => 'set'];

    protected $fillable = ['name', 'category', 'unit', 'low_stock_at', 'unit_cost', 'sku', 'note', 'is_active'];

    protected $casts = [
        'stock'        => 'float',
        'low_stock_at' => 'float',
        'unit_cost'    => 'float',
        'is_active'    => 'boolean',
    ];

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class)->orderByDesc('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isLow(): bool
    {
        return $this->low_stock_at !== null && $this->stock <= $this->low_stock_at;
    }

    public function isOut(): bool
    {
        return $this->stock <= 0;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    /** 20, 1.5 → "20", "1.5" (no trailing zeros) */
    public static function qty($value): string
    {
        $s = number_format((float) $value, 2, '.', '');

        return rtrim(rtrim($s, '0'), '.');
    }

    public function stockLabel(): string
    {
        return self::qty($this->stock) . ' ' . $this->unit;
    }
}
