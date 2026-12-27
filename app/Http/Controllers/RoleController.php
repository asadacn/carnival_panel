<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roles & permissions page: what each role may do, and roles made by an admin.
 * Admin only (route permission users.manage, which no other role can be given).
 */
class RoleController extends Controller
{
    public const COLORS = ['#1E6FD9', '#22B573', '#0FA3B1', '#F7931E', '#8B5CF6', '#E11D48', '#0D9488', '#B45309', '#64748B'];

    public function index(Request $request)
    {
        $roles = Roles::all();
        $selected = $request->query('role');
        if (!is_string($selected) || !isset($roles[$selected])) {
            $selected = collect(array_keys($roles))->first(fn ($k) => $k !== Roles::ADMIN);
        }

        $users = User::orderBy('name')->get();
        $matrix = Roles::matrix();
        $saved = Roles::saved()[$selected] ?? null;

        return view('users.roles', [
            'roles' => $roles,
            'selected' => $selected,
            'groups' => config('roles.groups'),
            'permissions' => config('roles.permissions'),
            'matrix' => $matrix,
            'members' => $users->groupBy(fn ($u) => $u->panelRole()),
            'colors' => self::COLORS,
            'home' => Roles::homeRouteForRole($selected),
            'changedBy' => $saved && $saved->updated_by ? optional($users->firstWhere('id', $saved->updated_by))->name : null,
            'changedAt' => $saved && $saved->updated_at ? \Carbon\Carbon::parse($saved->updated_at) : null,
            'ready' => Roles::editable(),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureReady();
        $data = $this->validated($request, null) + $request->validate([
            'copy_from' => ['nullable', Rule::in(array_diff(Roles::keys(), [Roles::ADMIN]))],
        ]);

        $permissions = [];
        foreach (array_keys(config('roles.permissions')) as $permission) {
            if (!empty($data['copy_from']) && !Roles::isLocked($permission) && Roles::roleHas($data['copy_from'], $permission)) {
                $permissions[$permission] = true;
            }
        }

        $key = $this->newKey($data['label']);
        DB::table('panel_roles')->insert([
            'role' => $key,
            'is_custom' => true,
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'],
            'permissions' => json_encode((object) $permissions),
            'updated_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Roles::flush();
        \App\Services\ActivityRecorder::note('created', 'role', $data['label']);
        Log::info('Panel role created', ['role' => $key, 'by' => $request->user()->id]);

        return redirect()->route('users.roles.index', ['role' => $key])
            ->with('success', $data['label'] . ' was made. Choose what it may do, then give it to people on the Users tab.');
    }

    /** Name, colour and permissions of one role. */
    public function update(Request $request, string $role)
    {
        $this->ensureReady();
        $this->ensureChangeable($role);
        $data = $this->validated($request, $role) + $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in(array_keys(config('roles.permissions')))],
        ]);

        $before = Roles::permissionsOf($role);
        $wanted = Roles::withNeeds($data['permissions'] ?? []);
        $custom = Roles::isCustom($role);

        // Only the differences from the built-in defaults are kept, so a permission added to the
        // panel later still follows its own default. A custom role has no defaults: everything off.
        $changes = [];
        foreach (array_keys(config('roles.permissions')) as $permission) {
            if (Roles::isLocked($permission)) {
                continue;
            }
            $on = in_array($permission, $wanted, true);
            if ($on !== Roles::defaultHas($role, $permission)) {
                $changes[$permission] = $on;
            }
        }

        $default = config('roles.roles', [])[$role] ?? null;
        $keep = fn (string $field) => $custom || ($data[$field] ?? null) !== ($default[$field] ?? null) ? ($data[$field] ?? null) : null;

        DB::table('panel_roles')->updateOrInsert(['role' => $role], [
            'is_custom' => $custom,
            'label' => $keep('label'),
            'description' => $keep('description'),
            'color' => $keep('color'),
            'permissions' => json_encode((object) $changes),
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ]);
        Roles::flush();

        $after = Roles::permissionsOf($role);
        $label = fn ($keys) => implode(', ', array_map(fn ($k) => config("roles.permissions")[$k]['label'] ?? $k, $keys));
        \App\Services\ActivityRecorder::note('updated', 'role', Roles::label($role), array_filter([
            'switched_on'  => [null, $label(array_values(array_diff($after, $before)))],
            'switched_off' => [null, $label(array_values(array_diff($before, $after)))],
        ], fn ($c) => $c[1] !== ''));
        Log::info('Panel role changed', [
            'role' => $role, 'by' => $request->user()->id,
            'on' => array_values(array_diff($after, $before)), 'off' => array_values(array_diff($before, $after)),
        ]);

        return redirect()->route('users.roles.index', ['role' => $role])
            ->with('success', Roles::label($role) . ' saved. It works from the next page they open.');
    }

    /** Built-in role back to how the panel shipped it. */
    public function reset(Request $request, string $role)
    {
        $this->ensureReady();
        $this->ensureChangeable($role);
        abort_if(Roles::isCustom($role), 404);

        DB::table('panel_roles')->where('role', $role)->delete();
        Roles::flush();
        \App\Services\ActivityRecorder::note('updated', 'role', Roles::label($role) . ' back to its default permissions');
        Log::info('Panel role reset', ['role' => $role, 'by' => $request->user()->id]);

        return redirect()->route('users.roles.index', ['role' => $role])->with('success', Roles::label($role) . ' is back to its default permissions.');
    }

    public function destroy(Request $request, string $role)
    {
        $this->ensureReady();
        abort_unless(Roles::isCustom($role), 404);

        $label = Roles::label($role);
        $count = User::where('role', $role)->count();
        if ($count > 0) {
            return redirect()->route('users.roles.index', ['role' => $role])
                ->with('error', $count . ' ' . Str::plural('person', $count) . ' still ' . ($count === 1 ? 'has' : 'have') . ' the ' . $label . ' role. Give them another role on the Users tab first.');
        }

        DB::table('panel_roles')->where('role', $role)->delete();
        Roles::flush();
        \App\Services\ActivityRecorder::note('deleted', 'role', $label);
        Log::info('Panel role deleted', ['role' => $role, 'by' => $request->user()->id]);

        return redirect()->route('users.roles.index')->with('success', $label . ' was deleted.');
    }

    private function validated(Request $request, ?string $role): array
    {
        $request->merge(['label' => trim((string) $request->input('label')), 'description' => trim((string) $request->input('description')) ?: null]);

        return $request->validate([
            'label' => ['required', 'string', 'max:40', function ($attribute, $value, $fail) use ($role) {
                foreach (Roles::all() as $key => $def) {
                    if ($key !== $role && mb_strtolower($def['label']) === mb_strtolower($value)) {
                        $fail('There is already a role called ' . $def['label'] . '.');
                    }
                }
            }],
            'description' => 'nullable|string|max:255',
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], ['label.required' => 'Give the role a name.', 'color.*' => 'Pick a colour.']);
    }

    /** A short key for users.role; never one that is in use, by a role or by a user. */
    private function newKey(string $label): string
    {
        $base = rtrim(substr(Str::slug($label), 0, 15), '-') ?: 'role';
        $key = $base;
        for ($i = 2; Roles::exists($key) || User::where('role', $key)->exists(); $i++) {
            $key = $base . '-' . $i;
        }

        return $key;
    }

    private function ensureChangeable(string $role): void
    {
        abort_unless(Roles::exists($role), 404);
        abort_if($role === Roles::ADMIN, 403, 'The admin role always has every permission.');
    }

    private function ensureReady(): void
    {
        abort_unless(Roles::editable(), 409, 'The panel_roles table does not exist yet. Run the migration first.');
    }
}
