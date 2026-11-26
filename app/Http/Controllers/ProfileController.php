<?php

namespace App\Http\Controllers;

use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The signed-in person's own profile: see their account and role, change
 * their name / email / phone / language, and change their password.
 * Role and on/off status are not editable here (admins do that on /users).
 */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $role = $user->panelRole();

        $allowed = collect(config('roles.permissions'))
            ->filter(fn ($def, $key) => Roles::roleHas($role, $key))
            ->map(fn ($def) => $def['label'])
            ->values();

        return view('profile.show', [
            'user' => $user,
            'role' => $role,
            'roleDef' => Roles::all()[$role] ?? null,
            'allowed' => $allowed,
            'hasPhone' => Schema::hasColumn('users', 'phone'),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $hasPhone = Schema::hasColumn('users', 'phone');

        $data = $request->validateWithBag('details', [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:20',
            'locale' => ['required', Rule::in(['en', 'bn'])],
        ]);

        $fill = [
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'locale' => $data['locale'],
        ];
        if ($hasPhone) {
            $fill['phone'] = $data['phone'] ?: null;
        }

        $user->forceFill($fill)->save();
        session(['locale' => $data['locale']]);

        return redirect()->route('profile.show')->with('profile_saved', 'Your details are saved.');
    }

    public function password(Request $request)
    {
        $user = $request->user();

        $data = $request->validateWithBag('password', [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:100|confirmed|different:current_password',
        ], [
            'password.different' => 'The new password must be different from the current one.',
        ]);

        if (!Hash::check($data['current_password'], $user->password)) {
            return redirect()->to(route('profile.show') . '#password')
                ->withErrors(['current_password' => 'Your current password is not correct.'], 'password');
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            // ends "remember me" sign-ins on other devices
            'remember_token' => Str::random(60),
        ])->save();

        return redirect()->to(route('profile.show') . '#password')->with('password_saved', 'Password changed. Use the new one next time you sign in.');
    }
}
