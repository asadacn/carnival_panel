<?php

namespace App\Http\Controllers;

use App\Models\Isp;
use App\Models\TicketRating;
use App\Services\TicketRatings;
use Illuminate\Http\Request;

/** The page behind the link in the "solved" SMS (/r/...), and the report for the office. */
class TicketRatingController extends Controller
{
    private $ratings;

    public function __construct(TicketRatings $ratings)
    {
        $this->ratings = $ratings;
    }

    public function show(string $token)
    {
        $row = $this->find($token);

        return response()->view('portal.rate', [
            'row' => $row, 'open' => $this->ratings->isOpen($row), 'isp' => Isp::forCode(optional($row->client)->isp_code),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, string $token)
    {
        $row = $this->find($token);
        $data = $request->validate(['stars' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500'],
            ['stars.*' => 'কয়টি তারা দেবেন তা বেছে নিন।', 'comment.max' => 'একটু ছোট করে লিখুন।']);
        if ($this->ratings->isOpen($row)) {
            $this->ratings->rate($row, (int) $data['stars'], $data['comment'] ?? null);
        }

        return redirect()->route('rating.show', $token);
    }

    public function report(Request $request)
    {
        $days = in_array((int) $request->query('days'), [30, 90, 365], true) ? (int) $request->query('days') : 30;
        $ready = TicketRatings::ready();

        return view('tickets.ratings', ['ready' => $ready, 'days' => $days, 'r' => $ready ? $this->ratings->report(now()->subDays($days)->startOfDay()) : null]);
    }

    private function find(string $token): TicketRating
    {
        abort_unless(TicketRatings::ready(), 404);

        return TicketRating::with(['ticket', 'technician', 'client'])->where('token', $token)->firstOrFail();
    }
}
