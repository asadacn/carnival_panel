<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBillPayment;
use App\Models\FieldCollection;
use App\Models\FieldHandover;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Collectors on the road. A collector sees only the clients the office gave them, takes cash (the bill is paid at
 * once and the client gets an SMS), and hands the cash in at the office.
 *
 * Cash in hand = the payments made from their visits, as they are in the books now, minus what the office took
 * over. A payment the office deletes or corrects therefore changes it too. That cash is not in the office cash box
 * until it is handed in (see CashBox).
 */
class FieldCollections
{
    /** What a collector can write down after a visit without money: BillFollowup result => Bangla. */
    public const ANSWERS = [
        'promised'  => 'পরে টাকা দেবে',
        'no_answer' => 'বাসায় কেউ নেই',
        'later'     => 'অন্য দিন যেতে বলেছে',
        'refused'   => 'দিতে চায় না',
        'other'     => 'অন্য কিছু',
    ];

    /** @var bool */
    private static $ready = false;

    private $bills;
    private $wallet;

    public function __construct(DueBillService $bills, ClientWalletService $wallet)
    {
        $this->bills = $bills;
        $this->wallet = $wallet;
    }

    /** False until the migration has run. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasColumn('client_wallet_transactions', 'field_collection_id');   // made last
    }

    /** Active users who go out collecting. Admins may do everything, so holding the permission says nothing about them. */
    public function collectors(): Collection
    {
        return User::orderBy('name')->get()->filter(fn ($u) => Roles::isActive($u) && !$u->isPanelAdmin() && Roles::allows($u, 'collection.own'))->values();
    }

    /** @return int[] */
    public function clientIds(int $userId): array
    {
        return DB::table('field_assignments')->where('user_id', $userId)->pluck('client_id')->map(fn ($id) => (int) $id)->all();
    }

    public function isTheirs(int $userId, int $clientId): bool
    {
        return DB::table('field_assignments')->where('user_id', $userId)->where('client_id', $clientId)->exists();
    }

    /** Give clients to a collector, or to nobody. Returns how many. */
    public function assign(array $clientIds, ?int $userId, int $by): int
    {
        $clientIds = Client::whereIn('id', $clientIds)->pluck('id')->all();
        DB::transaction(function () use ($clientIds, $userId, $by) {
            DB::table('field_assignments')->whereIn('client_id', $clientIds)->delete();
            if ($userId) {
                $rows = array_map(fn ($id) => ['client_id' => $id, 'user_id' => $userId, 'assigned_by' => $by, 'created_at' => now(), 'updated_at' => now()], $clientIds);
                foreach (array_chunk($rows, 300) as $some) {
                    DB::table('field_assignments')->insert($some);
                }
            }
        });
        ActivityRecorder::note('updated', 'client', count($clientIds) . ' clients: collector ' . ($userId ? optional(User::find($userId))->name : 'removed'));

        return count($clientIds);
    }

    /**
     * Take cash from a client: oldest bill first, the rest as advance when $keepExtra.
     *
     * @return array{collection: FieldCollection, new: bool, due: float, advance: float, sms: ?bool}
     */
    public function take(User $collector, Client $client, float $amount, bool $keepExtra, string $token): array
    {
        $amount = round($amount, 2);
        $result = DB::transaction(function () use ($collector, $client, $amount, $keepExtra, $token) {
            Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($old = FieldCollection::where('token', $token)->first()) {
                return ['collection' => $old, 'new' => false, 'due' => 0.0, 'advance' => 0.0];
            }
            $due = $this->wallet->outstandingDues($client);
            if ($amount <= 0) {
                throw new DueBillException('কত টাকা নিয়েছেন তা লিখুন।');
            }
            if ($amount > $due && !$keepExtra) {
                throw new DueBillException('বাকি আছে ৳' . PaymentGuide::money($due) . '। বেশি টাকা নিলে “বাড়তি টাকা অগ্রিম” ঘরে টিক দিন।');
            }

            $visit = FieldCollection::create(['token' => $token, 'user_id' => $collector->id, 'client_id' => $client->id, 'amount' => $amount]);
            $r = $this->bills->collectForClient($client, $amount, ['payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'notes' => 'Collected by ' . $collector->name]);
            DB::table('due_bill_payments')->whereIn('id', $r['payment_ids'])->update(['field_collection_id' => $visit->id]);
            if ($r['wallet_id']) {
                DB::table('client_wallet_transactions')->where('id', $r['wallet_id'])->update(['field_collection_id' => $visit->id]);
            }

            return ['collection' => $visit, 'new' => true, 'due' => $this->wallet->outstandingDues($client), 'advance' => $r['advance']];
        });
        // always, and the collector cannot switch it off: the client's own proof of what was paid
        $result['sms'] = $result['new'] ? $this->receipt($client, $collector, $amount, $result['due']) : null;

        return $result;
    }

    private function receipt(Client $client, User $collector, float $amount, float $due): ?bool
    {
        if (!$client->contact) {
            return null;
        }
        $text = 'নগদ ৳' . PaymentGuide::money($amount) . " পেয়েছি। কালেক্টর: {$collector->name}\nআইডি: {$client->username}\n"
            . ($due > 0 ? 'এখনো বাকি: ৳' . PaymentGuide::money($due) : 'কোনো বিল বাকি নেই।') . "\nধন্যবাদ। - " . isp_name($client->isp_code, ucfirst($client->isp_code ?? 'Carnival'));
        try {
            return (bool) logSms($client->contact, $text, 'unicode', $client->id, $client->username, 'bill_payment');
        } catch (\Throwable $e) {
            Log::warning('Collector receipt SMS failed: ' . $e->getMessage(), ['client_id' => $client->id]);

            return false;
        }
    }

    // ── the cash ──────────────────────────────────────────────────────────────

    /** Cash in hand per collector: [user_id => amount]. */
    public function inHand(?int $userId = null): array
    {
        $only = fn ($q, $column) => $userId ? $q->where($column, $userId) : $q;
        $sums = [];
        $payments = DB::table('due_bill_payments as p')->join('field_collections as f', 'f.id', '=', 'p.field_collection_id')->where('p.payment_method', 'cash');
        $advances = DB::table('client_wallet_transactions as p')->join('field_collections as f', 'f.id', '=', 'p.field_collection_id')
            ->where('p.payment_method', 'cash')->where('p.type', ClientWalletTransaction::TYPE_RECEIVED)->whereNull('p.voided_at');
        foreach ([$payments, $advances] as $q) {
            foreach ($only($q, 'f.user_id')->groupBy('f.user_id')->selectRaw('f.user_id AS who, SUM(p.amount) AS total')->get() as $r) {
                $sums[(int) $r->who] = ($sums[(int) $r->who] ?? 0) + (float) $r->total;
            }
        }
        foreach ($only(DB::table('field_handovers'), 'user_id')->groupBy('user_id')->selectRaw('user_id AS who, SUM(amount) AS total')->get() as $r) {
            $sums[(int) $r->who] = ($sums[(int) $r->who] ?? 0) - (float) $r->total;
        }

        return array_map(fn ($v) => round($v, 2), $sums);
    }

    public function cashOf(int $userId): float
    {
        return $this->inHand($userId)[$userId] ?? 0.0;
    }

    /** The office takes cash over from a collector. */
    public function receive(User $collector, float $amount, User $by, ?string $note): FieldHandover
    {
        $amount = round($amount, 2);
        if ($collector->id === $by->id) {
            throw new DueBillException('Somebody else has to take over your cash.');
        }
        $handover = DB::transaction(function () use ($collector, $amount, $by, $note) {
            User::whereKey($collector->id)->lockForUpdate()->first();        // two people in the office at once
            $hand = $this->cashOf($collector->id);
            if ($amount <= 0 || $amount > $hand) {
                throw new DueBillException($collector->name . ' has ৳' . PaymentGuide::money($hand) . ' in hand. Enter that much or less.');
            }

            return FieldHandover::create(['user_id' => $collector->id, 'amount' => $amount, 'handed_on' => now()->toDateString(), 'received_by' => $by->id, 'note' => $note]);
        });
        app()->terminating(function () use ($handover, $by) {
            try {
                app(WebPush::class)->toUsers([(int) $handover->user_id], [
                    'title' => 'অফিস ৳' . PaymentGuide::money($handover->amount) . ' বুঝে পেয়েছে',
                    'body'  => "নিয়েছেন: {$by->name}",
                    'url'   => route('collection.mine'),
                    'tag'   => 'handover-' . $handover->id,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Handover push failed: ' . $e->getMessage());
            }
        });

        return $handover;
    }

    /** One line per collector for the office. */
    public function overview(): Collection
    {
        $hand = $this->inHand();
        $people = $this->collectors();
        // somebody who stopped collecting but still has cash must stay in sight
        $people = $people->merge(User::whereIn('id', array_keys(array_filter($hand, fn ($v) => $v != 0)))->whereNotIn('id', $people->pluck('id'))->get());
        $clients = DB::table('field_assignments')->join('clients', 'clients.id', '=', 'field_assignments.client_id')->whereNull('clients.deleted_at')
            ->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS n')->pluck('n', 'user_id');
        $due = DB::table('field_assignments as a')->join('due_bills as b', 'b.client_id', '=', 'a.client_id')->join('clients as c', 'c.id', '=', 'a.client_id')->whereNull('c.deleted_at')
            ->whereIn('b.status', DueBillService::OPEN_STATUSES)->groupBy('a.user_id')->selectRaw('a.user_id, SUM(b.amount - b.paid_amount) AS n')->pluck('n', 'user_id');
        $today = FieldCollection::whereDate('created_at', today())->groupBy('user_id')->selectRaw('user_id, SUM(amount) AS total, COUNT(*) AS n')->get()->keyBy('user_id');
        $month = FieldCollection::where('created_at', '>=', now()->startOfMonth())->groupBy('user_id')->selectRaw('user_id, SUM(amount) AS total')->pluck('total', 'user_id');
        $last = FieldHandover::groupBy('user_id')->selectRaw('user_id, MAX(created_at) AS at')->pluck('at', 'user_id');

        return $people->map(fn ($u) => [
            'user' => $u, 'hand' => $hand[$u->id] ?? 0.0, 'clients' => (int) ($clients[$u->id] ?? 0), 'due' => round((float) ($due[$u->id] ?? 0), 2),
            'today' => (float) optional($today->get($u->id))->total, 'today_n' => (int) optional($today->get($u->id))->n,
            'month' => (float) ($month[$u->id] ?? 0), 'last' => $last[$u->id] ?? null,
        ])->sortByDesc('hand')->values();
    }
}
