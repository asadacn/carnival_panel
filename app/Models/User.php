<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Junges\ACL\Concerns\UsersTrait;
use \M1guelpf\FastLogin\Models\Concerns\CanFastLogin;
class User extends Authenticatable
{
    use HasFactory, Notifiable , CanFastLogin, UsersTrait;


    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'role',
        'is_active',
        'phone',
        'last_login_at',
        'technician_id',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /** Role key after fallbacks (no role yet = admin). See config/roles.php. */
    public function panelRole(): string
    {
        return \App\Support\Roles::normalize($this->role ?? null);
    }

    public function isPanelAdmin(): bool
    {
        return $this->panelRole() === \App\Support\Roles::ADMIN;
    }

    /** Technician accounts work on the tickets of this technician (Users page). */
    public function technician()
    {
        return $this->belongsTo(Technician::class);
    }

    public function isTechnician(): bool
    {
        return $this->panelRole() === 'technician';
    }
}
