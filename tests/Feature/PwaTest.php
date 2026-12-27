<?php

namespace Tests\Feature;

use App\Models\Technician;
use App\Models\User;
use App\Support\AssetVersion;
use Illuminate\Support\Facades\Hash;
use Tests\LocalDatabaseTestCase;

/** The panel as an installable app: manifest, service worker, offline page and the links to them. */
class PwaTest extends LocalDatabaseTestCase
{
    private function user(string $role = 'admin', array $extra = []): User
    {
        return User::forceCreate(array_merge([
            'name' => 'Pwa ' . $role, 'email' => 'pwa' . uniqid() . '@example.test',
            'password' => Hash::make('secret-pass'), 'role' => $role, 'is_active' => true,
        ], $extra));
    }

    private function assertHasPwaTags($response): void
    {
        $response->assertOk()
            ->assertSee('<link rel="manifest" href="' . asset('manifest.json') . '">', false)
            ->assertSee('rel="apple-touch-icon"', false)
            ->assertSee('name="theme-color"', false)
            ->assertSee('name="apple-mobile-web-app-status-bar-style"', false)
            ->assertSee('pwa/pwa.js?v=' . AssetVersion::current(), false);
    }

    public function test_manifest_has_what_browsers_need_to_install()
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertNotEmpty($manifest['name']);
        $this->assertLessThanOrEqual(12, strlen($manifest['short_name']));
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('/dashboard', $manifest['start_url']);

        $have = [];
        foreach ($manifest['icons'] as $icon) {
            [$w, $h] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$w}x{$h}", $icon['src']);
            $have[] = $icon['purpose'] . ' ' . $icon['sizes'];
        }
        foreach (['any 192x192', 'any 512x512', 'maskable 192x192', 'maskable 512x512'] as $need) {
            $this->assertContains($need, $have);
        }
    }

    /** public/.gitignore drops /assets, so a PWA file kept there would never reach the hosted panel. */
    public function test_pwa_files_are_outside_the_git_ignored_folder()
    {
        foreach (['manifest.json', 'offline.html', 'pwa/pwa.js', 'pwa/icon-192.png', 'pwa/icon-512.png', 'pwa/apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_service_worker_opens_without_login_and_without_a_session()
    {
        $response = $this->get('/sw.js');

        $response->assertOk()
            ->assertSee('const VERSION = "' . AssetVersion::current() . '"', false)
            ->assertSee('/offline.html', false);
        $this->assertStringContainsString('application/javascript', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_service_worker_only_stores_static_files()
    {
        $js = $this->get('/sw.js')->getContent();

        $this->assertStringContainsString("request.method !== 'GET'", $js);
        $this->assertSame(1, preg_match('#const STATIC_FILE = /(.+)/i;#', $js, $m));
        $pattern = '~' . $m[1] . '~i';

        foreach (['/web/css/style.css', '/assets/js/jquery.min.js', '/assets/css/@fortawesome/fontawesome-free/webfonts/fa-solid-900.woff2', '/pwa/icon-192.png'] as $static) {
            $this->assertSame(1, preg_match($pattern, $static), "$static should be cached");
        }
        foreach (['/', '/dashboard', '/clients', '/clients/5', '/my-tickets', '/due-bills', '/livewire/message/tech-tickets', '/sw.js',
                  '/uploads/clients/nid.jpg', '/storage/receipts/1.png'] as $private) {
            $this->assertSame(0, preg_match($pattern, $private), "$private must never be cached");
        }
    }

    public function test_offline_page_is_self_contained()
    {
        $html = file_get_contents(public_path('offline.html'));

        $this->assertStringContainsString('No internet connection', $html);
        $this->assertStringNotContainsString('http://', $html);
        $this->assertStringNotContainsString('https://', $html);
    }

    public function test_login_and_password_pages_link_the_app()
    {
        $login = $this->get('/login');
        $this->assertHasPwaTags($login);
        $login->assertSee('data-pwa-install hidden', false);

        $this->assertHasPwaTags($this->get(route('password.request')));
    }

    public function test_panel_and_technician_page_link_the_app()
    {
        $this->actingAs($this->user());
        $profile = $this->get(route('profile.show'));
        $this->assertHasPwaTags($profile);
        $profile->assertSee('data-pwa-install hidden', false);

        $tech = Technician::create(['name' => 'Rafiq Hasan', 'phone' => '01711' . random_int(100000, 999999), 'status' => 'active']);
        $this->actingAs($this->user('technician', ['technician_id' => $tech->id]));
        $mine = $this->get(route('tech.tickets'));
        $this->assertHasPwaTags($mine);
        $mine->assertSee('data-pwa-install hidden', false);
    }

    /** The installed app opens /dashboard; every kind of visitor must land somewhere useful. */
    public function test_start_url_works_for_guest_and_technician()
    {
        $this->get('/dashboard')->assertRedirect(route('login'));

        $tech = Technician::create(['name' => 'Sumon Ali', 'phone' => '01811' . random_int(100000, 999999), 'status' => 'active']);
        $this->actingAs($this->user('technician', ['technician_id' => $tech->id]));
        $this->get('/dashboard')->assertRedirect(route('tech.tickets'));
    }

    public function test_pages_carry_the_asset_version_but_ajax_does_not()
    {
        $this->get('/login')->assertHeader('X-Asset-Version', AssetVersion::current());
        $this->get('/login', ['X-Requested-With' => 'XMLHttpRequest'])->assertHeaderMissing('X-Asset-Version');
    }

    public function test_changing_a_css_file_changes_the_version()
    {
        $dir = sys_get_temp_dir() . '/pwa-' . uniqid();
        mkdir("$dir/web", 0777, true);
        mkdir("$dir/uploads");
        file_put_contents("$dir/web/style.css", 'a{}');

        $first = AssetVersion::forPath($dir);
        $this->assertSame($first, AssetVersion::forPath($dir));

        file_put_contents("$dir/uploads/logo.png", 'x');
        $this->assertSame($first, AssetVersion::forPath($dir), 'uploads are not cached, so they do not matter');

        file_put_contents("$dir/web/style.css", 'a{color:red}');
        clearstatcache();
        $this->assertNotSame($first, AssetVersion::forPath($dir));

        array_map('unlink', ["$dir/web/style.css", "$dir/uploads/logo.png"]);
        array_map('rmdir', ["$dir/web", "$dir/uploads", $dir]);
    }
}
