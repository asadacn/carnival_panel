<?php

namespace App\Services;

use App\Models;
use App\Support\Roles;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Writes down what signed-in people add, change and delete, from the models' own events, so no
 * screen has to remember to do it. Work nobody is signed in for (scheduler, router sync) is left out.
 *
 * Lines wait in memory and are saved after the response has gone out: no page gets slower, and a
 * change that was rolled back leaves no line. A failure here never breaks the page.
 *
 * Changes made straight in a table (DB::table, query()->update()) fire no event: call note() there.
 */
class ActivityRecorder
{
    /** model => [key, label] */
    const MODELS = [
        Models\DueBillPayment::class          => ['payment', 'Payment'],
        Models\DueBill::class                 => ['bill', 'Bill'],
        Models\ClientWalletTransaction::class => ['wallet', 'Advance / deposit'],
        Models\Client::class                  => ['client', 'Client'],
        Models\ClientComment::class           => ['comment', 'Client comment'],
        Models\BillFollowup::class            => ['call', 'Bill call'],
        Models\FieldHandover::class           => ['field_handover', 'Cash from a collector'],
        Models\PaymentClaim::class            => ['payment_claim', 'Portal payment'],
        Models\HotspotPayment::class          => ['hotspot_payment', 'Hotspot renewal'],
        Models\HotspotClient::class           => ['hotspot_client', 'Hotspot client'],
        Models\HotspotExtension::class        => ['hotspot_extension', 'Hotspot extension'],
        Models\OfficeExpense::class           => ['expense', 'Expense'],
        Models\CashClosing::class             => ['cash_closing', 'Cash closing'],
        Models\Investment::class              => ['investment', 'Investment'],
        Models\Employee::class                => ['employee', 'Employee'],
        Models\SalarySlip::class              => ['salary', 'Salary slip'],
        Models\SalaryPayment::class           => ['salary_payment', 'Salary payment'],
        Models\SalaryAdvance::class           => ['salary_advance', 'Salary advance'],
        Models\Ticket::class                  => ['ticket', 'Ticket'],
        Models\InventoryItem::class           => ['stock_item', 'Stock item'],
        Models\InventoryMovement::class       => ['stock', 'Stock movement'],
        Models\Package::class                 => ['package', 'Package'],
        Models\Area::class                    => ['area', 'Area'],
        Models\Collector::class               => ['collector', 'Collector'],
        Models\CardSeller::class              => ['card_seller', 'Card seller'],
        Models\NetworkPoint::class            => ['network_point', 'Box / pole'],
        Models\Technician::class              => ['technician', 'Technician'],
        Models\User::class                    => ['user', 'Panel user'],
        Models\Isp::class                     => ['isp', 'ISP settings'],
        Models\IspSetting::class              => ['setting', 'Setting'],
    ];

    /** Subjects without a model of their own, written with note(). */
    const OTHER = ['role' => 'Role', 'backup' => 'Database backup', 'hotspot_card' => 'Hotspot zones'];

    /** Fields that say nothing by themselves, or follow from another line. */
    const SKIP = [
        '*'       => ['id', 'created_at', 'updated_at', 'deleted_at', 'remember_token', 'created_by', 'user_id'],
        'bill'    => ['paid_amount', 'status', 'reminder_sent_at'],     // follow the payments
        'user'    => ['last_login_at'],
        'salary'  => ['paid_amount', 'status', 'created_by'],
        'cash_closing' => ['details'],
        'stock_item' => ['stock'],                                      // follows the movements
    ];

    /** Settings the panel writes for itself while somebody happens to be signed in. */
    const OWN_SETTINGS = '/^(db_backup_status_|hotspot_tick|hotspot_wan|expiry_alerts_|voice_|mikrotik_(last_|leases|resets|usage_reset|router_status|script_version|unknown_devices|backup_last_|panel_url|public_url))/';

    const SECRET = '/password|token|secret|api_?key/i';
    const HIDDEN = '(hidden)';

    private $waiting = [];

    public static function label(string $subject): string
    {
        foreach (self::MODELS as [$key, $label]) {
            if ($key === $subject) {
                return $label;
            }
        }

        return self::OTHER[$subject] ?? ucfirst(str_replace('_', ' ', $subject));
    }

    /** key => label, for the filter. */
    public static function subjects(): array
    {
        return collect(self::MODELS)->mapWithKeys(fn ($m) => [$m[0] => $m[1]])->merge(self::OTHER)->sort()->all();
    }

    public function listen(): void
    {
        foreach (['created', 'updated', 'deleted', 'restored'] as $action) {
            Event::listen("eloquent.{$action}: *", function ($event, $data) use ($action) {
                $model = $data[0] ?? null;
                if ($model instanceof Model && isset(self::MODELS[get_class($model)]) && auth()->check()) {
                    $this->safely(fn () => $this->model($action, $model));
                }
            });
        }
        Event::listen(Login::class, function (Login $e) {
            $this->safely(fn () => $this->add(Roles::isActive($e->user) ? 'login' : 'refused', 'user', [
                'subject_id' => $e->user->getAuthIdentifier(), 'title' => Roles::isActive($e->user) ? $e->user->name : $e->user->name . ' (account is off)',
            ], $e->user));
        });
        // only for accounts that exist: guesses at unknown addresses would fill the log
        Event::listen(Failed::class, function (Failed $e) {
            if ($e->user) {
                $this->safely(fn () => $this->add('refused', 'user', ['subject_id' => $e->user->getAuthIdentifier(), 'title' => 'Wrong password for ' . $e->user->name]));
            }
        });
        app()->terminating(fn () => $this->flush());
    }

    /** For work that fires no model event. $changes: field => [old, new]. */
    public static function note(string $action, string $subject, ?string $title = null, array $changes = [], ?int $clientId = null): void
    {
        $me = app(self::class);
        $me->safely(fn () => $me->add($action, $subject, ['title' => $title, 'changes' => $changes, 'client_id' => $clientId]));
    }

    /** Save the waiting lines. */
    public function flush(): void
    {
        $rows = $this->waiting;
        $this->waiting = [];
        if (!$rows) {
            return;
        }
        $this->safely(function () use ($rows) {
            if (!Schema::hasTable('activity_logs')) {
                return;   // its migration has not run yet
            }
            foreach (array_chunk($rows, 200) as $some) {
                DB::table('activity_logs')->insert($some);
            }
        });
    }

    private function model(string $action, Model $model): void
    {
        [$subject] = self::MODELS[get_class($model)];
        if ($subject === 'setting' && preg_match(self::OWN_SETTINGS, (string) $model->key)) {
            return;
        }
        if ($subject === 'ticket' && $action === 'updated') {
            return;   // the ticket's own timeline has every step
        }

        $changes = [];
        if ($action === 'updated') {
            foreach ($model->getChanges() as $field => $new) {
                $changes[$field] = [$model->getRawOriginal($field), $new];
            }
        } elseif ($action === 'deleted') {
            foreach ($model->getAttributes() as $field => $old) {
                if ($old !== null && $old !== '') {
                    $changes[$field] = [$old, null];
                }
            }
        }
        // a deleted record is kept whole, a bill's paid amount too
        $skip = array_merge(self::SKIP['*'], $action === 'updated' ? self::SKIP[$subject] ?? [] : []);
        $changes = array_diff_key($changes, array_flip($skip));
        if ($action === 'updated' && !$changes) {
            return;
        }
        if ($subject === 'setting' && preg_match(self::SECRET, (string) $model->key)) {
            $changes = array_map(fn () => [self::HIDDEN, self::HIDDEN], $changes);
        }

        $this->add($action, $subject, [
            'subject_id' => $model->getKey(),
            'client_id'  => $subject === 'client' ? $model->getKey() : ($model->getAttributes()['client_id'] ?? null),
            'title'      => $this->title($subject, $model),
            'changes'    => $changes,
        ]);
    }

    private function add(string $action, string $subject, array $more, $user = null): void
    {
        $user = $user ?: auth()->user();
        $changes = [];
        foreach ($more['changes'] ?? [] as $field => [$old, $new]) {
            $changes[$field] = preg_match(self::SECRET, $field) ? [self::HIDDEN, self::HIDDEN] : [$this->short($old), $this->short($new)];
        }
        $row = [
            'user_id' => $user ? $user->getAuthIdentifier() : null, 'user_name' => $user ? mb_substr((string) $user->name, 0, 120) : null,
            'action' => $action, 'subject' => $subject, 'subject_id' => $more['subject_id'] ?? null, 'client_id' => $more['client_id'] ?? null,
            'title' => isset($more['title']) ? mb_substr((string) $more['title'], 0, 255) : null,
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'ip' => request()->ip(), 'created_at' => now()->toDateTimeString(),
        ];
        // inside a transaction this waits for the commit; a rollback drops it
        DB::afterCommit(function () use ($row) {
            $this->waiting[] = $row;
        });
    }

    private function title(string $subject, Model $m): string
    {
        $a = $m->getAttributes();
        $tk = fn ($v) => '৳' . number_format((float) $v, 2);
        switch ($subject) {
            case 'payment':
            case 'hotspot_payment':
                return $tk($a['amount'] ?? 0) . ' ' . ($a['payment_method'] ?? '');
            case 'bill':
                return date('M Y', mktime(0, 0, 0, (int) ($a['month'] ?? 1), 1, (int) ($a['year'] ?? 2000))) . ', ' . $tk($a['amount'] ?? 0);
            case 'wallet':
                return ucfirst($a['wallet'] ?? '') . ' ' . ($a['type'] ?? '') . ' ' . $tk($a['amount'] ?? 0);
            case 'expense':
                return ($a['title'] ?? '') . ', ' . $tk($a['amount'] ?? 0);
            case 'investment':
                return ($a['type'] ?? '') . ', ' . $tk($a['amount'] ?? 0);
            case 'salary_payment':
            case 'salary_advance':
                return trim((string) optional(Models\Employee::withTrashed()->find($a['employee_id'] ?? 0))->name . ', ' . $tk($a['amount'] ?? 0), ', ');
            case 'salary':
                return trim((string) optional(Models\Employee::withTrashed()->find($a['employee_id'] ?? 0))->name . ', ' . ($a['month'] ?? '') . '/' . ($a['year'] ?? ''), ', ');
            case 'cash_closing':
                return substr((string) ($a['closed_on'] ?? ''), 0, 10) . ', counted ' . $tk($a['counted'] ?? 0);
            case 'call':
                return $m->label() . ', ' . substr((string) ($a['next_on'] ?? ''), 0, 10);
            case 'stock':
                return trim((string) optional(Models\InventoryItem::withTrashed()->find($a['inventory_item_id'] ?? 0))->name . ' ' . ($a['type'] ?? '') . ' ' . ($a['quantity'] ?? ''));
            case 'hotspot_extension':
                return ($a['days'] ?? '') . ' days';
            case 'comment':
                return Str::limit((string) ($a['body'] ?? ''), 120);
            case 'ticket':
                return '#' . $m->getKey();
            case 'setting':
                return ucfirst(str_replace(['_', '.'], ' ', (string) ($a['key'] ?? '')));
        }

        return (string) ($a['name'] ?? $a['title'] ?? $a['area'] ?? $a['isp_name'] ?? '#' . $m->getKey());
    }

    private function short($v)
    {
        if ($v === null || is_bool($v) || is_int($v) || is_float($v)) {
            return $v;
        }

        return Str::limit(is_scalar($v) ? (string) $v : (string) json_encode($v), 300);
    }

    private function safely(callable $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
