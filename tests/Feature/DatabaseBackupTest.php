<?php

namespace Tests\Feature;

use App\Models\IspSetting;
use App\Models\User;
use App\Services\DatabaseBackups;
use App\Services\DatabaseDumper;
use Carbon\Carbon;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PDO;
use Tests\LocalDatabaseTestCase;

/** Database backups: a dump restores to the same data, files are pruned, failures are reported, admins only. */
class DatabaseBackupTest extends LocalDatabaseTestCase
{
    private $dir;
    private $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/db-backups-' . uniqid());
        config(['backup.dir' => $this->dir]);
        IspSetting::where('key', 'like', DatabaseBackups::STATUS_PREFIX . '%')->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->dir);
        foreach ($this->made as $db) {
            $this->pdo()->exec("DROP DATABASE IF EXISTS `{$db}`");
        }
        parent::tearDown();
    }

    private function pdo(string $db = ''): PDO
    {
        $c = config('database.connections.mysql');

        return new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4" . ($db ? ";dbname={$db}" : ''), $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function database(string $suffix): string
    {
        $name = config('database.connections.mysql.database') . '_' . $suffix . '_test';
        $this->made[] = $name;
        $this->pdo()->exec("DROP DATABASE IF EXISTS `{$name}`");
        $this->pdo()->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");

        return $name;
    }

    private function file(string $day, string $time = '023000'): string
    {
        File::ensureDirectoryExists($this->dir);
        $name = "backup-{$day}_{$time}.sql.gz";
        File::put($this->dir . '/' . $name, 'x');

        return $name;
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    public function test_a_dump_restores_to_exactly_the_same_data()
    {
        $from = $this->database('from');
        $to = $this->database('to');
        $src = $this->pdo($from);
        $src->exec("SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO', time_zone = '+06:00'");
        $src->exec("CREATE TABLE z_parent (id INT PRIMARY KEY AUTO_INCREMENT, name TEXT, raw BLOB, price DECIMAL(10,2), on_flag BIT(1), at TIMESTAMP NULL, `odd ``name` VARCHAR(20), twice INT GENERATED ALWAYS AS (price * 2) STORED) ENGINE=InnoDB CHARACTER SET utf8mb4");
        $src->exec('CREATE TABLE a_child (id INT PRIMARY KEY AUTO_INCREMENT, parent_id INT NULL, CONSTRAINT fk FOREIGN KEY (parent_id) REFERENCES z_parent (id)) ENGINE=InnoDB');
        $src->exec('CREATE TABLE m_empty (id INT PRIMARY KEY)');
        $src->exec('CREATE VIEW names AS SELECT name FROM z_parent');
        $src->exec('CREATE TRIGGER t BEFORE INSERT ON a_child FOR EACH ROW SET NEW.parent_id = NEW.parent_id');
        $add = $src->prepare('INSERT INTO z_parent (id, name, raw, price, on_flag, at, `odd ``name`) VALUES (?, ?, ?, ?, 1, ?, ?)');
        $add->execute([0, "রহিম 'quote' \"double\" \\ slash;\n-- line\r\n😀", random_bytes(300) . "\0'", '-12.50', '2026-12-28 01:02:03', '']);
        $add->execute([7, null, '', null, null, null]);
        for ($i = 10; $i < 40; $i++) {   // more than one INSERT
            $add->execute([$i, str_repeat('অ', 15000), null, $i, null, 'x' . $i]);
        }
        $src->exec('INSERT INTO a_child VALUES (1, 0), (2, 7), (3, NULL)');

        $file = $this->dir . '/x.sql.gz';
        File::ensureDirectoryExists($this->dir);
        $done = app(DatabaseDumper::class)->dump(array_merge(config('database.connections.mysql'), ['database' => $from]), $file);
        $this->assertSame(['tables' => 3, 'rows' => 35], $done);

        // restore it statement by statement, the way phpMyAdmin / mysql read DELIMITER
        $sql = gzdecode(File::get($file));
        $this->assertStringNotContainsString('DEFINER=', $sql);
        $sql = preg_replace('/^DELIMITER .*$/m', '', str_replace(';;', ';', $sql));
        $c = config('database.connections.mysql');
        $my = new \mysqli($c['host'], $c['username'], $c['password'], $to, (int) $c['port']);
        $my->multi_query($sql);
        do {
            $this->assertSame('', $my->error);
        } while ($my->more_results() && $my->next_result());
        $this->assertSame('', $my->error);
        $my->close();

        $dst = $this->pdo($to);
        foreach (['z_parent', 'a_child', 'm_empty', 'names'] as $t) {
            $order = $t === 'names' ? '' : ' ORDER BY id';
            $this->assertSame($src->query("SELECT * FROM {$t}{$order}")->fetchAll(PDO::FETCH_ASSOC), $dst->query("SELECT * FROM {$t}{$order}")->fetchAll(PDO::FETCH_ASSOC), $t);
        }
        $this->assertCount(1, $dst->query('SHOW TRIGGERS')->fetchAll());
        $this->assertSame($src->query('SHOW CREATE TABLE a_child')->fetch(PDO::FETCH_NUM)[1], $dst->query('SHOW CREATE TABLE a_child')->fetch(PDO::FETCH_NUM)[1]);

        // a cut-off file is noticed
        File::put($file, substr(File::get($file), 0, 2000));
        $this->assertFalse(app(DatabaseDumper::class)->complete($file));
    }

    public function test_old_files_go_but_one_a_month_stays()
    {
        Carbon::setTestNow('2026-12-28 10:00:00');
        for ($i = 0; $i < 30; $i++) {
            $this->file(now()->subDays($i)->toDateString());
        }
        $this->file('2026-12-28', '090000');
        $this->file('2026-12-27', '200000');
        foreach (['2026-10-31', '2026-10-15', '2026-09-30', '2026-08-31', '2026-07-31', '2026-06-30'] as $day) {
            $this->file($day);
        }
        File::put($this->dir . '/notes.txt', 'mine');

        app(DatabaseBackups::class)->prune(now());
        $names = app(DatabaseBackups::class)->files()->pluck('name');
        $this->assertContains('backup-2026-12-28_090000.sql.gz', $names);
        $this->assertContains('backup-2026-12-28_023000.sql.gz', $names);
        $this->assertContains('backup-2026-12-27_200000.sql.gz', $names);
        $this->assertNotContains('backup-2026-12-27_023000.sql.gz', $names);
        $this->assertContains('backup-2026-12-15_023000.sql.gz', $names);
        $this->assertNotContains('backup-2026-12-14_023000.sql.gz', $names);
        $this->assertContains('backup-2026-11-30_023000.sql.gz', $names);
        $this->assertContains('backup-2026-10-31_023000.sql.gz', $names);
        $this->assertNotContains('backup-2026-10-15_023000.sql.gz', $names);
        $this->assertContains('backup-2026-07-31_023000.sql.gz', $names);
        $this->assertNotContains('backup-2026-06-30_023000.sql.gz', $names);
        $this->assertFileExists($this->dir . '/notes.txt');
    }

    public function test_only_an_admin_makes_sees_and_downloads_backups()
    {
        $name = $this->file(now()->toDateString());
        foreach (['manager', 'staff'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('db-backups.index'))->assertStatus(403);
            $this->post(route('db-backups.store'))->assertStatus(403);
            $this->get(route('db-backups.download', $name))->assertStatus(403);
        }

        $this->actingAs($this->user('admin'));
        $this->get(route('db-backups.index'))->assertOk()->assertSee('No good backup in the last 48 hours');
        $this->get('/dashboard')->assertOk()->assertSee('No good database backup');
        $this->post(route('db-backups.store'))->assertSessionHasNoErrors()->assertSessionHas('bk_ok');
        $this->assertFalse(app(DatabaseBackups::class)->late());
        $this->get(route('db-backups.index'))->assertOk()->assertDontSee('No good backup in the last')->assertSee(gethostname());
        $this->get('/dashboard')->assertDontSee('No good database backup');

        $newest = app(DatabaseBackups::class)->files()->first()['name'];
        $this->assertSame([], glob($this->dir . '/*.part'));
        $this->get(route('db-backups.download', $newest))->assertOk()->assertDownload($newest);
        $this->get('/settings/database-backup/..%2F..%2F.env')->assertStatus(404);
        $this->get('/settings/database-backup/last-try')->assertStatus(404);
        $this->get(route('scheduled-tasks.index'))->assertSee('Database backup')->assertSee('A recent backup exists');
    }

    public function test_a_failure_is_told_and_leaves_the_old_files()
    {
        config(['services.telegram.bot_token' => 't', 'services.telegram.chat_id' => '1']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response(['ok' => true])]);
        $old = $this->file(now()->subDays(3)->toDateString());
        $this->mock(DatabaseDumper::class)->shouldReceive('dump')->andThrow(new \RuntimeException('disk full'));

        $this->artisan('db:backup --if-due')->assertExitCode(1);
        Http::assertSentCount(1);
        $this->assertSame([$old], app(DatabaseBackups::class)->files()->pluck('name')->all());
        $this->assertStringContainsString('disk full', app(DatabaseBackups::class)->places()->first()['error']);
        $this->assertTrue(app(DatabaseBackups::class)->late());

        $this->artisan('db:backup --if-due')->assertExitCode(0);   // not again right away
        Http::assertSentCount(1);
        $this->actingAs($this->user('admin'))->post(route('db-backups.store'))->assertSessionHasErrors('backup');
    }

    public function test_the_office_pc_task_makes_one_a_day()
    {
        $this->artisan('hotspot:tick')->assertExitCode(0);
        $this->assertCount(0, app(DatabaseBackups::class)->files());
        $this->artisan('hotspot:tick --from=task')->assertExitCode(0);
        $this->artisan('hotspot:tick --from=task')->assertExitCode(0);
        $this->assertCount(1, app(DatabaseBackups::class)->files());
    }
}
