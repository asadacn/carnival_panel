<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Class HotspotZone
 * @package App\Models
 * @version December 9, 2021, 7:10 pm UTC
 *
 * @property string $zone_id
 * @property string $zone_title
 * @property string $device_brand
 * @property string $device_mac
 * @property string $device_serial
 * @property string $onu_mac
 * @property string $onu_brand
 * @property string $card_seller
 * @property string $status
 * @property string $has_ups
 * @property string $usp_adapter
 */
class HotspotZone extends Model
{
    use SoftDeletes;

    use HasFactory;

    public $table = 'hotspot_zones';


    protected $dates = ['deleted_at'];



    public $fillable = [
        'zone_id',
        'zone_title',
        'device_brand',
        'device_mac',
        'device_serial',
        'onu_mac',
        'onu_brand',
        'card_seller',
        'status',
        'usp_adapter',
        'usp_model',
        'has_ups',
        'gps_location',
        'gps_updated_at',
    ];

    /**
     * The attributes that should be casted to native types.
     *
     * @var array
     */
    protected $casts = [
        'zone_id' => 'string',
        'zone_title' => 'string',
        'device_brand' => 'string',
        'device_mac' => 'string',
        'device_serial' => 'string',
        'onu_mac' => 'string',
        'onu_brand' => 'string',
        'card_seller' => 'string',
        'status' => 'string',
        'usp_adapter' => 'string',
        'has_ups' => 'string'
    ];

    /**
     * Validation rules
     *
     * @var array
     */
    public static $rules = [
        'zone_id' => 'required',
        'zone_title' => 'required',
        'device_brand' => 'nullable',
        'device_mac' => 'nullable',
        'device_serial' => 'nullable',
        'onu_mac' => 'nullable',
        'onu_brand' => 'nullable',
        'card_seller' => 'nullable',
        'status' => 'required',
        'usp_adapter' =>'nullable',
        'usp_model' => 'nullable|string|max:255',
        'has_ups' => 'nullable',
        'gps_location' => 'nullable|string|max:255',
    ];

    /**
     * has_ups is a boolean column, but the forms used to send "Enable" / "Disable", which a strict
     * MySQL refuses for a tinyint. Store 1 / 0 whatever the form or an import sends.
     */
    public function setHasUpsAttribute($value): void
    {
        $this->attributes['has_ups'] = static::truthy($value) ? 1 : 0;
    }

    /** The zone has a UPS (1 / "1" / true, and the old "Enable" / "yes" values). */
    public function hasUps(): bool
    {
        return static::truthy($this->attributes['has_ups'] ?? null);
    }

    public function isEnabled(): bool
    {
        return strtolower((string) $this->status) === 'enable';
    }

    public static function truthy($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'enable', 'enabled', 'yes', 'true', 'on'], true);
    }
}
