<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Panel users and their roles. Admin only (route permission users.manage).
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $ready = $this->rolesReady();

        $users = User::query()->orderBy('name')->get();
        $counts = ['all' => $users->count()];
        foreach (Roles::keys() as $role) {
            $counts[$role] = $users->filter(fn ($u) => $u->panelRole() === $role)->count();
        }
        $counts['off'] = $users->filter(fn ($u) => !Roles::isActive($u))->count();

        return view('users.index', [
            'users' => $users,
            'counts' => $counts,
            'roles' => Roles::all(),
            'permissions' => config('roles.permissions'),
            'matrix' => Roles::matrix(),
            'ready' => $ready,
            'me' => $request->user(),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureReady();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'role' => ['required', Rule::in(Roles::keys())],
            'password' => 'required|string|min:8|max:100',
        ]);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'],
            'is_active' => true,
            'password' => Hash::make($data['password']),
        ]);

        return $this->done($request, $user->name . ' can now sign in as ' . Roles::label($user->role) . '.');
    }

    public function update(Request $request, User $user)
    {
        $this->ensureReady();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:20',
            'role' => ['required', Rule::in(Roles::keys())],
        ]);

        if ($user->panelRole() === Roles::ADMIN && $data['role'] !== Roles::ADMIN) {
            if ($user->is($request->user())) {
                return $this->fail($request, 'You cannot remove your own admin role. Ask another admin to do it.');
            }
            if ($this->activeAdminCount() <= 1) {
                return $this->fail($request, 'This is the last active admin. Make someone else admin first.');
            }
        }

        $user->fill([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'],
        ])->save();

        return $this->done($request, $user->name . ' saved as ' . Roles::label($user->role) . '.');
    }

    public function password(Request $request, User $user)
    {
        $data = $request->validate([
            'password' => 'required|string|min:8|max:100',
        ]);

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        return $this->done($request, 'New password set for ' . $user->name . '.');
    }

    public function toggle(Request $request, User $user)
    {
        $this->ensureReady();

        if ($user->is($request->user())) {
            return $this->fail($request, 'You cannot turn off your own account.');
        }

        $turnOff = Roles::isActive($user);
        if ($turnOff && $user->panelRole() === Roles::ADMIN && $this->activeAdminCount() <= 1) {
            return $this->fail($request, 'This is the last active admin, so it cannot be turned off.');
        }

        $user->forceFill([
            'is_active' => !$turnOff,
            // signs the person out of "remember me" sessions as well
            'remember_token' => $turnOff ? \Illuminate\Support\Str::random(60) : $user->remember_token,
        ])->save();

        return $this->done($request, $user->name . ($turnOff ? ' is turned off and cannot sign in.' : ' can sign in again.'));
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->where(fn ($q) => $q->where('role', Roles::ADMIN)->orWhereNull('role'))
            ->where('is_active', true)
            ->count();
    }

    private function rolesReady(): bool
    {
        return Schema::hasColumn('users', 'role') && Schema::hasColumn('users', 'is_active');
    }

    private function ensureReady(): void
    {
        abort_unless($this->rolesReady(), 409, 'The users table has no role column yet. Run the migration first.');
    }

    private function done(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->route('users.index')->with('success', $message);
    }

    private function fail(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return redirect()->route('users.index')->with('error', $message);
    }
}
