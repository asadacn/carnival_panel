<?php

namespace App\Http\Controllers;

use App\Services\AiInsights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Dashboard "Ask AI": a question about the business numbers, answered from totals only. */
class AiInsightsController extends Controller
{
    public function ask(Request $request, AiInsights $ai)
    {
        $data = $request->validate(['question' => 'required|string|min:3|max:500']);

        if (!$ai->enabled()) {
            return response()->json(['ok' => false, 'message' => 'AI is switched off (no API key).'], 422);
        }

        // keep a stuck key or a curious finger from running up the bill
        $key = 'dashboard-ask:' . $request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['ok' => false, 'message' => 'Too many questions in a short time. Please wait a minute.'], 429);
        }
        RateLimiter::hit($key, 60);

        $result = $ai->answer($data['question']);
        if (!$result) {
            return response()->json(['ok' => false, 'message' => 'AI could not answer right now. Please try again.'], 422);
        }

        return response()->json(['ok' => true] + $result);
    }
}
