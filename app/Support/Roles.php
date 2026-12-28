<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Which role a user has, what that role may do, and which permission a named route needs.
 * The defaults are in config/roles.php; what an admin changed on the Roles & permissions page
 * (panel_roles table) goes on top.
 */
class Roles
{
    public const ADMIN = 'admin';

    /**
     * Built-in roles (config, with the admin's changes) followed by the roles made in the panel.
     *
     * @return array<string, array>
     */
    public static function all(): array
    {
        $roles = config('roles.roles', []);
        foreach (static::saved() as $key => $row) {
            if ($key === static::ADMIN || (!isset($roles[$key]) && !$row->is_custom)) {
                continue;
            }
            $label = $row->label;
            $roles[$key] = array_filter([
                'label' => $label, 'label_bn' => $label, 'description' => $row->description, 'color' => $row->color,
            ], fn ($v) => $v !== null) + ($roles[$key] ?? ['label' => $key, 'description' => '', 'color' => '#64748B']);
        }

        return $roles;
    }

    /**
     * Rows of panel_roles by role key. Read once per request and deliberately not cached between
     * requests: a permission taken away must stop working at once, on every server.
     *
     * @return array<string, object>
     */
    public static function saved(): array
    {
        if (!app()->bound('panel.roles')) {
            try {
                $rows = DB::table('panel_roles')->orderBy('id')->get()->keyBy('role')->map(function ($row) {
                    $row->permissions = (array) json_decode($row->permissions ?: '{}', true);

                    return $row;
                })->all();
            } catch (QueryException $e) {
                // table not migrated yet: the config alone. Anything else must not silently restore defaults.
                if ($e->getCode() !== '42S02') {
                    throw $e;
                }
                $rows = null;
            }
            app()->instance('panel.roles', ['rows' => $rows]);
        }

        return app('panel.roles')['rows'] ?? [];
    }

    /** Forget what was read, after a change. */
    public static function flush(): void
    {
        app()->forgetInstance('panel.roles');
    }

    /** False until the panel_roles migration has run. */
    public static function editable(): bool
    {
        static::saved();

        return app('panel.roles')['rows'] !== null;
    }

    public static function isCustom(string $role): bool
    {
        return isset(static::saved()[$role]) && (bool) static::saved()[$role]->is_custom && !isset(config('roles.roles', [])[$role]);
    }

    /** The admin changed something about this built-in role. */
    public static function isChanged(string $role): bool
    {
        $row = static::saved()[$role] ?? null;

        return $row && !static::isCustom($role)
            && ($row->permissions || $row->label !== null || $row->description !== null || $row->color !== null);
    }

    /** Permissions that are not a choice: they follow config/roles.php whatever is saved. */
    public static function isLocked(string $permission): bool
    {
        return !empty(config('roles.permissions', [])[$permission]['locked']);
    }

    /** The role holds $permission as the panel ships. */
    public static function defaultHas(string $role, string $permission): bool
    {
        return in_array($role, config('roles.permissions', [])[$permission]['roles'] ?? [], true);
    }

    /** Adds what the given permissions cannot work without ("Edit bills" needs "Collect payments"). */
    public static function withNeeds(array $permissions): array
    {
        $defs = config('roles.permissions', []);
        for ($i = 0; $i < count($permissions); $i++) {
            foreach ($defs[$permissions[$i]]['needs'] ?? [] as $need) {
                if (!in_array($need, $permissions, true)) {
                    $permissions[] = $need;
                }
            }
        }

        return $permissions;
    }

    /** @return string[] every permission the role holds */
    public static function permissionsOf(string $role): array
    {
        return array_values(array_filter(array_keys(config('roles.permissions', [])), fn ($p) => static::roleHas($role, $p)));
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
        // keys contain dots ("billing.void"), so no dotted config() lookup here
        return array_key_exists($ability, config('roles.permissions', []));
    }

    public static function roleHas(?string $role, string $permission): bool
    {
        $role = static::normalize($role);
        if ($role === static::ADMIN) {
            return true;
        }

        if (!static::isPermission($permission)) {
            return false;
        }
        if (!static::isLocked($permission)) {
            $saved = static::saved()[$role]->permissions[$permission] ?? null;
            if ($saved !== null) {
                return (bool) $saved;
            }
        }

        return static::defaultHas($role, $permission);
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
        return static::isActive($user) ? static::homeRouteForRole($user->role ?? null) : 'profile.show';
    }

    public static function homeRouteForRole(?string $role): string
    {
        $pages = [
            'tickets.own'        => 'tech.tickets',
            'dashboard.view'     => 'dashboard',
            'collection.own'     => 'collection.mine',
            'billing.collect'    => 'due-bills.index',
            'clients.view'       => 'clients.index',
            'tickets.handle'     => 'tickets.live',
            'hotspot.use'        => 'hotspot.hub',
            'expenses.add'       => 'office-expenses.index',
            'cash.close'         => 'cash-closing.index',
            'inventory.manage'   => 'inventory.index',
            'hr.manage'          => 'employees.index',
            'reports.view'       => 'due-bills.report',
            'profit.view'        => 'reports.profit',
            'sms.send'           => 'sms_log',
            'network.manage'     => 'mikrotik.index',
            'setup.manage'       => 'packages.index',
            'investments.manage' => 'investments.index',
            'settings.manage'    => 'isp-settings.index',
            'chat.use'           => 'chat.index',
        ];
        // an admin holds everything, but works from the dashboard, not the technician page
        if (static::normalize($role) === static::ADMIN) {
            return 'dashboard';
        }
        foreach ($pages as $permission => $route) {
            if (static::roleHas($role, $permission)) {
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
