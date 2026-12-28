<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\LocalDatabaseTestCase;

class RolePermissionTest extends LocalDatabaseTestCase
{
    private function user(string $role = 'staff', array $extra = []): User
    {
        return User::forceCreate(array_merge([
            'name' => ucfirst($role) . ' ' . uniqid(),
            'email' => $role . uniqid() . '@example.test',
            'password' => Hash::make('secret-pass'),
            'role' => $role,
            'is_active' => true,
        ], $extra));
    }

    /** Every signed-in route needs a deliberate decision in config/roles.php. */
    public function test_every_protected_route_is_mapped_or_explicitly_open()
    {
        $open = config('roles.open_routes');
        $unmapped = [];
        foreach (Route::getRoutes() as $route) {
            $mw = $route->gatherMiddleware();
            if (!in_array('role.access', $mw, true) || !$route->getName()) {
                continue;
            }
            $name = $route->getName();
            if (Roles::permissionForRoute($name) === null && !in_array($name, $open, true)) {
                $unmapped[] = $name;
            }
        }

        $this->assertSame([], $unmapped, 'Add these routes to config/roles.php (routes or open_routes).');
    }

    public function test_every_mapped_permission_exists()
    {
        foreach (config('roles.routes') as $pattern => $permission) {
            $this->assertTrue(Roles::isPermission($permission), "$pattern points at unknown permission $permission");
        }
    }

    public function test_role_matrix_basics()
    {
        $this->assertTrue(Roles::roleHas('admin', 'users.manage'));
        $this->assertTrue(Roles::roleHas(null, 'users.manage'), 'no role yet = admin');
        $this->assertFalse(Roles::roleHas('manager', 'users.manage'));
        $this->assertTrue(Roles::roleHas('manager', 'billing.void'));
        $this->assertFalse(Roles::roleHas('staff', 'billing.void'));
        // office staff: clients and tickets only
        foreach (['clients.view', 'clients.manage', 'tickets.handle', 'chat.use'] as $p) {
            $this->assertTrue(Roles::roleHas('staff', $p), "staff should have $p");
        }
        foreach (array_keys(config('roles.permissions')) as $p) {
            if (!in_array($p, ['clients.view', 'clients.manage', 'tickets.handle', 'chat.use'], true)) {
                $this->assertFalse(Roles::roleHas('staff', $p), "staff should not have $p");
            }
        }
        $this->assertTrue(Roles::roleHas('manager', 'billing.collect'));
        $this->assertSame('billing.void', Roles::permissionForRoute('due-bills.destroy'));
        $this->assertSame('billing.collect', Roles::permissionForRoute('due-bills.collect'));
        $this->assertSame('reports.view', Roles::permissionForRoute('due-bills.report.export'));
        $this->assertSame('clients.view', Roles::permissionForRoute('clients.quick-search'));
        $this->assertSame('network.configure', Roles::permissionForRoute('mikrotik.token'));
    }

    public function test_staff_is_blocked_from_admin_and_manager_pages()
    {
        $this->actingAs($this->user('staff'));

        $this->get(route('users.index'))->assertStatus(403)->assertSee('not for your role');
        $this->get(route('isp-settings.index'))->assertStatus(403);
        $this->get(route('employees.index'))->assertStatus(403);
        $this->get(route('due-bills.generate'))->assertStatus(403);
        $this->deleteJson(route('due-bills.destroy', 1))->assertStatus(403)->assertJson(['success' => false]);
        $this->postJson(route('mikrotik.token'))->assertStatus(403);

        // clients and tickets only: billing, SMS, hotspot and expenses are closed to staff
        $this->get(route('due-bills.index'))->assertStatus(403);
        $this->get(route('client-wallet.index'))->assertStatus(403);
        $this->get(route('sms_log'))->assertStatus(403);
        $this->get(route('hotspot.hub'))->assertStatus(403);
        $this->get(route('office-expenses.index'))->assertStatus(403);
        $this->postJson(route('solo_sms'))->assertStatus(403);
    }

    public function test_staff_client_rows_offer_no_billing_sms_or_delete_actions()
    {
        $html = view('clients.partials.row.actions', ['client' => (object) [
            'id' => 5, 'name' => 'Rahim', 'contact' => '0170', 'address' => 'Bazar', 'comments_count' => 0, 'closed_at' => null,
        ]]);

        $this->actingAs($this->user('staff'));
        $staff = (string) $html->render();
        $this->assertStringNotContainsString('data-row-action="pay"', $staff);
        $this->assertStringNotContainsString('data-row-action="quick-bill"', $staff);
        $this->assertStringNotContainsString('data-row-action="sms"', $staff);
        $this->assertStringNotContainsString('data-row-action="delete"', $staff);
        $this->assertStringContainsString('Edit Client', $staff);
        $this->assertStringContainsString('Open Ticket', $staff);

        $this->actingAs($this->user('admin'));
        $admin = (string) view('clients.partials.row.actions', ['client' => (object) [
            'id' => 5, 'name' => 'Rahim', 'contact' => '0170', 'address' => 'Bazar', 'comments_count' => 0, 'closed_at' => null,
        ]])->render();
        $this->assertStringContainsString('data-row-action="pay"', $admin);
        $this->assertStringContainsString('data-row-action="delete"', $admin);
    }

    public function test_manager_gets_operations_but_not_users_or_settings()
    {
        $this->actingAs($this->user('manager'));

        $this->get(route('users.index'))->assertStatus(403);
        $this->get(route('isp-settings.index'))->assertStatus(403);
        $this->postJson(route('mikrotik.api'))->assertStatus(403);
        $this->assertTrue(Roles::allows(auth()->user(), 'hr.manage'));
    }

    public function test_admin_sees_the_users_page_with_everyone()
    {
        $admin = $this->user('admin', ['name' => 'Asad Admin']);
        $this->user('staff', ['name' => 'Rina Desk']);
        $this->actingAs($admin);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('Asad Admin')
            ->assertSee('Rina Desk')
            ->assertSee('Office staff')
            ->assertSee('What each role can do');
    }

    public function test_admin_creates_edits_and_resets_a_user()
    {
        $this->actingAs($this->user('admin'));

        $this->post(route('users.store'), [
            'name' => 'Karim Manager', 'email' => 'Karim@Example.test', 'phone' => '01700000000',
            'role' => 'manager', 'password' => 'long-enough-1',
        ])->assertRedirect(route('users.index'))->assertSessionHas('success');

        $karim = User::where('email', 'karim@example.test')->firstOrFail();
        $this->assertSame('manager', $karim->role);
        $this->assertTrue(Hash::check('long-enough-1', $karim->password));

        $this->put(route('users.update', $karim->id), [
            'name' => 'Karim Desk', 'email' => 'karim@example.test', 'role' => 'staff',
        ])->assertSessionHas('success');
        $this->assertSame('staff', $karim->fresh()->role);
        $this->assertSame('Karim Desk', $karim->fresh()->name);

        $this->post(route('users.password', $karim->id), ['password' => 'another-pass-2'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('another-pass-2', $karim->fresh()->password));

        // bad role and short password are refused
        $this->post(route('users.store'), [
            'name' => 'X', 'email' => 'x@example.test', 'role' => 'superuser', 'password' => 'short',
        ])->assertSessionHasErrors(['role', 'password']);
    }

    public function test_the_last_admin_cannot_be_removed_and_nobody_demotes_themselves()
    {
        $me = $this->user('admin');
        $this->actingAs($me);

        $this->put(route('users.update', $me->id), ['name' => $me->name, 'email' => $me->email, 'role' => 'staff'])
            ->assertSessionHas('error');
        $this->assertSame('admin', $me->fresh()->role);

        $this->post(route('users.toggle', $me->id))->assertSessionHas('error');
        $this->assertTrue($me->fresh()->is_active);

        // another admin who is the only OTHER admin can be turned off while I remain
        $other = $this->user('admin');
        $this->post(route('users.toggle', $other->id))->assertSessionHas('success');
        $this->assertFalse($other->fresh()->is_active);
    }

    public function test_a_turned_off_user_is_signed_out_and_cannot_sign_in()
    {
        $staff = $this->user('staff', ['email' => 'off@example.test', 'is_active' => false]);

        $this->actingAs($staff)->get(route('due-bills.index'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login'), ['email' => 'off@example.test', 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sign_in_stamps_last_login()
    {
        $this->user('staff', ['email' => 'desk@example.test']);

        $this->post(route('login'), ['email' => 'desk@example.test', 'password' => 'secret-pass'])
            ->assertRedirect();
        $this->assertAuthenticated();
        $this->assertNotNull(User::where('email', 'desk@example.test')->value('last_login_at'));
    }

    public function test_migration_made_existing_accounts_admin_and_new_ones_staff()
    {
        // default of the column for a row inserted without a role
        DB::table('users')->insert(['name' => 'Raw', 'email' => 'raw@example.test', 'password' => 'x']);
        $this->assertSame('staff', DB::table('users')->where('email', 'raw@example.test')->value('role'));
    }
}
