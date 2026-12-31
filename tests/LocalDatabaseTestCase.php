<?php

namespace Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDO;

/**
 * Base class for tests that need a real MySQL database.
 *
 * SAFETY: the application's .env points at the LIVE server. These tests never use it.
 * The connection is forced onto a throw-away database on the local MySQL server
 * (Laragon: 127.0.0.1, user root, no password) before anything touches the database,
 * and every test runs inside a transaction that is rolled back.
 *
 * Override with WALLET_TEST_DB_HOST / _PORT / _USERNAME / _PASSWORD / WALLET_TEST_DB
 * environment variables if your local MySQL is set up differently.
 *
 * Only the tables the billing code needs are created (the full migration history cannot
 * be replayed on an empty database).
 */
abstract class LocalDatabaseTestCase extends TestCase
{
    /** Migrations required by the billing / wallet / ticket code, in order. */
    protected const MIGRATIONS = [
        '2014_10_12_000000_create_users_table',
        '2021_11_16_203626_create_clients_table',
        '2021_11_21_073804_create_packages_table',
        '2025_09_01_154120_modify_clients_table',
        '2025_12_19_231255_alter_clients_table_add_isp_support',
        '2025_12_31_120000_add_cable_return_management_to_clients',
        '2026_03_22_014316_update_clients_unique_key_with_isp_code',
        '2026_04_03_023346_create_due_bills_table',
        '2026_04_03_023416_create_due_bill_payments_table',
        '2026_08_08_000000_add_reminder_sent_at_to_due_bills_table',
        '2026_08_29_192308_create_isp_settings_table',
        '2026_08_29_194819_create_isps_table',
        '2026_09_14_000001_add_commission_percentage_to_isps_table',
        '2026_10_13_000001_add_auto_push_paid_invoice_to_isps_table',
        '2026_09_08_015640_add_locale_to_users_table',
        '2022_04_19_213513_create_sms_logs_table',
        '2026_09_10_180000_create_sms_campaigns_table',
        '2026_09_10_180100_update_sms_logs_table',
        '2026_09_02_000000_add_isp_code_to_packages_table',
        '2026_05_09_000001_create_client_comments_table',
        '2022_02_20_135743_create_s_m_s__t_e_m_p_a_l_t_e_s_table',
        '2026_11_08_000001_create_client_wallet_transactions_table',
        '2026_11_08_000002_add_wallet_methods_to_due_bill_payments_table',
        // tickets: complain_types and technicians must exist before tickets (its foreign keys)
        '2025_10_07_014000_create_complain_types_table',
        '2025_10_07_021844_create_technicians_table',
        '2025_10_07_013846_create_tickets_table',
        '2025_10_11_014408_create_ticket_timelines_table',
        '2025_10_11_020800_add_performed_by_to_ticket_timelines_table',
        '2026_09_13_000000_add_assigned_at_to_tickets_table',
        // employees & salary (salary payments / advances also write office_expenses rows)
        '2026_09_11_000001_create_office_expenses_table',
        '2026_11_09_000001_create_employee_salary_tables',
        // hotspot clients + MikroTik auto block
        '2021_12_09_191010_create_hotspot_zones_table',
        '2022_08_15_095201_add_ups_hotspot_zones_table',
        '2023_12_28_234719_add_gps_attributes_to_hotspot_zones_table',
        '2023_09_17_233031_create_hotspot_clients_table',
        '2025_08_22_211103_add_column_name_to_hotspot_clients',
        '2026_11_22_000001_add_network_access_to_hotspot_clients_table',
        '2026_11_22_000002_create_hotspot_client_devices_table',
        '2026_11_22_000003_create_hotspot_device_usage_table',
        '2026_11_23_000001_create_hotspot_payments_table',
        '2026_11_23_000002_add_speed_to_hotspot_clients_table',
        '2026_11_23_000003_add_fair_usage_and_extensions_to_hotspot_clients',
        '2026_11_25_000001_create_hotspot_notifications_table',
        // card sellers (shown on hotspot zones)
        '2022_09_27_203549_create_card_sellers_table',
        // inventory + new-connection tickets (tickets.kind, nullable clients.username)
        '2021_12_01_213554_create_investments_table',
        '2026_11_27_000001_create_inventory_tables',
        '2026_11_27_000002_new_connection_tickets',
        // areas (outage alerts group tickets by the area named in the client's address)
        '2022_01_06_161411_create_areas_table',
        // panel roles (admin / manager / staff)
        '2026_11_25_000002_add_role_to_users_table',
        // technician accounts (users.technician_id)
        '2026_11_28_000001_add_technician_id_to_users_table',
        // who received a bill payment
        '2026_12_27_000001_add_received_by_to_due_bill_payments_table',
        '2026_12_27_000002_add_counted_on_to_due_bill_payments_table',
        '2026_12_27_000003_create_panel_roles_table',
        '2026_12_27_000004_create_client_expiry_alerts_table',
        '2026_12_28_000001_create_cash_closings_table',
        '2026_12_28_000002_create_bill_followups_table',
        '2026_12_28_000003_create_activity_logs_table',
        '2026_12_28_000004_create_chat_tables',
        '2026_12_28_000005_create_push_subscriptions_table',
        '2026_12_29_000001_add_reply_mention_ticket_to_chat_messages',
        '2026_12_29_000002_add_chat_tools',
        '2026_12_30_000001_create_payment_claims_table',
        '2026_12_30_000002_create_ticket_ratings_table',
        '2026_12_30_000003_create_field_collection_tables',
        '2027_01_01_000001_add_edited_forwarded_to_chat_messages',
        '2027_01_01_000002_create_network_points_table',
    ];

    protected static $schemaReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();

        // Nothing has queried the database yet, so it is safe to repoint it now.
        $config = $app['config'];
        $config->set('database.default', 'mysql');
        $config->set('database.connections.mysql.host', $this->localEnv('WALLET_TEST_DB_HOST', '127.0.0.1'));
        $config->set('database.connections.mysql.port', $this->localEnv('WALLET_TEST_DB_PORT', '3306'));
        $config->set('database.connections.mysql.database', $this->localEnv('WALLET_TEST_DB', 'carnival_wallet_scratch'));
        $config->set('database.connections.mysql.username', $this->localEnv('WALLET_TEST_DB_USERNAME', 'root'));
        $config->set('database.connections.mysql.password', $this->localEnv('WALLET_TEST_DB_PASSWORD', ''));
        $app['db']->purge('mysql');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $host = (string) config('database.connections.mysql.host');
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->fail("Refusing to run: test database host is '{$host}', expected the local machine.");
        }

        // These tests empty tables (inside a transaction that is rolled back), so they must only
        // ever run against a database that is clearly meant for tests.
        $database = (string) config('database.connections.mysql.database');
        if (!preg_match('/(scratch|test)/i', $database)) {
            $this->fail("Refusing to run: '{$database}' does not look like a scratch/test database (its name must contain 'scratch' or 'test').");
        }

        // Never send real SMS or call any external API from a test.
        // (and do not let the real .env decide what a test sees: no keys, no chat ids)
        config([
            'services.mram.api_key'           => '',
            'services.mram.sender_id'         => '',
            'services.telegram.bot_token'     => '',
            'services.telegram.chat_id'       => '',
            'services.telegram.group_chat_id' => '',
        ]);
        Http::fake();

        $this->prepareSchema();

        DB::beginTransaction();

        // Start every test from empty billing tables, whatever an earlier run left behind.
        // Rolled back with the transaction, so nothing is lost for good.
        foreach ([
            'field_assignments', 'field_collections', 'field_handovers', 'payment_claims', 'ticket_ratings', 'chat_tasks', 'chat_reactions', 'push_subscriptions', 'chat_reads', 'chat_messages', 'chat_conversations',
            'areas', 'inventory_movements', 'inventory_items', 'salary_payments', 'salary_advances', 'salary_slips', 'employees', 'office_expenses',
            'ticket_timelines', 'tickets', 'technicians', 'complain_types',
            'bill_followups', 'activity_logs', 'cash_closings', 'client_expiry_alerts', 'hotspot_notifications', 'hotspot_extensions', 'hotspot_payments', 'hotspot_device_usage', 'hotspot_client_devices', 'hotspot_clients', 'client_wallet_transactions', 'due_bill_payments', 'due_bills', 'sms_logs', 'sms_campaigns', 'client_comments', 'clients', 'users',
        ] as $table) {
            DB::table($table)->delete();
        }

        // The users table defaults new accounts to the "staff" role. Tests that just need a
        // signed-in user (actingAs a forceCreate'd user) mean "someone who can do everything",
        // so a user created without a role here is an admin. Role tests set the role explicitly.
        \App\Models\User::creating(function ($user) {
            if (empty($user->role)) {
                $user->role = 'admin';
            }
        });
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    protected function prepareSchema(): void
    {
        if (static::$schemaReady) {
            return;
        }

        $database = (string) config('database.connections.mysql.database');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            $this->fail('Invalid test database name.');
        }

        try {
            $pdo = new PDO(
                'mysql:host=' . config('database.connections.mysql.host') . ';port=' . config('database.connections.mysql.port'),
                (string) config('database.connections.mysql.username'),
                (string) config('database.connections.mysql.password')
            );
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            $this->markTestSkipped('Local MySQL is not available for database tests: ' . $e->getMessage());
        }

        foreach (static::MIGRATIONS as $file) {
            Artisan::call('migrate', [
                '--path'  => 'database/migrations/' . $file . '.php',
                '--force' => true,
            ]);
        }

        static::$schemaReady = true;
    }

    private function localEnv(string $key, string $default): string
    {
        $value = getenv($key);

        return $value === false ? $default : (string) $value;
    }
}
