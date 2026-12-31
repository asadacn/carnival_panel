<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Client;
use App\Models\FieldCollection;
use App\Models\FieldHandover;
use App\Models\User;
use App\Services\DueBillException;
use App\Services\DueBillService;
use App\Services\FieldCollections;
use App\Services\PaymentGuide;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Billing → Field collection: cash the collectors hold, and which clients are whose. */
class FieldCollectionController extends Controller
{
    private $field;

    public function __construct(FieldCollections $field)
    {
        $this->field = $field;
    }

    public function index(Request $request)
    {
        $ready = FieldCollections::ready();

        return view('collection.office', [
            'ready'     => $ready,
            'people'    => $ready ? $this->field->overview() : collect(),
            'visits'    => $ready ? FieldCollection::with(['client', 'user'])->latest('id')->limit(20)->get() : collect(),
            'handovers' => $ready ? FieldHandover::with(['user', 'receiver'])->latest('id')->limit(20)->get() : collect(),
            'free'      => $ready ? $this->clients(['who' => 'none', 'due' => 1])->count() : 0,
            'me'        => $request->user(),
        ]);
    }

    public function receive(Request $request, User $user)
    {
        abort_unless(FieldCollections::ready(), 404);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:10000000', 'note' => 'nullable|string|max:255']);
        try {
            $h = $this->field->receive($user, (float) $data['amount'], $request->user(), $data['note'] ?? null);
        } catch (DueBillException $e) {
            return redirect()->route('field-collection.index')->with('fc_bad', $e->getMessage());
        }
        $left = $this->field->cashOf($user->id);

        return redirect()->route('field-collection.index')->with('fc_ok', '৳' . PaymentGuide::money($h->amount) . " taken over from {$user->name}. " . ($left > 0 ? '৳' . PaymentGuide::money($left) . ' is still with them.' : 'Nothing left with them.'));
    }

    /** Admin: typed wrong. The cash is with the collector again. */
    public function undo(Request $request, $id)
    {
        abort_unless(FieldCollections::ready() && $request->user()->isPanelAdmin(), 403);
        $h = FieldHandover::findOrFail($id);
        $h->delete();

        return redirect()->route('field-collection.index')->with('fc_ok', '৳' . PaymentGuide::money($h->amount) . ' is with ' . optional($h->user)->name . ' again.');
    }

    public function clientsPage(Request $request)
    {
        abort_unless(FieldCollections::ready(), 404);
        $f = $this->filters($request);

        return view('collection.assign', [
            'f'       => $f,
            'rows'    => $this->clients($f)->orderBy('address')->orderBy('name')->paginate(100)->withQueryString(),
            'people'  => $this->field->collectors(),
            'names'   => User::pluck('name', 'id'),
            'areas'   => Area::orderBy('area')->pluck('area')->filter()->unique()->values(),
            'isps'    => Client::whereNotNull('isp_code')->distinct()->orderBy('isp_code')->pluck('isp_code'),
        ]);
    }

    public function assign(Request $request)
    {
        abort_unless(FieldCollections::ready(), 404);
        $data = $request->validate([
            'to'    => 'required',
            'all'   => 'nullable|boolean',
            'ids'   => 'required_without:all|array|max:200',
            'ids.*' => 'integer',
        ], ['ids.required_without' => 'Tick the clients first.', 'to.required' => 'Pick a collector.']);
        $to = $data['to'] === 'none' ? null : $this->field->collectors()->firstWhere('id', (int) $data['to']);
        $f = $this->filters($request);
        if ($data['to'] !== 'none' && !$to) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Pick a collector.'], 422);
            }
            return redirect()->route('field-collection.clients', array_filter($f))->withErrors(['to' => 'Pick a collector.']);
        }
        $ids = $request->boolean('all') ? $this->clients($f)->pluck('clients.id')->all() : $data['ids'];
        $n = $this->field->assign($ids, optional($to)->id, (int) $request->user()->id);
        if ($request->expectsJson()) {   // from the client map
            return response()->json(['count' => $n]);
        }

        return redirect()->route('field-collection.clients', array_filter($f))->with('fc_ok', "{$n} " . \Illuminate\Support\Str::plural('client', $n) . ($to ? " given to {$to->name}." : ' have no collector now.'));
    }

    private function filters(Request $request): array
    {
        return [
            'q'    => trim(mb_substr((string) $request->input('q'), 0, 100)),
            'area' => trim(mb_substr((string) $request->input('area'), 0, 100)),
            'isp'  => trim(mb_substr((string) $request->input('isp'), 0, 50)),
            'who'  => preg_match('/^(none|\d{1,18})$/', (string) $request->input('who')) ? (string) $request->input('who') : '',
            'due'  => $request->boolean('due') ? 1 : 0,
        ];
    }

    private function clients(array $f)
    {
        $like = fn ($s) => '%' . addcslashes($s, '%_\\') . '%';
        $open = DB::table('due_bills')->whereIn('status', DueBillService::OPEN_STATUSES)->groupBy('client_id')->selectRaw('client_id, SUM(amount - paid_amount) AS due');
        $q = Client::notClosed()->leftJoin('field_assignments as a', 'a.client_id', '=', 'clients.id')->leftJoinSub($open, 'o', 'o.client_id', '=', 'clients.id')
            ->select('clients.id', 'clients.name', 'clients.username', 'clients.contact', 'clients.address', 'clients.isp_code', 'a.user_id as collector_id', 'o.due');
        if (!empty($f['q'])) {
            $q->where(fn ($w) => $w->where('clients.name', 'like', $like($f['q']))->orWhere('clients.address', 'like', $like($f['q']))
                ->orWhere('clients.username', 'like', $like($f['q']))->orWhere('clients.contact', 'like', $like($f['q'])));
        }
        if (!empty($f['area'])) {
            $q->where('clients.address', 'like', $like($f['area']));
        }
        if (!empty($f['isp'])) {
            $q->where('clients.isp_code', $f['isp']);
        }
        if (!empty($f['who'])) {
            $f['who'] === 'none' ? $q->whereNull('a.user_id') : $q->where('a.user_id', (int) $f['who']);
        }
        if (!empty($f['due'])) {
            $q->where('o.due', '>', 0);
        }

        return $q;
    }
}
