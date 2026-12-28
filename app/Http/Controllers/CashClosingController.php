<?php

namespace App\Http\Controllers;

use App\Models\CashClosing;
use App\Services\CashBox;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Office → Cash closing: count the cash box at the end of the day. */
class CashClosingController extends Controller
{
    private $box;

    public function __construct(CashBox $box)
    {
        $this->box = $box;
    }

    public function index(Request $request)
    {
        $last = $this->box->ready() ? $this->box->last() : null;
        $until = Carbon::today();
        if ($last && $request->filled('until')) {
            try {
                $asked = Carbon::createFromFormat('!Y-m-d', (string) $request->query('until'));
                $until = $asked->gt($last->closed_on) && $asked->lte(Carbon::today()) ? $asked : $until;
            } catch (\Throwable $e) {
                // not a date: today
            }
        }
        $open = $last && $until->gt($last->closed_on);

        return view('cash_closing.index', [
            'ready'    => $this->box->ready(),
            'last'     => $last,
            'until'    => $until,
            'position' => $open ? $this->box->position($last, $until) : null,
            'late'     => $last && !$open ? $this->box->lateChanges($last) : 0,
            'closings' => $last ? CashClosing::with('closer')->orderByDesc('closed_on')->paginate(20)->fragment('history') : null,
            'onRoad'   => \App\Services\FieldCollections::ready() ? array_sum(app(\App\Services\FieldCollections::class)->inHand()) : 0,
            'isAdmin'  => $request->user()->isPanelAdmin(),
        ]);
    }

    /** Admin: how much cash is in the box when counting starts. */
    public function start(Request $request)
    {
        abort_unless($request->user()->isPanelAdmin() && $this->box->ready(), 403);
        $data = $request->validate(['cash' => 'required|numeric|min:0|max:99999999', 'day' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $this->box->start(Carbon::createFromFormat('!Y-m-d', $data['day']), (float) $data['cash'], $request->user()->id);

        return redirect()->route('cash-closing.index')->with('cc_ok', 'Started. Count the cash and close at the end of the day.');
    }

    public function store(Request $request)
    {
        abort_unless($this->box->ready(), 404);
        $data = $request->validate([
            'closed_on'   => 'required|date_format:Y-m-d',
            'last_id'     => 'required|integer',
            'counted'     => 'required|numeric|min:0|max:99999999',
            'other_in'    => 'nullable|numeric|min:0|max:99999999',
            'other_note'  => 'nullable|string|max:255|required_with:other_in',
            'handed_over' => 'nullable|numeric|min:0|max:99999999',
            'handed_to'   => 'nullable|string|max:120',
            'note'        => 'nullable|string|max:500',
        ], ['other_note.required_with' => 'Write where the other cash came from.']);

        $c = $this->box->close(Carbon::createFromFormat('!Y-m-d', $data['closed_on']), $data, $request->user()->id, (int) $data['last_id']);
        $this->tell($c, $request->user()->name);

        return redirect()->route('cash-closing.index')->with('cc_ok', 'Closed ' . $c->closed_on->format('d M Y') . '. '
            . ($c->difference == 0 ? 'The cash matches.' : number_format(abs($c->difference), 2) . ($c->difference < 0 ? ' short.' : ' over.')));
    }

    /** Admin: take back the newest closing (typed wrong). Its days are open again. */
    public function destroy(Request $request, CashClosing $closing)
    {
        abort_unless($request->user()->isPanelAdmin(), 403);
        if (!$closing->is($this->box->last())) {
            return redirect()->route('cash-closing.index')->withErrors(['closing' => 'Only the newest closing can be undone.']);
        }
        Log::info('Cash closing undone', ['closing' => $closing->toArray(), 'user_id' => $request->user()->id]);
        $closing->delete();

        return redirect()->route('cash-closing.index')->with('cc_ok', 'The closing of ' . $closing->closed_on->format('d M Y') . ' was undone.');
    }

    /** The owner hears about every closing right away (when Telegram is set up). */
    private function tell(CashClosing $c, string $by): void
    {
        $n = fn ($v) => number_format((float) $v, 2);
        $lines = [
            ($c->difference == 0 ? '✅' : '⚠️') . ' Cash closing ' . $c->closed_on->format('d M Y') . ' by ' . $by,
            'Should be: ' . $n($c->expected) . ', counted: ' . $n($c->counted),
        ];
        if ($c->difference != 0) {
            $lines[] = ($c->difference < 0 ? 'SHORT ' : 'OVER ') . $n(abs($c->difference)) . ': ' . $c->note;
        }
        if ($c->late_changes != 0) {
            $lines[] = 'Entries of closed days changed by ' . $n($c->late_changes);
        }
        if ($c->handed_over > 0) {
            $lines[] = 'Handed over: ' . $n($c->handed_over) . ($c->handed_to ? ' to ' . $c->handed_to : '');
        }
        sendTelegram(implode("\n", $lines));
    }
}
