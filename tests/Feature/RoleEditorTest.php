<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/** Roles & permissions page: an admin changes what roles may do and makes new ones. */
class RoleEditorTest extends LocalDatabaseTestCase
{
    private function user(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'), 'role' => $role, 'is_active' => true,
        ]);
    }

    private function save(string $role, array $permissions, array $extra = [])
    {
        $def = Roles::all()[$role];

        return $this->put(route('users.roles.update', $role), $extra + [
            'label' => $def['label'], 'description' => $def['description'], 'color' => $def['color'], 'permissions' => $permissions,
        ]);
    }

    public function test_every_permission_is_in_one_group_and_the_config_is_consistent(): void
    {
        $keys = array_keys(config('roles.permissions'));
        $this->assertEqualsCanonicalizing($keys, array_merge(...array_column(config('roles.groups'), 'permissions')));
        foreach (config('roles.permissions') as $key => $def) {
            foreach ($def['needs'] ?? [] as $need) {
                $this->assertContains($need, $keys);
                foreach ($def['roles'] as $role) {
                    $this->assertTrue(Roles::defaultHas($role, $need), "$role has $key but not $need");
                }
            }
        }
    }

    public function test_only_an_admin_opens_or_uses_the_page(): void
    {
        foreach (['manager', 'staff', 'technician'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('users.roles.index'))->assertStatus(403);
            $this->save($role, ['settings.manage'])->assertStatus(403);
            $this->post(route('users.roles.store'), ['label' => 'Mine', 'color' => '#8B5CF6'])->assertStatus(403);
            $this->post(route('users.roles.reset', $role))->assertStatus(403);
        }
        $this->assertSame(0, DB::table('panel_roles')->count());

        $this->actingAs($this->user('admin'));
        foreach (['', '?role=staff', '?role=admin', '?role=nobody', '?role[]=x'] as $q) {
            $this->get(route('users.roles.index') . $q)->assertOk()->assertSee('Billing')->assertSee('Collect payments');
        }
        $this->get(route('users.index'))->assertOk()->assertSee(route('users.roles.index'));
    }

    public function test_switching_a_permission_works_at_once_and_can_be_put_back(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');

        $this->actingAs($staff)->get(route('due-bills.index'))->assertStatus(403);

        // on: Collect payments; off: tickets
        $this->actingAs($admin);
        $this->save('staff', ['clients.view', 'clients.manage', 'billing.collect', 'chat.use'])->assertRedirect(route('users.roles.index', ['role' => 'staff']))->assertSessionHas('success');
        $this->assertSame(['billing.collect' => true, 'tickets.handle' => false], json_decode(DB::table('panel_roles')->where('role', 'staff')->value('permissions'), true));
        $this->get(route('users.roles.index', ['role' => 'staff']))->assertOk()->assertSee('CHANGED')->assertSee('Back to default');

        $this->actingAs($staff);
        $this->get(route('due-bills.index'))->assertOk();
        $this->get(route('tickets.live'))->assertStatus(403);
        $this->get(route('dashboard'))->assertRedirect(route('due-bills.index'));
        $this->assertTrue($staff->can('billing.collect'));
        // other roles are untouched
        $this->assertTrue(Roles::roleHas('manager', 'tickets.handle'));

        $this->actingAs($admin)->post(route('users.roles.reset', 'staff'))->assertSessionHas('success');
        $this->actingAs($staff)->get(route('due-bills.index'))->assertStatus(403);
        $this->get(route('tickets.live'))->assertOk();
    }

    public function test_admin_and_locked_permissions_cannot_be_changed(): void
    {
        $this->actingAs($this->user('admin'));

        $this->save('admin', [])->assertStatus(403);
        $this->post(route('users.roles.reset', 'admin'))->assertStatus(403);
        // even a row written straight into the table takes nothing from an admin
        DB::table('panel_roles')->insert(['role' => 'admin', 'label' => 'Nobody', 'permissions' => json_encode(['users.manage' => false, 'billing.collect' => false])]);
        Roles::flush();
        $this->assertTrue(Roles::roleHas('admin', 'users.manage') && Roles::roleHas('admin', 'billing.collect'));
        $this->assertSame('Admin', Roles::label('admin'));

        // users.manage and tickets.own ignore what is sent
        $this->save('manager', array_merge(Roles::permissionsOf('manager'), ['users.manage', 'tickets.own']))->assertSessionHas('success');
        $this->assertFalse(Roles::roleHas('manager', 'users.manage'));
        $this->assertFalse(Roles::roleHas('manager', 'tickets.own'));
        $this->save('technician', [])->assertSessionHas('success');
        $this->assertTrue(Roles::roleHas('technician', 'tickets.own'));

        $this->save('manager', ['no.such.permission'])->assertSessionHasErrors('permissions.0');
        $this->put(route('users.roles.update', 'ghost'), ['label' => 'x', 'color' => '#111111'])->assertNotFound();
    }

    public function test_a_permission_brings_what_it_needs(): void
    {
        $this->actingAs($this->user('admin'));
        $this->save('staff', ['network.configure', 'billing.void']);
        $this->assertEqualsCanonicalizing(
            ['network.configure', 'network.manage', 'hotspot.use', 'billing.void', 'billing.collect'],
            Roles::permissionsOf('staff')
        );
    }

    public function test_a_new_role_from_making_to_deleting(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);

        $this->post(route('users.roles.store'), ['label' => ' Bill collector ', 'description' => 'Collects on the road', 'color' => '#8B5CF6', 'copy_from' => 'staff'])
            ->assertRedirect(route('users.roles.index', ['role' => 'bill-collector']));
        $this->assertSame(['clients.view', 'clients.manage', 'tickets.handle', 'chat.use'], Roles::permissionsOf('bill-collector'));
        $this->save('bill-collector', ['billing.collect'])->assertSessionHas('success');

        // offered on the Users page and given to someone
        $this->get(route('users.index'))->assertOk()->assertSee('u-role-bill-collector', false);
        $this->post(route('users.store'), ['name' => 'Rafi', 'email' => 'rafi@example.test', 'role' => 'bill-collector', 'password' => 'long-enough-1'])->assertSessionHas('success');
        $rafi = User::where('email', 'rafi@example.test')->firstOrFail();
        $this->actingAs($rafi)->get(route('due-bills.index'))->assertOk();
        $this->get(route('clients.index'))->assertStatus(403)->assertSee('Bill collector');
        $this->get(route('profile.show'))->assertOk()->assertSee('Bill collector');

        // same name twice, bad colour, copying the admin role
        $this->actingAs($admin);
        $this->post(route('users.roles.store'), ['label' => 'bill COLLECTOR', 'color' => '#8B5CF6'])->assertSessionHasErrors('label');
        $this->post(route('users.roles.store'), ['label' => 'Other', 'color' => 'red;'])->assertSessionHasErrors('color');
        $this->post(route('users.roles.store'), ['label' => 'Other', 'color' => '#8B5CF6', 'copy_from' => 'admin'])->assertSessionHasErrors('copy_from');
        // a name that would make the key of a built-in role, and a Bangla one
        $this->post(route('users.roles.store'), ['label' => 'Admin!', 'color' => '#8B5CF6'])->assertSessionHasNoErrors();
        $this->assertSame([], Roles::permissionsOf('admin-2'));
        $this->post(route('users.roles.store'), ['label' => 'কালেক্টর', 'color' => '#8B5CF6'])->assertSessionHasNoErrors();
        $this->assertContains('কালেক্টর', array_column(Roles::all(), 'label'));

        // cannot go while someone has it
        $this->delete(route('users.roles.destroy', 'bill-collector'))->assertSessionHas('error');
        $this->assertTrue(Roles::exists('bill-collector'));
        $rafi->forceFill(['role' => 'staff'])->save();
        $this->delete(route('users.roles.destroy', 'bill-collector'))->assertSessionHas('success');
        $this->assertFalse(Roles::exists('bill-collector'));
        // built-in roles cannot be deleted
        $this->delete(route('users.roles.destroy', 'staff'))->assertNotFound();
    }

    public function test_a_built_in_role_can_be_renamed(): void
    {
        $this->actingAs($this->user('admin'));
        $this->save('staff', Roles::permissionsOf('staff'), ['label' => 'Front desk', 'color' => '#E11D48'])->assertSessionHas('success');
        $this->assertSame('Front desk', Roles::label('staff'));
        $this->assertSame(['clients.view', 'clients.manage', 'tickets.handle', 'chat.use'], Roles::permissionsOf('staff'));
        $this->get(route('users.index'))->assertSee('Front desk')->assertDontSee('Office staff');
    }

    /** Whatever single permission a role has, its people land on a page they may open. */
    public function test_a_role_with_one_permission_has_a_first_page(): void
    {
        foreach (config('roles.permissions') as $permission => $def) {
            if (!empty($def['locked'])) {
                continue;
            }
            $permissions = array_fill_keys(Roles::withNeeds([$permission]), true);
            DB::table('panel_roles')->updateOrInsert(['role' => 'solo'], ['is_custom' => true, 'label' => 'Solo', 'permissions' => json_encode($permissions)]);
            Roles::flush();

            $home = Roles::homeRouteForRole('solo');
            $needed = Roles::permissionForRoute($home);
            $this->assertTrue($needed === null || isset($permissions[$needed]), "$permission leads to $home, which needs $needed");
            $this->assertTrue(\Illuminate\Support\Facades\Route::getRoutes()->getByName($home)->methods()[0] === 'GET', $home);
            $this->assertNotSame('profile.show', $home, $permission);
        }
    }
}
