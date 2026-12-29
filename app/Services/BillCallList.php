<?php

namespace App\Services;

use App\Models\BillFollowup;
use App\Models\Client;
use App\Models\DueBill;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Clients with unpaid bills, one row per client, sorted into: call today, later, not due yet.
 * A client is on today's list when a bill is past its due date and nobody wrote down a later day,
 * or when the day written down has come. Paid clients leave the list by themselves.
 */
class BillCallList
{
    const TODAY = 'today';
    const LATER = 'later';
    const NOT_DUE = 'not_due';

    public function ready(): bool
    {
        return Schema::hasTable('bill_followups');
    }

    /**
     * The client said on which day they will pay. On that day they are on today's list, and
     * DailyNotices reminds the collectors (and the client by SMS).
     */
    public function promise(Client $client, string $payOn, ?string $note, float $due): BillFollowup
    {
        $note = trim((string) $note);

        return BillFollowup::create([
            'client_id' => $client->id,
            'result'    => 'promised',
            'next_on'   => $payOn,
            'due_then'  => round($due, 2),
            'note'      => $note === '' ? null : Str::limit($note, 250),
            'user_id'   => auth()->id(),
        ]);
    }

    /** @param int[]|null $clientIds only these clients (a collector's own) */
    public function rows(?array $clientIds = null): Collection
    {
        $today = Carbon::today();
        $bills = DueBill::with('client')->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->whereColumn('amount', '>', 'paid_amount')->whereHas('client')
            ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds))
            ->orderBy('year')->orderBy('month')->orderBy('id')->get()->groupBy('client_id');
        $calls = BillFollowup::with('user')->whereIn('client_id', $bills->keys())->orderByDesc('id')->get()->groupBy('client_id');

        return $bills->map(function ($open, $clientId) use ($calls, $today) {
            $dueOn = $open->min('due_date');
            // calls about older bills that are paid by now say nothing about these ones
            $since = $open->min('created_at');
            $history = $calls->get($clientId, collect())->filter(fn ($c) => !$since || $c->created_at->gte($since))->values();
            $call = $history->first();
            $overdue = $dueOn && $dueOn->lt($today) ? $dueOn->diffInDays($today) : 0;

            if ($call) {
                $list = $call->next_on->lte($today) ? self::TODAY : self::LATER;
            } else {
                $list = $overdue > 0 ? self::TODAY : self::NOT_DUE;
            }

            return [
                'client'  => $open->first()->client,
                'bills'   => $open,
                'due'     => round($open->sum(fn ($b) => (float) $b->amount - (float) $b->paid_amount), 2),
                'due_on'  => $dueOn,
                'overdue' => $overdue,
                'call'    => $call,
                'history' => $history,
                'list'    => $list,
                'broken'  => $call && $call->result === 'promised' && $call->next_on->lt($today),
                'reminded_at' => $open->max('reminder_sent_at'),
            ];
        })->values()->sort(function ($a, $b) {
            // broken promises first, then promises for today, then the longest overdue
            $rank = fn ($r) => $r['broken'] ? 0 : ($r['list'] === self::TODAY && $r['call'] && $r['call']->result === 'promised' ? 1 : 2);
            if ($a['list'] === self::LATER && $b['list'] === self::LATER) {
                return [$a['call']->next_on->timestamp, -$a['due']] <=> [$b['call']->next_on->timestamp, -$b['due']];
            }

            return [$rank($a), -$a['overdue'], -$a['due']] <=> [$rank($b), -$b['overdue'], -$b['due']];
        })->values();
    }
}
