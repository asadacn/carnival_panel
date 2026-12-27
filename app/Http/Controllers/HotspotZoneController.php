<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateHotspotZoneRequest;
use App\Http\Requests\UpdateHotspotZoneRequest;
use App\Repositories\HotspotZoneRepository;
use App\Http\Controllers\AppBaseController;
use App\Imports\HotspotZoneImport;
use App\Models\HotspotZone;
use Illuminate\Http\Request;
use Flash;
use Maatwebsite\Excel\Facades\Excel;
use Response;
use Yajra\DataTables\DataTables;
class HotspotZoneController extends AppBaseController
{
    /** @var  HotspotZoneRepository */
    private $hotspotZoneRepository;

    public function __construct(HotspotZoneRepository $hotspotZoneRepo)
    {
        $this->hotspotZoneRepository = $hotspotZoneRepo;
    }


    // public function index(Request $request)
    // {
    //     $hotspotZones = $this->hotspotZoneRepository->all();

    //     return view('hotspot_zones.index')
    //         ->with('hotspotZones', $hotspotZones);
    // }

    /**
     * Zone list. Every field of a zone is shown (router, ONU, card seller, UPS, GPS), and the
     * page filters / searches in the browser, so all zones are sent at once (a few hundred at most).
     */
    public function index(Request $request)
    {
        $zones = HotspotZone::query()->orderBy('zone_id')->get();

        // card_seller holds the card seller's id
        $sellerIds = $zones->pluck('card_seller')->filter(fn ($v) => is_numeric($v))->unique()->values();
        $sellers = $sellerIds->isEmpty()
            ? collect()
            : \App\Models\CardSeller::withTrashed()->whereIn('id', $sellerIds)->get(['id', 'name', 'contact', 'store_title'])->keyBy('id');

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['data' => $zones->map(function ($z) use ($sellers) {
                $row = $z->toArray();
                $row['has_ups'] = $z->hasUps();
                $row['card_seller_name'] = optional($sellers->get((int) $z->card_seller))->name;
                return $row;
            })]);
        }

        $stats = [
            'total'    => $zones->count(),
            'enabled'  => $zones->filter(fn ($z) => $z->isEnabled())->count(),
            'ups'      => $zones->filter(fn ($z) => $z->hasUps())->count(),
            'gps'      => $zones->filter(fn ($z) => trim((string) $z->gps_location) !== '')->count(),
        ];
        $stats['disabled'] = $stats['total'] - $stats['enabled'];

        return view('hotspot_zones.index', compact('zones', 'sellers', 'stats'));
    }

    /** gps_updated_at follows changes of the GPS text typed in the form. */
    private function stampGps(array $input, ?HotspotZone $zone = null): array
    {
        if (array_key_exists('gps_location', $input)) {
            $new = trim((string) $input['gps_location']);
            $old = $zone ? trim((string) $zone->gps_location) : '';
            if ($new !== $old) {
                $input['gps_updated_at'] = $new === '' ? null : now();
            }
        }

        return $input;
    }

    /**
     * Show the form for creating a new HotspotZone.
     *
     * @return Response
     */
    public function create()
    {
        return view('hotspot_zones.create');
    }

    public function create_import()
    {
        return view('hotspot_zones.import');
    }


    /**
     * Store a newly created HotspotZone in storage.
     *
     * @param CreateHotspotZoneRequest $request
     *
     * @return Response
     */
    public function store(CreateHotspotZoneRequest $request)
    {
        $input = $this->stampGps($request->all());

        $hotspotZone = $this->hotspotZoneRepository->create($input);

        Flash::success(__('messages.saved', ['model' => __('models/hotspotZones.singular')]));

        return redirect(route('hotspotZones.index'));
    }

    /**
     * Display the specified HotspotZone.
     *
     * @param int $id
     *
     * @return Response
     */
    public function show($id)
    {
        $hotspotZone = $this->hotspotZoneRepository->find($id);

        if (empty($hotspotZone)) {
            Flash::error(__('messages.not_found', ['model' => __('models/hotspotZones.singular')]));

            return redirect(route('hotspotZones.index'));
        }

        return view('hotspot_zones.show')->with('hotspotZone', $hotspotZone);
    }

    /**
     * Show the form for editing the specified HotspotZone.
     *
     * @param int $id
     *
     * @return Response
     */
    public function edit($id)
    {
        $hotspotZone = $this->hotspotZoneRepository->find($id);

        if (empty($hotspotZone)) {
            Flash::error(__('messages.not_found', ['model' => __('models/hotspotZones.singular')]));

            return redirect(route('hotspotZones.index'));
        }

        return view('hotspot_zones.edit')->with('hotspotZone', $hotspotZone);
    }

    /**
     * Update the specified HotspotZone in storage.
     *
     * @param int $id
     * @param UpdateHotspotZoneRequest $request
     *
     * @return Response
     */
    public function update($id, UpdateHotspotZoneRequest $request)
    {
        $hotspotZone = $this->hotspotZoneRepository->find($id);

        if (empty($hotspotZone)) {
            Flash::error(__('messages.not_found', ['model' => __('models/hotspotZones.singular')]));

            return redirect(route('hotspotZones.index'));
        }

        $hotspotZone = $this->hotspotZoneRepository->update($this->stampGps($request->all(), $hotspotZone), $id);

        Flash::success(__('messages.updated', ['model' => __('models/hotspotZones.singular')]));

        return redirect(route('hotspotZones.index'));
    }

    /**
     * Remove the specified HotspotZone from storage.
     *
     * @param int $id
     *
     * @throws \Exception
     *
     * @return Response
     */
    public function destroy($id)
    {
        $hotspotZone = $this->hotspotZoneRepository->find($id);

        if (empty($hotspotZone)) {
            Flash::error(__('messages.not_found', ['model' => __('models/hotspotZones.singular')]));

            return redirect(route('hotspotZones.index'));
        }

        $this->hotspotZoneRepository->delete($id);

        Flash::success(__('messages.deleted', ['model' => __('models/hotspotZones.singular')]));

        return redirect(route('hotspotZones.index'));
    }

    public function export()
    {


        return Excel::download(new HotspotZoneImport, 'clients.xlsx');
    }

    public function import()
    {
        if (request()->file('hotspots_file')) {
            if (Excel::import(new HotspotZoneImport, request()->file('hotspots_file'))) {
                Flash::success(__('Import Successfull'));
                return back()->with('success', 'All good!');
            } else {
                Flash::error(__('Import Failed'));
                return back()->with('error', 'Import Failed');
            }
        } else {
            Flash::warning(__('Please select a file first !'));
            return back()->with('error', 'Please select a file first !');
        }
    }


    public function erase()
    {
        HotspotZone::query()->truncate();
        \App\Services\ActivityRecorder::note('erased', 'hotspot_card');
        flash('Truncate Successfull')->success();
        //Flash::success(__('Truncate Successfull', ['model' => __('models/clients.singular')]));
        return back();
    }


}
