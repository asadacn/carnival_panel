<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;

/**
 * Class HotspotClient
 * @package App\Models
 * @version September 17, 2023, 11:30 pm +06
 *
 * @property string $name
 * @property string $contact
 * @property string $cable
 * @property string $cable_owner
 * @property string $onu_mac
 * @property string $onu_owner
 * @property string $adrress
 * @property integer $package_days
 * @property string $status
 * @property \Carbon\Carbon $activated_at
 * @property \Carbon\Carbon $expires_at
 */
class HotspotClient extends Model
{
    use SoftDeletes, HasFactory;

    public $table = 'hotspot_clients';

    protected $dates = ['deleted_at', 'activated_at', 'expires_at'];

    public $fillable = [
        'name',
        'contact',
        'cable',
        'cable_owner',
        'onu_mac',
        'ip_address',
        'onu_owner',
        'adrress',
        'package_days',
        'monthly_fee',
        'speed_mbps',
        'data_cap_gb',
        'status',
        'internet_access',
        'activated_at',
        'expires_at',
        'grace_from',
        'grace_until'
    ];

    /** internet_access values: follow the expiry date, always on, always off. */
    const ACCESS_AUTO = 'auto';
    const ACCESS_ALLOW = 'allow';
    const ACCESS_BLOCK = 'block';

    /** Speed packages offered in the form (Mbps); null speed_mbps = unlimited. */
    const SPEED_OPTIONS = [5, 10, 20];

    /** Monthly data limits offered in the form (GB); null data_cap_gb = no limit. */
    const DATA_CAP_OPTIONS = [50, 100, 200];

    public function speedLabel(): string
    {
        return $this->speed_mbps ? $this->speed_mbps . ' Mbps' : 'Unlimited';
    }

    /** Monthly fee: the client's own, else the price of its speed package (Hotspot settings), else null. */
    public function effectiveFee(): ?float
    {
        if ($this->monthly_fee !== null && $this->monthly_fee !== '') {
            return (float) $this->monthly_fee;
        }

        return app(\App\Services\HotspotSettings::class)->priceFor($this->speed_mbps ? (int) $this->speed_mbps : 0);
    }

    const ACCESS_OPTIONS = [
        self::ACCESS_AUTO  => 'Auto (by expiry date)',
        self::ACCESS_ALLOW => 'Always on (free)',
        self::ACCESS_BLOCK => 'Always off',
    ];

    protected $casts = [
        'name' => 'string',
        'contact' => 'string',
        'cable' => 'string',
        'cable_owner' => 'string',
        'onu_mac' => 'string',
        'ip_address' => 'string',
        'internet_access' => 'string',
        'onu_owner' => 'string',
        'adrress' => 'string',
        'package_days' => 'integer',
        'monthly_fee' => 'decimal:2',
        'speed_mbps' => 'integer',
        'data_cap_gb' => 'integer',
        'status' => 'string',
        'activated_at' => 'datetime',
        'expires_at' => 'datetime',
        'grace_from' => 'datetime',
        'grace_until' => 'datetime'
    ];

    public static $rules = [
        'name' => 'required',
        'contact' => 'nullable',
        'cable' => 'nullable',
        'cable_owner' => 'required',
        'onu_mac' => 'nullable',
        // device MACs: one per row, normalised to AA:BB:CC:DD:EE:FF by the form requests
        'device_macs' => 'nullable|array|max:20',
        'device_macs.*' => ['nullable', 'distinct', 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/'],
        'ip_address' => 'nullable|ipv4',
        'onu_owner' => 'nullable',
        'adrress' => 'nullable',
        'package_days' => 'nullable|integer',
        'monthly_fee' => 'nullable|numeric|min:0|max:1000000',
        'speed_mbps' => 'nullable|integer|min:1|max:10000',
        'data_cap_gb' => 'nullable|integer|min:1|max:100000',
        'expires_at' => 'nullable|date',
        'status' => 'nullable|in:active,inactive',
        'internet_access' => 'nullable|in:auto,allow,block'
    ];

    /** Renewals with the money taken, newest first. */
    public function payments()
    {
        return $this->hasMany(HotspotPayment::class, 'hotspot_client_id')->orderByDesc('paid_at')->orderByDesc('id');
    }

    /** "Pay tomorrow" extensions, newest first. */
    public function extensions()
    {
        return $this->hasMany(HotspotExtension::class, 'hotspot_client_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Kept online without payment right now ("pay tomorrow" extension running)? */
    public function onExtension(?Carbon $now = null): bool
    {
        return $this->grace_until !== null && ($now ?: Carbon::now())->lessThan($this->grace_until);
    }

    /** Devices (MACs) the MikroTik sees for this client. */
    public function devices()
    {
        return $this->hasMany(HotspotClientDevice::class, 'hotspot_client_id')->orderBy('id');
    }

    /** @return string[] */
    public function deviceMacs(): array
    {
        return $this->devices->pluck('mac')->all();
    }

    /**
     * Make the client's device list exactly $macs (normalised, empty rows ignored).
     * A MAC that belonged to another client moves to this one.
     */
    public function syncDeviceMacs(array $macs): void
    {
        $macs = array_values(array_unique(array_filter(array_map([static::class, 'normalizeMac'], $macs))));

        HotspotClientDevice::where('hotspot_client_id', $this->id)->whereNotIn('mac', $macs ?: [''])->delete();

        foreach ($macs as $mac) {
            HotspotClientDevice::updateOrCreate(['mac' => $mac], ['hotspot_client_id' => $this->id]);
        }

        $this->unsetRelation('devices');
    }

    protected static function booted()
    {
        static::forceDeleted(function (HotspotClient $client) {
            HotspotClientDevice::where('hotspot_client_id', $client->id)->delete();
        });
    }

    /**
     * Should the MikroTik let this client's device on the internet right now?
     *
     * auto  = only while the package is running: status not "inactive" and the expiry date
     *         (plus the grace hours) is still ahead. No expiry date means no package yet.
     */
    public function internetAllowed(int $graceHours = 0, ?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();

        if ($this->trashed()) {
            return false;
        }

        switch ($this->internet_access ?: self::ACCESS_AUTO) {
            case self::ACCESS_ALLOW:
                return true;
            case self::ACCESS_BLOCK:
                return false;
        }

        // "pay tomorrow" extension: online until grace_until, whatever the expiry says
        if ($this->onExtension($now)) {
            return true;
        }

        if ($this->status === 'inactive' || !$this->expires_at) {
            return false;
        }

        return $now->lessThan($this->expires_at->copy()->addHours(max(0, $graceHours)));
    }

    /**
     * Turn the usual ways of writing a MAC (aa-bb-cc-dd-ee-ff, aabb.ccdd.eeff, AABBCCDDEEFF)
     * into the form RouterOS prints: AA:BB:CC:DD:EE:FF. Anything else is returned unchanged,
     * so validation can reject it.
     */
    public static function normalizeMac($value)
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $value));
        if (strlen($hex) !== 12 || !preg_match('/^[0-9A-Fa-f:\-\.\s]+$/', $value)) {
            return $value;
        }

        return implode(':', str_split($hex, 2));
    }

    /**
     * Check if package is expired
     *
     * @return bool
     */
    public function isExpired()
    {
        if (!$this->expires_at) {
            return false;
        }

        return Carbon::now()->greaterThan($this->expires_at);
    }

    /**
     * Activate or Renew Package
     *
     * @param int $days
     */
    public function activatePackage($days)
    {
        $this->package_days = $days;
        $this->activated_at = Carbon::now();
        $this->expires_at = Carbon::now()->addDays($days);
        $this->status = 'active';
        $this->save();
    }

    /**
     * Deactivate Package
     */
    public function deactivatePackage()
    {
        $this->status = 'inactive';
        $this->save();
    }
}
