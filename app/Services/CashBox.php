<?php

namespace App\Services;

use App\Models\CashClosing;
use App\Models\ClientWalletTransaction;
use App\Models\DueBillPayment;
use App\Models\FieldHandover;
use App\Models\HotspotPayment;
use App\Models\OfficeExpense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The office cash box: what should be in it, from the cash entries in the panel, and what was counted.
 *
 * Only payment method "cash" counts: bill payments, advance / deposit received, hotspot renewals in;
 * expenses (salaries are expenses too) and refunds out. A closing covers every day since the one before
 * it, so a holiday needs no closing of its own.
 *
 * Cash a collector took on the road is not in the box: it counts on the day the office takes it over.
 *
 * Entries of a day that is already closed can still be added, edited or deleted. All closings together
 * must equal all entries up to the last closed day; any gap is shown in the next closing as "changes in
 * closed days", so money cannot disappear that way unseen.
 */
class CashBox
{
    private $ready;

    /** False until the cash_closings migration has run. */
    public function ready(): bool
    {
        if ($this->ready === null) {
            $this->ready = Schema::hasTable('cash_closings');
        }

        return $this->ready;
    }

    public function last(): ?CashClosing
    {
        return CashClosing::orderByDesc('closed_on')->first();
    }

    /** Begin: this much cash was in the box at the start of $day. */
    public function start(Carbon $day, float $cash, ?int $userId): CashClosing
    {
        if ($this->last()) {
            throw ValidationException::withMessages(['cash' => 'The cash box was already started.']);
        }

        return CashClosing::create([
            'closed_on' => $day->copy()->subDay()->toDateString(), 'is_start' => true,
            'expected' => $cash, 'counted' => $cash, 'closed_by' => $userId,
        ]);
    }

    /**
     * What the box should hold at the end of $until.
     * from, until, opening, in / out (lines), cash_in, cash_out, late, expected, people, online
     */
    public function position(CashClosing $last, Carbon $until): array
    {
        $from = $last->closed_on->copy()->addDay()->toDateString();
        $to = $until->toDateString();
        $lines = $this->lines($from, $to);
        $in = round(array_sum(array_column($lines['in'], 'amount')), 2);
        $out = round(array_sum(array_column($lines['out'], 'amount')), 2);
        $late = $this->lateChanges($last);

        return [
            'from' => $last->closed_on->copy()->addDay(), 'until' => $until->copy(),
            'opening' => $last->left(), 'in' => $lines['in'], 'out' => $lines['out'],
            'cash_in' => $in, 'cash_out' => $out, 'late' => $late,
            'expected' => round($last->left() + $in - $out + $late, 2),
            'people' => $this->people($from, $to),
            'online' => $this->online($from, $to),
        ];
    }

    /** Save a count. $input: counted, other_in, other_note, handed_over, handed_to, note. */
    public function close(Carbon $until, array $input, ?int $userId, ?int $seenId = null): CashClosing
    {
        return DB::transaction(function () use ($until, $input, $userId, $seenId) {
            $last = CashClosing::orderByDesc('closed_on')->lockForUpdate()->first();
            if (!$last) {
                throw ValidationException::withMessages(['counted' => 'Start the cash box first.']);
            }
            if ($seenId !== null && $seenId !== (int) $last->id) {
                throw ValidationException::withMessages(['counted' => 'Somebody else closed the cash box meanwhile. Look at the new numbers first.']);
            }
            if ($until->toDateString() <= $last->closed_on->toDateString() || $until->isFuture() && !$until->isToday()) {
                throw ValidationException::withMessages(['closed_on' => 'Pick a day after the last closing and not after today.']);
            }

            $p = $this->position($last, $until);
            $other = round((float) ($input['other_in'] ?? 0), 2);
            $counted = round((float) $input['counted'], 2);
            $handed = round((float) ($input['handed_over'] ?? 0), 2);
            $expected = round($p['expected'] + $other, 2);
            $difference = round($counted - $expected, 2);

            if ($handed > $counted) {
                throw ValidationException::withMessages(['handed_over' => 'You cannot hand over more than the cash you counted.']);
            }
            if ($difference != 0.0 && trim((string) ($input['note'] ?? '')) === '') {
                throw ValidationException::withMessages(['note' => 'The cash is ' . number_format(abs($difference), 2) . ' ' . ($difference < 0 ? 'short' : 'over') . '. Write why in the note, or count again.']);
            }

            return CashClosing::create([
                'closed_on' => $until->toDateString(),
                'opening' => $p['opening'], 'cash_in' => $p['cash_in'], 'cash_out' => $p['cash_out'], 'late_changes' => $p['late'],
                'other_in' => $other, 'other_note' => $input['other_note'] ?? null,
                'expected' => $expected, 'counted' => $counted, 'difference' => $difference,
                'handed_over' => $handed, 'handed_to' => $input['handed_to'] ?? null, 'note' => $input['note'] ?? null,
                'details' => ['in' => $p['in'], 'out' => $p['out'], 'people' => $p['people'], 'online' => $p['online']],
                'closed_by' => $userId,
            ]);
        });
    }

    /** Entries of closed days changed since they were closed: what they add up to now minus what the closings counted. */
    public function lateChanges(CashClosing $last): float
    {
        $start = CashClosing::where('is_start', true)->orderBy('closed_on')->first();
        if (!$start || $start->closed_on->gte($last->closed_on)) {
            return 0.0;
        }
        $lines = $this->lines($start->closed_on->copy()->addDay()->toDateString(), $last->closed_on->toDateString());
        $now = array_sum(array_column($lines['in'], 'amount')) - array_sum(array_column($lines['out'], 'amount'));
        $counted = (float) CashClosing::where('is_start', false)->sum(DB::raw('cash_in - cash_out + late_changes'));

        return round($now - $counted, 2);
    }

    // ── the entries ───────────────────────────────────────────────────────────

    private function bills(string $from, string $to)
    {
        return $this->notOnTheRoad(DueBillPayment::query()->whereRaw(DueBillPayment::countedOnSql() . ' BETWEEN ? AND ?', [$from, $to]));
    }

    private function wallet(string $from, string $to, string $type)
    {
        return $this->notOnTheRoad(ClientWalletTransaction::query()->active()->where('type', $type)->whereBetween('txn_date', [$from, $to]));
    }

    private function notOnTheRoad($query)
    {
        // not cash (corrected to bKash later): never was in anybody's hand, counts as online like the others
        return FieldCollections::ready() ? $query->where(fn ($q) => $q->whereNull('field_collection_id')->orWhere('payment_method', '!=', 'cash')) : $query;
    }

    private function handedIn(string $from, string $to)
    {
        return FieldHandover::query()->whereBetween('handed_on', [$from, $to]);
    }

    private function hotspot(string $from, string $to)
    {
        return HotspotPayment::query()->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
    }

    private function expenses(string $from, string $to)
    {
        return OfficeExpense::query()->whereBetween('expense_date', [$from, $to]);
    }

    private function lines(string $from, string $to): array
    {
        $line = function (string $label, $query) {
            $r = $query->where('payment_method', 'cash')->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();

            return ['label' => $label, 'count' => (int) $r->n, 'amount' => round((float) $r->total, 2)];
        };
        $road = [];
        if (FieldCollections::ready()) {
            $r = $this->handedIn($from, $to)->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
            $road = $r->n ? [['label' => 'Handed in by collectors', 'count' => (int) $r->n, 'amount' => round((float) $r->total, 2)]] : [];
        }

        return [
            'in' => array_merge([
                $line('Bill payments', $this->bills($from, $to)),
                $line('Advance and deposit', $this->wallet($from, $to, ClientWalletTransaction::TYPE_RECEIVED)),
                $line('Hotspot renewals', $this->hotspot($from, $to)),
            ], $road),
            'out' => [
                $line('Expenses and salaries', $this->expenses($from, $to)),
                $line('Advance and deposit given back', $this->wallet($from, $to, ClientWalletTransaction::TYPE_REFUNDED)),
            ],
        ];
    }

    /** Cash per panel user: [name, in, out], the biggest first. */
    private function people(string $from, string $to): array
    {
        $sums = [];
        $add = function (string $side, $query, ?string $column) use (&$sums) {
            $rows = $query->where('payment_method', 'cash')->toBase()
                ->selectRaw(($column ?: 'NULL') . ' as who, SUM(amount) as total')->groupBy('who')->get();
            foreach ($rows as $r) {
                $sums[(int) $r->who][$side] = ($sums[(int) $r->who][$side] ?? 0) + (float) $r->total;
            }
        };
        $add('in', $this->bills($from, $to), DueBillPayment::tracksReceiver() ? 'received_by' : null);
        $add('in', $this->wallet($from, $to, ClientWalletTransaction::TYPE_RECEIVED), 'created_by');
        $add('in', $this->hotspot($from, $to), 'received_by');
        $add('out', $this->expenses($from, $to), 'created_by');
        $add('out', $this->wallet($from, $to, ClientWalletTransaction::TYPE_REFUNDED), 'created_by');

        if (FieldCollections::ready()) {
            foreach ($this->handedIn($from, $to)->toBase()->groupBy('user_id')->selectRaw('user_id as who, SUM(amount) as total')->get() as $r) {
                $sums[(int) $r->who]['in'] = ($sums[(int) $r->who]['in'] ?? 0) + (float) $r->total;
            }
        }

        $names = User::whereIn('id', array_keys($sums))->pluck('name', 'id');
        $out = [];
        foreach ($sums as $id => $s) {
            $out[] = ['name' => $names[$id] ?? ($id ? 'Deleted user' : 'Not recorded'), 'in' => round($s['in'] ?? 0, 2), 'out' => round($s['out'] ?? 0, 2)];
        }
        usort($out, fn ($a, $b) => $b['in'] + $b['out'] <=> $a['in'] + $a['out']);

        return $out;
    }

    /** Money that came in another way (bKash, bank ...). It is not in the box, shown for information. */
    private function online(string $from, string $to): float
    {
        $sum = 0;
        foreach ([$this->bills($from, $to), $this->wallet($from, $to, ClientWalletTransaction::TYPE_RECEIVED), $this->hotspot($from, $to)] as $q) {
            $sum += (float) $q->whereNotIn('payment_method', array_merge(['cash'], DueBillPayment::WALLET_METHODS))->sum('amount');
        }

        return round($sum, 2);
    }
}
