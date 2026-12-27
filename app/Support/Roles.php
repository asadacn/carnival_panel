<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Reads config/roles.php: which role a user has, what that role may do,
 * and which permission a named route needs.
 */
class Roles
{
    public const ADMIN = 'admin';

    /** @return array<string, array> */
    public static function all(): array
    {
        return config('roles.roles', []);
    }

    public static function keys(): array
    {
        return array_keys(static::all());
    }

    public static function exists(?string $role): bool
    {
        return $role !== null && array_key_exists($role, static::all());
    }

    public static function label(?string $role, bool $bangla = false): string
    {
        $def = static::all()[static::normalize($role)] ?? null;
        if (!$def) {
            return ucfirst((string) $role);
        }

        return $bangla ? ($def['label_bn'] ?? $def['label']) : $def['label'];
    }

    /**
     * The role a user really has. Users created before the role column existed
     * (null) count as admin so the upgrade never locks anyone out.
     */
    public static function normalize(?string $role): string
    {
        if ($role === null || $role === '') {
            return static::ADMIN;
        }

        return static::exists($role) ? $role : config('roles.default', 'staff');
    }

    public static function isPermission(string $ability): bool
    {
        return array_key_exists($ability, config('roles.permissions', []));
    }

    public static function roleHas(?string $role, string $permission): bool
    {
        $role = static::normalize($role);
        if ($role === static::ADMIN) {
            return true;
        }

        // keys contain dots ("billing.void"), so no dotted config() lookup here
        $roles = config('roles.permissions', [])[$permission]['roles'] ?? [];

        return in_array($role, $roles, true);
    }

    /** The user is allowed to do $permission. */
    public static function allows($user, string $permission): bool
    {
        if (!$user || !static::isActive($user)) {
            return false;
        }

        return static::roleHas($user->role ?? null, $permission);
    }

    public static function isActive($user): bool
    {
        // null = column not migrated yet -> active
        return !isset($user->is_active) || (bool) $user->is_active;
    }

    /**
     * Permission needed for a route name, or null when the route is open to
     * every signed-in user.
     */
    public static function permissionForRoute(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        foreach (config('roles.routes', []) as $pattern => $permission) {
            if (Str::is($pattern, $routeName)) {
                return $permission;
            }
        }

        return null;
    }

    /** Name of the first page for a user: the dashboard, or the page their work is on. */
    public static function homeRoute($user): string
    {
        $pages = [
            'dashboard.view'  => 'dashboard',
            'billing.collect' => 'due-bills.index',
            'clients.view'    => 'clients.index',
            'tickets.own'     => 'tech.tickets',
        ];
        foreach ($pages as $permission => $route) {
            if (static::allows($user, $permission)) {
                return $route;
            }
        }

        return 'profile.show';
    }

    /** permission key => [role => bool], for the roles matrix. */
    public static function matrix(): array
    {
        $out = [];
        foreach (config('roles.permissions', []) as $key => $def) {
            foreach (static::keys() as $role) {
                $out[$key][$role] = static::roleHas($role, $key);
            }
        }

        return $out;
    }
}
