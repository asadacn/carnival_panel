<?php

namespace App\Http\Controllers;

use App\Models\BillFollowup;
use App\Models\Client;
use App\Services\BillCallList;
use App\Services\DueBillService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Billing → Call list: who to ask for money today, and what they said. */
class BillCallListController extends Controller
{
    private $list;

    public function __construct(BillCallList $list)
    {
        $this->list = $list;
    }

    public function index(Request $request)
    {
        $ready = $this->list->ready();
        $all = $ready ? $this->list->rows() : collect();
        $isps = $all->map(fn ($r) => (string) $r['client']->isp_code)->filter()->unique()->sort()->values();
        $isp = $isps->contains($request->query('isp')) ? $request->query('isp') : null;
        $rows = $isp ? $all->filter(fn ($r) => $r['client']->isp_code === $isp) : $all;
        $tab = in_array($request->query('list'), [BillCallList::LATER, BillCallList::NOT_DUE], true) ? $request->query('list') : BillCallList::TODAY;

        return view('due_bills.call_list', [
            'ready'  => $ready,
            'tab'    => $tab,
            'tabs'   => collect([BillCallList::TODAY => 'Call today', BillCallList::LATER => 'Later', BillCallList::NOT_DUE => 'Not due yet'])
                ->map(fn ($label, $key) => ['label' => $label, 'count' => $rows->where('list', $key)->count(), 'due' => $rows->where('list', $key)->sum('due')]),
            'rows'   => $rows->where('list', $tab)->values(),
            'isps'   => $isps,
            'isp'    => $isp,
            'called' => $ready ? BillFollowup::where('created_at', '>=', Carbon::today())->distinct()->count('client_id') : 0,
        ]);
    }

    public function store(Request $request, $clientId)
    {
        abort_unless($this->list->ready(), 404);
        $client = Client::findOrFail($clientId);
        $data = $request->validate([
            'result'  => ['required', Rule::in(array_keys(BillFollowup::RESULTS))],
            'next_on' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+90 days',
            'note'    => 'nullable|string|max:255',
        ], [
            'next_on.required' => 'Pick the day they will pay, or the day to call again.',
            'next_on.after_or_equal' => 'The day cannot be in the past.',
            'next_on.before_or_equal' => 'Pick a day within 90 days.',
        ]);
        $open = app(DueBillService::class)->openBills($client->id);

        BillFollowup::create($data + ['client_id' => $client->id, 'due_then' => round($open->sum('remaining'), 2), 'user_id' => $request->user()->id]);

        return redirect()->route('due-bills.call-list', array_filter($request->only('list', 'isp')))
            ->with('cl_ok', $client->name . ': ' . BillFollowup::RESULTS[$data['result']] . ', ' . Carbon::parse($data['next_on'])->format('d M') . '.');
    }
}
