<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\NetworkPoint;
use App\Services\ClientLocation;
use App\Services\NetworkPoints;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Boxes and poles on the client map. Every answer carries the fresh list, because one change shows on several boxes. */
class NetworkPointController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(NetworkPoints::ready(), 404);

            return $next($request);
        });
    }

    public function store(Request $request)
    {
        $point = NetworkPoint::create($this->facts($request) + $this->place($request));

        return $this->answer($point);
    }

    /** What is written on the box; its place has its own action. */
    public function update(Request $request, $id)
    {
        $point = NetworkPoint::findOrFail($id);
        $point->update($this->facts($request, $point));

        return $this->answer($point);
    }

    public function move(Request $request, $id)
    {
        $point = NetworkPoint::findOrFail($id);
        $point->update($this->place($request));

        return $this->answer($point);
    }

    /** Only an empty one: with clients on it, taking it away would lose who hangs where. */
    public function destroy($id)
    {
        $point = NetworkPoint::findOrFail($id);
        $clients = Client::where('network_point_id', $point->id)->count();
        $boxes = NetworkPoint::where('parent_id', $point->id)->count();
        if ($clients || $boxes) {
            return response()->json(['message' => 'It still has ' . ($clients ? "$clients clients" : '') . ($clients && $boxes ? ' and ' : '') . ($boxes ? "$boxes boxes" : '') . '. Move them to another box first.'], 422);
        }
        $point->delete();

        return $this->answer(null);
    }

    public function connect(Request $request, $id)
    {
        $point = NetworkPoint::findOrFail($id);
        if ($point->type === 'pole') {
            return response()->json(['message' => 'Clients hang on a box or a joint, not on a pole.'], 422);
        }
        $data = $request->validate(['add' => 'nullable|array|max:500', 'add.*' => 'integer', 'remove' => 'nullable|array|max:500', 'remove.*' => 'integer']);
        // only take off what hangs here: somebody else may have moved the client in the meantime
        $off = Client::where('network_point_id', $point->id)->whereIn('id', $data['remove'] ?? [])->pluck('id')->all();
        NetworkPoints::connect(null, $off);
        NetworkPoints::connect($point, Client::notClosed()->whereIn('id', $data['add'] ?? [])->pluck('id')->all());

        return $this->answer($point);
    }

    private function facts(Request $request, ?NetworkPoint $point = null): array
    {
        $data = $request->validate([
            'type'      => ['required', Rule::in(array_keys(NetworkPoint::TYPES))],
            'name'      => ['required', 'string', 'max:80', Rule::unique('network_points', 'name')->ignore(optional($point)->id)],
            'parent_id' => 'nullable|integer|exists:network_points,id',
            'ports'     => 'nullable|integer|min:1|max:4096',
            'note'      => 'nullable|string|max:255',
        ], ['name.unique' => 'Another box or pole already has this name.', 'name.required' => 'Give it a name or number.', 'ports.*' => 'Ports: a whole number, or leave it empty.']);
        $data += ['parent_id' => null, 'ports' => null, 'note' => null];
        if ($point && $data['parent_id'] && in_array($point->id, NetworkPoints::chain((int) $data['parent_id'], NetworkPoint::all()->keyBy('id')), true)) {
            throw ValidationException::withMessages(['parent_id' => 'That one gets its line from here, so it cannot feed this one.']);
        }
        if ($point && $data['type'] === 'pole' && Client::where('network_point_id', $point->id)->exists()) {
            throw ValidationException::withMessages(['type' => 'Clients hang on it, so it cannot become a pole.']);
        }

        return $data;
    }

    private function place(Request $request): array
    {
        if (ClientLocation::problem($request->input('lat'), $request->input('lng'))) {
            throw ValidationException::withMessages(['lat' => 'That place is not in Bangladesh. Tap the map again.']);
        }

        return ['lat' => round((float) $request->input('lat'), 6), 'lng' => round((float) $request->input('lng'), 6)];
    }

    private function answer(?NetworkPoint $point)
    {
        return response()->json(['id' => optional($point)->id, 'boxes' => app(ClientMapController::class)->boxes()]);
    }
}
