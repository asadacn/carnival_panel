<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Isp extends Model
{
    use HasFactory;

    protected $table = 'isps';

    protected $fillable = [
        'isp_code',
        'isp_name',
        'isp_tagline',
        'isp_logo',
        'isp_favicon',
        'phone',
        'billing_phone',
        'email',
        'website',
        'address',
        'currency_symbol',
        'invoice_title',
        'payment_instruction',
        'payment_methods',
        'payment_number',
        'invoice_footer',
        'signatory_title',
        'commission_percentage',
        'auto_push_paid_invoice',
        'is_default'
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'auto_push_paid_invoice' => 'boolean',
        'commission_percentage' => 'decimal:2',
    ];

    const CACHE_KEY_ALL = 'all_isp_profiles';

    /**
     * Boot model events
     */
    protected static function booted()
    {
        static::saved(function () {
            static::clearCache();
        });

        static::deleted(function () {
            static::clearCache();
        });
    }

    /**
     * Clear ISP cache
     */
    public static function clearCache()
    {
        Cache::forget(self::CACHE_KEY_ALL);
    }

    /**
     * Get all ISP profiles cached
     */
    public static function getAllCached()
    {
        return Cache::remember(self::CACHE_KEY_ALL, 3600, function () {
            return static::orderBy('is_default', 'desc')->orderBy('isp_name', 'asc')->get();
        });
    }

    /**
     * Find ISP profile by isp_code with fallback to default ISP
     */
    public static function forCode($ispCode = null)
    {
        $all = static::getAllCached();

        if (!empty($ispCode)) {
            $normalized = strtolower(trim((string) $ispCode));
            $found = $all->firstWhere('isp_code', $normalized);
            if ($found) {
                return $found;
            }
        }

        // Fallback to default ISP or first available
        return $all->firstWhere('is_default', true) ?? $all->first();
    }

    // ── Link to a client in the ISP's own panel ──────────────────────────────
    //
    // Kept in the key-value isp_settings table (key "client_panel_url.<isp_code>"), so it works without a migration.
    // Not set yet = the links the app always used. Set to "" = customer IDs of that ISP are not linked.

    /** Placeholder in a panel link that is replaced by the customer ID. */
    public const PANEL_ID_PLACEHOLDER = '{id}';

    /** The links used until an ISP's panel link is set on the ISP Settings page. */
    public const DEFAULT_PANEL_URLS = [
        'bijoy'   => 'https://selfcare.bijoy.net/pay/{id}',
        'default' => 'https://reportpanel.carnival.com.bd/zonecrm/user_details.php?carnivalid={id}',
    ];

    /** isp_settings key holding one ISP's panel link. */
    public static function panelSettingKey(string $ispCode): string
    {
        return 'client_panel_url.' . strtolower(trim($ispCode));
    }

    /**
     * The panel link template for an ISP code, e.g. "https://selfcare.bijoy.net/pay/{id}". Null = no link.
     * An unknown code uses the default ISP's link (as every other ISP setting does).
     */
    public static function clientPanelTemplate(?string $ispCode): ?string
    {
        $code = strtolower(trim((string) $ispCode));

        $profile = $code !== '' ? static::forCode($code) : static::getDefault();
        $settingCode = $profile ? $profile->isp_code : $code;

        if ($settingCode !== '') {
            $stored = IspSetting::get(static::panelSettingKey($settingCode));
            if ($stored !== null) {
                $stored = trim((string) $stored);

                return $stored === '' ? null : $stored;
            }
        }

        return self::DEFAULT_PANEL_URLS[$code] ?? self::DEFAULT_PANEL_URLS['default'];
    }

    /** Save an ISP's panel link ("" or null = do not link customer IDs). */
    public static function setClientPanelTemplate(string $ispCode, ?string $template): void
    {
        IspSetting::set(static::panelSettingKey($ispCode), trim((string) $template));
    }

    /** Fill a panel link template with a customer ID ({id}, URL-encoded). */
    public static function fillPanelUrl(string $template, string $customerId): string
    {
        return str_replace(self::PANEL_ID_PLACEHOLDER, rawurlencode($customerId), $template);
    }

    /**
     * Get default ISP profile
     */
    public static function getDefault()
    {
        return static::forCode(null);
    }

    /**
     * Get Logo URL for this ISP with fallback to default img/logo.png
     */
    public function getLogoUrlAttribute()
    {
        if ($this->isp_logo && file_exists(public_path('uploads/settings/' . $this->isp_logo))) {
            return asset('uploads/settings/' . $this->isp_logo);
        }

        if (file_exists(public_path('img/logo.png'))) {
            return asset('img/logo.png');
        }

        return asset('img/logo.png');
    }

    /**
     * Get Favicon URL for this ISP
     */
    public function getFaviconUrlAttribute()
    {
        if ($this->isp_favicon && file_exists(public_path('uploads/settings/' . $this->isp_favicon))) {
            return asset('uploads/settings/' . $this->isp_favicon);
        }

        return $this->logo_url;
    }
}
