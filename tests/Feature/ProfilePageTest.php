<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\LocalDatabaseTestCase;

class ProfilePageTest extends LocalDatabaseTestCase
{
    private function user(string $role = 'staff', array $extra = []): User
    {
        return User::forceCreate(array_merge([
            'name' => 'Rina Akter', 'email' => 'rina' . uniqid() . '@example.test',
            'password' => Hash::make('old-password-1'), 'role' => $role, 'is_active' => true,
        ], $extra));
    }

    public function test_any_role_sees_its_own_profile_and_permissions()
    {
        $this->actingAs($this->user('staff', ['phone' => '01711111111']));

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Rina Akter')
            ->assertSee('Office staff')
            ->assertSee('01711111111')
            ->assertSee('Open and handle tickets, technicians')    // a staff permission
            ->assertDontSee('Collect payments, advance and deposit')
            ->assertDontSee('Panel users and roles');                // an admin-only one
    }

    public function test_details_are_saved_but_role_cannot_be_changed_here()
    {
        $me = $this->user('staff');
        $this->actingAs($me);

        $this->put(route('profile.update'), [
            'name' => '  Rina Begum ', 'email' => 'Rina.New@Example.test', 'phone' => '01822222222',
            'locale' => 'bn', 'role' => 'admin',
        ])->assertRedirect(route('profile.show'))->assertSessionHas('profile_saved');

        $me->refresh();
        $this->assertSame('Rina Begum', $me->name);
        $this->assertSame('rina.new@example.test', $me->email);
        $this->assertSame('01822222222', $me->phone);
        $this->assertSame('bn', $me->locale);
        $this->assertSame('staff', $me->role);
    }

    public function test_email_must_be_unique()
    {
        $other = $this->user('staff');
        $this->actingAs($this->user('staff'));

        $this->from(route('profile.show'))
            ->put(route('profile.update'), ['name' => 'X', 'email' => $other->email, 'locale' => 'en'])
            ->assertSessionHasErrorsIn('details', 'email');
    }

    public function test_password_change_needs_the_current_password()
    {
        $me = $this->user('manager');
        $this->actingAs($me);

        $this->put(route('profile.password'), [
            'current_password' => 'wrong', 'password' => 'brand-new-pass-9', 'password_confirmation' => 'brand-new-pass-9',
        ])->assertSessionHasErrorsIn('password', 'current_password');
        $this->assertTrue(Hash::check('old-password-1', $me->fresh()->password));

        $this->from(route('profile.show'))->put(route('profile.password'), [
            'current_password' => 'old-password-1', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrorsIn('password', 'password');

        $this->put(route('profile.password'), [
            'current_password' => 'old-password-1', 'password' => 'brand-new-pass-9', 'password_confirmation' => 'brand-new-pass-9',
        ])->assertSessionHas('password_saved');
        $this->assertTrue(Hash::check('brand-new-pass-9', $me->fresh()->password));
    }

    public function test_menu_links_to_the_profile_page()
    {
        $this->actingAs($this->user('admin'));

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee(route('profile.show'), false)
            ->assertDontSee('id="EditProfileModal"', false);
    }
}
